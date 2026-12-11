<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class TransactionEntry extends Model
{
    use HasFactory;

    protected $fillable=[
        'transaction_id',
        'account_id',
        'debit',
        'credit',
        'description',
    ];

    protected function casts(): array
    {
        return[
            'debit'=>'decimal:2',
            'credit'=>'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (TransactionEntry $entry) {
            $entry->guardPostedLedgerLine();
        });

        static::deleting(function (TransactionEntry $entry) {
            $entry->guardPostedLedgerLine();
        });
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * Lines may be inserted while a journal is posted (AccountingService::post
     * creates the header first). They cannot be rewritten or removed afterwards.
     */
    private function guardPostedLedgerLine(): void
    {
        $status = $this->transaction()->value('status');

        if ($status === 'posted') {
            throw ValidationException::withMessages([
                'entry' => [
                    'A posted ledger line cannot be changed. Reverse the journal instead.',
                ],
            ]);
        }
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}