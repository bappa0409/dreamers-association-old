<?php

namespace App\Console\Commands;

use App\Models\SubscriptionDue;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class SendSubscriptionDueReminders extends Command
{
    protected $signature = 'subscriptions:send-due-reminders';

    protected $description = 'Send a reminder (in-app + push) to members whose monthly due date is coming up soon';

    public function handle(NotificationService $notificationService): int
    {
        $daysBefore = min(max((int) setting('due_reminder_days_before', 3), 1), 15);

        $targetDate = Carbon::today()->addDays($daysBefore);

        try {
            $dues = SubscriptionDue::query()
                ->whereIn('status', ['unpaid', 'partial'])
                ->whereNull('due_reminder_sent_at')
                ->whereDate('due_date', '<=', $targetDate)
                ->with('subscription.member.user')
                ->get();

            $byUser = $dues
                ->filter(fn ($due) => $due->subscription?->member?->user_id)
                ->groupBy(fn ($due) => $due->subscription->member->user_id);

            foreach ($byUser as $userId => $userDues) {
                $total = $userDues->sum(fn ($due) => (float) $due->amount - (float) $due->paid_amount);

                try {
                    $notificationService->sendSystem([
                        'title' => sprintf('চাঁদা বকেয়া: ৳%s', number_format($total, 2)),
                        'message' => sprintf(
                            '%s মাসের চাঁদা বাবদ আপনার ৳%s বকেয়া আছে। অনুগ্রহ করে দ্রুত পরিশোধ করুন।',
                            optional($userDues->first()->due_date)->translatedFormat('F, Y'),
                            number_format($total, 2)
                        ),
                        'type' => 'reminder',
                        'audience_type' => 'users',
                        'user_ids' => [$userId],
                        'action_url' => '/subscriptions',
                    ]);
                } catch (Throwable $e) {
                    report($e);

                    continue;
                }

                SubscriptionDue::query()
                    ->whereIn('id', $userDues->pluck('id'))
                    ->update(['due_reminder_sent_at' => now()]);
            }

            $this->info("Due reminders sent for {$byUser->count()} member(s).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            report($e);

            return self::FAILURE;
        }
    }
}
