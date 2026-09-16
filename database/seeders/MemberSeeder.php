<?php

namespace Database\Seeders;

use App\Models\Member;
use App\Models\MemberShare;
use App\Models\MemberSubscription;
use App\Models\Role;
use App\Models\SubscriptionDue;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\NumberSequenceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MemberSeeder extends Seeder
{
    protected array $members = [
        [
            'name' => 'শ্রাবন্তী দেবনাথ',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'অমিতাঞ্জন দেবনাথ',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'নিলয় কৃষ্ণ রায়',
            'shares' => 3,
            'deposit' => 3000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'নান্টু ভৌমিক',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'মৌ চৌহান',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'নয়ন চৌহান',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'জীবন চৌহান',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'বিথী সরকার',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'বিপ্লব সরকার',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'মনি চন্দ্র পাল',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'বাপ্পি সূত্রধর (পার্থ)',
            'shares' => 3,
            'deposit' => 3000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'বাপ্পা সূত্রধর',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'নিটোল সাহা',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'নন্দন সরকার',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'সৈকত সরকার',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 2000,
            'fine' => 200,
        ],
        [
            'name' => 'জিহাদ আহমেদ',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'ইনজামুল হক রুমি',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'শফিকুল ইসলাম শেখ',
            'shares' => 2,
            'deposit' => 2000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'আজমাইন ইন কিসাফ',
            'shares' => 3,
            'deposit' => 3000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'আকাশ কুমার ভৌমিক',
            'shares' => 3,
            'deposit' => 3000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'রনি সরকার',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'হৃদয় চৌহান',
            'shares' => 1,
            'deposit' => 0,
            'due' => 1000,
            'fine' => 100,
        ],
        [
            'name' => 'হৃদয় সরকার',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 0,
            'fine' => 0,
        ],
        [
            'name' => 'সাজন চৌহান',
            'shares' => 1,
            'deposit' => 1000,
            'due' => 0,
            'fine' => 0,
        ],
    ];

    public function run(NumberSequenceService $numberSequenceService): void
    {
        $memberRole = Role::where('name', 'member')->first();

        $adminUser = User::where('email', 'admin@gmail.com')->first();

        $plan = SubscriptionPlan::where('is_default', true)->first()
            ?? SubscriptionPlan::first();

        if (!$plan) {
            $this->command->error(
                'No subscription plan found. Run SubscriptionPlanSeeder first.'
            );

            return;
        }

        $shareValue = round(
            (float) setting('default_share_value', 50000),
            2
        );

        $planAmount = round(
            (float) $plan->amount,
            2
        );

        DB::transaction(function () use (
            $numberSequenceService,
            $memberRole,
            $adminUser,
            $plan,
            $shareValue,
            $planAmount
        ) {
            foreach ($this->members as $index => $row) {

                /*
                 * ----------------------------------------------------------
                 * Create User without UserFactory / Faker
                 * ----------------------------------------------------------
                 */
                $user = User::create([
                    'name' => $row['name'],
                    'email' => 'member' . str_pad(
                        $index + 1,
                        2,
                        '0',
                        STR_PAD_LEFT
                    ) . '@dreamersassociation.com',
                    'mobile' => '0170000' . str_pad(
                        $index + 1,
                        4,
                        '0',
                        STR_PAD_LEFT
                    ),
                    'email_verified_at' => now(),
                    'password' => Hash::make('password'),
                    'is_active' => true,
                    'role_id' => null,
                    'must_change_password' => true,
                ]);

                /*
                 * Assign member role
                 */
                if ($memberRole) {
                    $user->roles()->syncWithoutDetaching([
                        $memberRole->id,
                    ]);
                }

                /*
                 * ----------------------------------------------------------
                 * Create Member without MemberFactory / Faker
                 * ----------------------------------------------------------
                 */
                $member = Member::create([
                    'user_id' => $user->id,
                    'member_code' => 'MB-' . str_pad(
                        $index + 1,
                        4,
                        '0',
                        STR_PAD_LEFT
                    ),
                    'father_or_husband_name' => null,
                    'mother_name' => null,
                    'phone' => $user->mobile,
                    'alternate_phone' => null,
                    'date_of_birth' => null,
                    'gender' => null,
                    'nid_or_birth_reg_no' => null,
                    'nid_document' => null,
                    'address' => null,
                    'permanent_address' => null,
                    'profession' => null,
                    'city' => 'Dhaka',
                    'district' => 'Dhaka',
                    'joining_date' => now()->toDateString(),
                    'status' => 'active',
                    'profile_photo' => null,
                    'notes' => null,
                ]);

                /*
                 * ----------------------------------------------------------
                 * Create Shares
                 * ----------------------------------------------------------
                 */
                for ($i = 0; $i < $row['shares']; $i++) {

                    $shareNo = $numberSequenceService->next(
                        key: 'member-share',
                        prefix: 'SH-',
                        digits: 6
                    );

                    MemberShare::create([
                        'member_id' => $member->id,
                        'share_no' => $shareNo,
                        'purchase_amount' => $shareValue,
                        'acquired_date' => $member->joining_date,
                        'payment_method' => 'cash',
                        'status' => 'active',
                        'created_by' => $adminUser?->id,
                        'verified_by' => $adminUser?->id,
                        'verified_at' => now(),
                    ]);
                }

                /*
                 * ----------------------------------------------------------
                 * Create Subscription
                 * ----------------------------------------------------------
                 */
                $subscription = MemberSubscription::create([
                    'member_id' => $member->id,
                    'subscription_plan_id' => $plan->id,
                    'start_date' => $member->joining_date,
                    'is_active' => true,
                ]);

                /*
                 * ----------------------------------------------------------
                 * July 2026 Due
                 * ----------------------------------------------------------
                 */
                if ($row['due'] > 0) {
                    SubscriptionDue::create([
                        'member_subscription_id' => $subscription->id,
                        'year' => 2026,
                        'month' => 7,
                        'base_amount' => $row['due'],
                        'share_count' => $row['shares'],
                        'fine_amount' => 0,
                        'amount' => $row['due'],
                        'paid_amount' => $row['due'],
                        'due_date' => '2026-07-10',
                        'status' => 'paid',
                    ]);
                }

                /*
                 * ----------------------------------------------------------
                 * August 2026 Due
                 * ----------------------------------------------------------
                 */
                $baseAmount = round(
                    $row['shares'] * $planAmount,
                    2
                );

                $fineAmount = round(
                    (float) $row['fine'],
                    2
                );

                $amount = round(
                    $baseAmount + $fineAmount,
                    2
                );

                $paidAmount = round(
                    (float) $row['deposit'],
                    2
                );

                $status = 'unpaid';

                if ($paidAmount >= $amount) {
                    $status = 'paid';
                } elseif ($paidAmount > 0) {
                    $status = 'partial';
                }

                SubscriptionDue::create([
                    'member_subscription_id' => $subscription->id,
                    'year' => 2026,
                    'month' => 8,
                    'base_amount' => $baseAmount,
                    'share_count' => $row['shares'],
                    'fine_amount' => $fineAmount,
                    'amount' => $amount,
                    'paid_amount' => $paidAmount,
                    'due_date' => '2026-08-10',
                    'fine_applied_at' => $fineAmount > 0
                        ? now()
                        : null,
                    'status' => $status,
                ]);
            }
        });

        $this->command->info(
            count($this->members)
            . ' members seeded with shares, subscription and August 2026 dues.'
        );
    }
}