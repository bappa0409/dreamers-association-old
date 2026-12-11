# Finance policy notes (pre-push hardening)

## `cash_balance_policy` vs `allow_negative_balance`

| Setting | Scope | Behavior |
|---------|--------|----------|
| `cash_balance_policy` (`allow` / `warn` / `block`) | **AccountingService** — any journal entry that credits a cash or bank account | Controls whether postings that would drive cash/bank below zero are allowed, warned, or blocked. |
| `allow_negative_balance` (boolean) | **Teller** cash payment flows only | When false, teller cannot disburse more than the teller’s configured cash balance. Does not change AccountingService rules for loans, investments, subscriptions, etc. |

Operators should configure both deliberately. Tight teller limits with `cash_balance_policy=allow` are valid; so is `block` globally with teller negative allowed only where legacy code paths still use teller-specific checks.

## Loan concurrency: application vs database (MariaDB)

**Application (`LoanService::ensureNoOutstandingLoan`)** blocks a new **approval** (and new requests when another loan is already outstanding) when the member has a loan in `approved`, `active`, `overdue`, or `defaulted`, unless `loan_allow_multiple_active` is true. Multiple **`pending`** applications per member are allowed.

**Database (migration `2026_12_11_000006`, MySQL/MariaDB only)** adds `outstanding_member_key`, a stored generated column set to `member_id` when `status IN ('approved','active','overdue')`, otherwise `NULL`, with a unique index on that column. Multiple **pending** rows are allowed (`NULL` does not collide). Only one row per member may be `approved`, `active`, or `overdue` at the database layer.

`defaulted` is enforced in application code only (`ensureNoOutstandingLoan`); it is not part of `outstanding_member_key`. Operators relying on DB-only constraints should still use normal approval flows so application checks run before status changes.

**Tests:** `LoanPendingApplicationPolicyTest`, `LoanApproveOutstandingConstraintTest` (all drivers); `LoanOutstandingMemberKeyMariaDbTest` and `LoanOutstandingMemberKeySqlTest` for migration contract (MariaDB tests skip under default SQLite PHPUnit).

## Backup SQL import security layers

Restore remains restricted to **system analysts**, requires `backup_import_enabled`, `Backup.import` permission, exact `confirm_import` value `IMPORT`, maintenance mode during import, and a pre-import backup. The uploaded SQL content scan for dangerous keywords is **advisory**; trust boundaries are role, settings, permission, and operational process—not file content alone.

## System financial reset

Requires `system_reset_enabled`, system analyst role, exact `confirm_reset` value `RESET`, and dedicated rate limiting (`destructive-finance`). Welfare **fund master** rows (`welfare_funds`) are preserved; transactional welfare data (`welfare_requests`, `welfare_fund_allocations`) is cleared with other financial activity.