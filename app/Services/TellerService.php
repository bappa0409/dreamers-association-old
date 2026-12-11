<?php

namespace App\Services;

use App\Models\Account;
use App\Models\TellerClosing;
use App\Models\TellerTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TellerService
{
    /**
     * Accounts the application posts to automatically (dues, fines, loans,
     * shares, land, depreciation...). A teller must never post to them by
     * hand: doing so desyncs the ledger from member dues/loan/share records.
     */
    public const SYSTEM_CONTROLLED_SUB_TYPES=[
        'receivable',
        'member_loan_receivable',
        'member_charge',
        'subscription_income',
        'fine_income',
        'loan_interest_income',
        'membership',
        'member_equity',
        'retained_earnings',
        'investment',
        'investment_income',
        'land_asset',
        'gain_on_land_sale',
        'loss_on_land_sale',
        'land_selling_expense',
        'fixed_asset',
        'accumulated_depreciation',
        'asset_disposal_gain',
        'asset_disposal_loss',
    ];

    public function __construct(
        protected AccountingService $accountingService,
        protected NumberSequenceService $numberSequenceService
    ){}

    public function receive(
        array $data,
        int $tellerId
    ): TellerTransaction{
        return DB::transaction(function()use(
            $data,
            $tellerId
        ){
            $this->lockTeller($tellerId);

            $idempotencyKey=$this->replayKey($tellerId,$data);

            if($replay=$this->findReplay($idempotencyKey)){
                return $replay;
            }

            $this->ensureDayOpen(
                $tellerId,
                $data['transaction_date']
                    ??now()->toDateString()
            );

            $cashAccount=$this->cashAccount(
                (int)$data['cash_account_id']
            );

            $counterAccount=$this->receiveCounterAccount(
                (int)$data['counter_account_id']
            );

            $transaction=$this->createTransaction(
                data:$data,
                tellerId:$tellerId,
                type:'receive',
                cashAccountId:$cashAccount->id,
                counterAccountId:$counterAccount->id
            );

            $journal=$this->accountingService->post([
                'transaction_date'=>$transaction
                    ->transaction_date
                    ->toDateString(),

                'type'=>'teller_receive',

                ...($idempotencyKey?['idempotency_key'=>$idempotencyKey]:[]),

                'source_module'=>'teller',

                'source_id'=>$transaction->id,

                'reference_type'=>TellerTransaction::class,

                'reference_id'=>$transaction->id,

                'description'=>$transaction->description
                    ?:$transaction->purpose
                    ?:'Teller cash receive',

                'user_id'=>$tellerId,

                'entries'=>[
                    [
                        'account_id'=>$cashAccount->id,
                        'debit'=>$transaction->amount,
                        'credit'=>0,
                        'description'=>'Teller cash received'
                    ],
                    [
                        'account_id'=>$counterAccount->id,
                        'debit'=>0,
                        'credit'=>$transaction->amount,
                        'description'=>$transaction->description
                            ?: $transaction->purpose
                            ?: 'Teller receive'
                    ]
                ]
            ]);

            $transaction->update([
                'finance_transaction_id'=>$journal->id
            ]);

            return $this->freshTransaction(
                $transaction
            );
        });
    }

    public function payment(
        array $data,
        int $tellerId
    ): TellerTransaction{
        return DB::transaction(function()use(
            $data,
            $tellerId
        ){
            $date=$data['transaction_date']
                ??now()->toDateString();

            $this->lockTeller($tellerId);

            $idempotencyKey=$this->replayKey($tellerId,$data);

            if($replay=$this->findReplay($idempotencyKey)){
                return $replay;
            }

            $this->ensureDayOpen(
                $tellerId,
                $date
            );

            $cashAccount=$this->cashAccount(
                (int)$data['cash_account_id']
            );

            $counterAccount=$this->paymentCounterAccount(
                (int)$data['counter_account_id']
            );

            $balance=$this->balance(
                $tellerId,
                $cashAccount->id
            );

            if(
                !setting('allow_negative_balance',false)&&
                round((float)$data['amount'],2)>
                round($balance['balance'],2)
            ){
                throw ValidationException::withMessages([
                    'amount'=>[
                        'Insufficient teller balance.'
                    ]
                ]);
            }

            $transaction=$this->createTransaction(
                data:$data,
                tellerId:$tellerId,
                type:'payment',
                cashAccountId:$cashAccount->id,
                counterAccountId:$counterAccount->id
            );

            $journal=$this->accountingService->post([
                'transaction_date'=>$transaction
                    ->transaction_date
                    ->toDateString(),

                'type'=>'teller_payment',

                ...($idempotencyKey?['idempotency_key'=>$idempotencyKey]:[]),

                'source_module'=>'teller',

                'source_id'=>$transaction->id,

                'reference_type'=>TellerTransaction::class,

                'reference_id'=>$transaction->id,

                'description'=>$transaction->description
                    ?:$transaction->purpose
                    ?:'Teller cash payment',

                'user_id'=>$tellerId,

                'entries'=>[
                    [
                        'account_id'=>$counterAccount->id,
                        'debit'=>$transaction->amount,
                        'credit'=>0,
                        'description'=>$transaction->description
                            ?: $transaction->purpose
                            ?: 'Teller payment'
                    ],
                    [
                        'account_id'=>$cashAccount->id,
                        'debit'=>0,
                        'credit'=>$transaction->amount,
                        'description'=>'Teller cash paid'
                    ]
                ]
            ]);

            $transaction->update([
                'finance_transaction_id'=>$journal->id
            ]);

            return $this->freshTransaction(
                $transaction
            );
        });
    }

    public function balance(
        int $tellerId,
        ?int $cashAccountId=null
    ): array{
        $receive=TellerTransaction::query()
            ->where('teller_id',$tellerId)
            ->where('type','receive')
            ->where('status','completed')
            ->when(
                $cashAccountId,
                fn($q)=>$q->where(
                    'cash_account_id',
                    $cashAccountId
                )
            )
            ->sum('amount');

        $payment=TellerTransaction::query()
            ->where('teller_id',$tellerId)
            ->where('type','payment')
            ->where('status','completed')
            ->when(
                $cashAccountId,
                fn($q)=>$q->where(
                    'cash_account_id',
                    $cashAccountId
                )
            )
            ->sum('amount');

        return[
            'total_received'=>(float)$receive,
            'total_paid'=>(float)$payment,
            'balance'=>(float)$receive-(float)$payment
        ];
    }

    public function cancel(
        TellerTransaction $transaction,
        int $userId
    ): TellerTransaction{
        return DB::transaction(function()use(
            $transaction,
            $userId
        ){
            $this->lockTeller((int)$transaction->teller_id);

            $transaction=TellerTransaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if($transaction->status==='cancelled'){
                throw ValidationException::withMessages([
                    'transaction'=>[
                        'Teller transaction is already cancelled.'
                    ]
                ]);
            }

            $this->ensureDayOpen(
                $transaction->teller_id,
                $transaction
                    ->transaction_date
                    ->toDateString()
            );

            if($transaction->finance_transaction_id){
                $original=$transaction
                    ->financeTransaction()
                    ->with('entries')
                    ->firstOrFail();

                $this->accountingService->post([
                    'transaction_date'=>$this->reversalDate(
                        $transaction->transaction_date
                    ),

                    'type'=>$transaction->type==='receive'
                        ?'teller_receive_reversal'
                        :'teller_payment_reversal',

                    'source_module'=>'teller',

                    'source_id'=>$transaction->id,

                    'reference_type'=>TellerTransaction::class,

                    'reference_id'=>$transaction->id,

                    'description'=>
                        "Reversal of {$original->transaction_no} - {$transaction->transaction_no}",

                    'user_id'=>$userId,

                    'entries'=>$original
                        ->entries
                        ->map(fn($entry)=>[
                            'account_id'=>$entry->account_id,
                            'debit'=>(float)$entry->credit,
                            'credit'=>(float)$entry->debit,
                            'description'=>
                                'Teller transaction reversal'
                        ])
                        ->all()
                ]);
            }

            $transaction->update([
                'status'=>'cancelled'
            ]);

            return $this->freshTransaction(
                $transaction
            );
        });
    }

    public function options(): array
    {
        return[
            'cash_accounts'=>Account::query()
                ->active()
                ->posting()
                ->where('type','asset')
                ->where('sub_type','cash')
                ->orderBy('code')
                ->get([
                    'id',
                    'code',
                    'name',
                    'type',
                    'sub_type'
                ]),

            'receive_accounts'=>Account::query()
                ->active()
                ->posting()
                ->whereIn(
                    'type',
                    [
                        'income',
                        'liability',
                        'equity'
                    ]
                )
                ->orderBy('code')
                ->get([
                    'id',
                    'code',
                    'name',
                    'type',
                    'sub_type'
                ]),

            'payment_accounts'=>Account::query()
                ->active()
                ->posting()
                ->whereIn(
                    'type',
                    [
                        'expense',
                        'asset',
                        'liability'
                    ]
                )
                ->where(function($query){
                    $query
                        ->whereNull('sub_type')
                        ->orWhere('sub_type','!=','cash');
                })
                ->orderBy('code')
                ->get([
                    'id',
                    'code',
                    'name',
                    'type',
                    'sub_type'
                ])
        ];
    }

    protected function createTransaction(
        array $data,
        int $tellerId,
        string $type,
        int $cashAccountId,
        int $counterAccountId
    ): TellerTransaction{
        return TellerTransaction::create([
            'transaction_no'=>$this->generateNumber(),
            'teller_id'=>$tellerId,
            'member_id'=>$data['member_id']??null,
            'cash_account_id'=>$cashAccountId,
            'counter_account_id'=>$counterAccountId,
            'type'=>$type,
            'amount'=>$data['amount'],
            'purpose'=>$data['purpose']??null,
            'description'=>$data['description']??null,
            'transaction_date'=>$data['transaction_date']
                ??now()->toDateString(),
            'status'=>'completed'
        ]);
    }

    protected function generateNumber(): string
    {
        return $this->numberSequenceService->next(
            key:'teller',
            prefix:'TELLER-',
            digits:6,
            initialValue:function(){
                $last=TellerTransaction::query()
                    ->orderByDesc('id')
                    ->value('transaction_no');

                return $last
                    ?(int)substr($last,-6)
                    :0;
            }
        );
    }

    protected function cashAccount(
        int $accountId
    ): Account{
        $account=Account::query()
            ->active()
            ->posting()
            ->whereKey($accountId)
            ->where('type','asset')
            ->where('sub_type','cash')
            ->first();

        if(!$account){
            throw ValidationException::withMessages([
                'cash_account_id'=>[
                    'Selected teller account must be an active posting Cash account.'
                ]
            ]);
        }

        return $account;
    }

    protected function receiveCounterAccount(
        int $accountId
    ): Account{
        $account=Account::query()
            ->active()
            ->posting()
            ->whereKey($accountId)
            ->whereIn(
                'type',
                [
                    'income',
                    'liability',
                    'equity'
                ]
            )
            ->where(function($q){
                $q->whereNull('sub_type')
                    ->orWhereNotIn(
                        'sub_type',
                        self::SYSTEM_CONTROLLED_SUB_TYPES
                    );
            })
            ->first();

        if(!$account){
            throw ValidationException::withMessages([
                'counter_account_id'=>[
                    'Select a valid active receive account. System-controlled accounts (dues, loans, shares, fines) cannot be used for manual teller entries.'
                ]
            ]);
        }

        return $account;
    }

    protected function paymentCounterAccount(
        int $accountId
    ): Account{
        $account=Account::query()
            ->active()
            ->posting()
            ->whereKey($accountId)
            ->whereIn(
                'type',
                [
                    'expense',
                    'asset',
                    'liability'
                ]
            )
            ->where(function($q){
                $q->whereNull('sub_type')
                    ->orWhere(
                        'sub_type',
                        '!=',
                        'cash'
                    );
            })
            ->where(function($q){
                $q->whereNull('sub_type')
                    ->orWhereNotIn(
                        'sub_type',
                        self::SYSTEM_CONTROLLED_SUB_TYPES
                    );
            })
            ->first();

        if(!$account){
            throw ValidationException::withMessages([
                'counter_account_id'=>[
                    'Select a valid active payment account. System-controlled accounts (dues, loans, shares, fines) cannot be used for manual teller entries.'
                ]
            ]);
        }

        return $account;
    }

    protected function lockTeller(int $tellerId): void
    {
        User::query()
            ->whereKey($tellerId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    protected function reversalDate(\DateTimeInterface|string|null $originalDate): string
    {
        $today=now()->toDateString();

        if(!$originalDate){
            return $today;
        }

        $date=$originalDate instanceof \DateTimeInterface
            ?$originalDate->format('Y-m-d')
            :(string)$originalDate;

        return $date>$today?$date:$today;
    }

    protected function ensureDayOpen(
        int $tellerId,
        string $date
    ): void{
        $closing=TellerClosing::query()
            ->where('teller_id',$tellerId)
            ->whereDate('closing_date',$date)
            ->where('status','closed')
            ->exists();

        if($closing){
            throw ValidationException::withMessages([
                'closing'=>[
                    'Teller is closed for the selected date. Reopen the day before posting transactions.'
                ]
            ]);
        }
    }

    protected function replayKey(int $tellerId,array $data): ?string
    {
        $key=trim((string)($data['idempotency_key']??''));

        return $key===''?null:"teller:{$tellerId}:{$key}";
    }

    protected function findReplay(?string $key): ?TellerTransaction
    {
        if(!$key){
            return null;
        }

        $journal=\App\Models\Transaction::where('idempotency_key',$key)->first();

        if(!$journal){
            return null;
        }

        $existing=TellerTransaction::where('finance_transaction_id',$journal->id)->first();

        return $existing?$this->freshTransaction($existing):null;
    }

    protected function freshTransaction(
        TellerTransaction $transaction
    ): TellerTransaction{
        return $transaction->fresh([
            'member.user',
            'teller',
            'cashAccount',
            'counterAccount',
            'financeTransaction.entries.account'
        ]);
    }
}