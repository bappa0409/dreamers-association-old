<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Forget finance-related cache keys after ledger-affecting maintenance
 * (full financial reset, etc.). Does not flush the entire cache store.
 */
class FinancialCacheInvalidator
{
    /**
     * @var array<int, string>
     */
    private const KEYS = [
        'loan:statistics',
        'meeting:statistics',
        'tour:statistics',
        'approvals:statistics',
        'dashboard.approvals.summary',
        'dashboard.approvals.pending',
        'notifications:campaigns:statistics',
        'member-exits:statistics',
        'notices:published',
        'notices:latest',
        'dashboard:notices',
    ];

    public function __construct(
        protected FinanceDashboardService $financeDashboardService,
        protected MemberDashboardService $memberDashboardService
    ) {}

    public function forgetFinancialReportCaches(): void
    {
        $this->financeDashboardService->forgetCache();
        $this->memberDashboardService->forgetFinancialCache();

        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
    }
}