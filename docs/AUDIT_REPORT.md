# Dreamers Association — Financial & Security Audit Report

**Branch:** `audit/financial-security-2026-12-11`  
**Report date:** 2026-12-11  
**Scope:** Double-entry accounting, Sanctum API, admin Blade UI, members portal  
**Test baseline:** PHPUnit on SQLite `:memory:` — **160 tests, 486 assertions** on this branch  
**Local DB reviewed:** MariaDB 10.4.28 schema (empty data at audit start)

---

## Executive summary

This audit mapped ~500 routes, 71 models, and core money flows, documented findings in `docs/AUDIT_FINDINGS.md`, and shipped **corrective code in small commits** with regression tests. High-risk issues addressed include **report summary vs P&L drift**, **weak member API credentials**, **public identity files**, **mutable posted journals**, **share history cascade on member delete**, **approval self-approve**, and **backup import safety**.

**Policy-sensitive behaviour** (partial loan repayment, auto-post when no approval workflow, max future journal dates) was **not changed** without owner sign-off. New **settings** expose cash/bank guard and books-closed dates with defaults that preserve prior behaviour (`cash_balance_policy=allow`, empty `books_closed_through`).

---

## Methodology

| Phase | Activity | Artifact |
|-------|----------|----------|
| 0 | Read-only map, verify prior fixes, PHPUnit baseline | Branch `5c3de45` baseline (127 tests) |
| 1 | Cross-review money, schema, auth/IDOR | `docs/AUDIT_FINDINGS.md` (F1–F25) |
| 2–3 | Failing tests → fixes → re-run suite | Commits below |
| 4 | Performance | **Not measured** in this pass (recommend P&L/summary endpoints on staging data) |
| 5 | This report | `docs/AUDIT_REPORT.md` |

---

## Fixes delivered (by theme)

### Reporting & ledger integrity

- **F1** — `ReportService::summary()` finance block aligned with account-type movements (`9c9ccfc`).
- **F4** — Posted `Transaction` / `TransactionEntry` model guards; FK `restrictOnDelete` on `transaction_entries`; MariaDB CHECK on debit/credit (`a4d4217`, `b3bc08c`, migration `2026_12_11_000004`).
- **F9** — Posted income cannot change `member_id` (`a4d4217`).

### Authentication & secrets

- **F2** — Random member passwords; `POST /api/auth/change-password`; `EnsurePasswordChanged` on API (`1a724e7`).
- **F20** — Failed-login audit uses `audit_redact_login()` (`9d944e9`).

### Files & privacy

- **F3** — Member NID, nominee photos, and **notice attachments** on **private** disk + authorized download; `identity-files:move-private` moves all three (`8319c79` + follow-up). **Profile photos remain public** (lower sensitivity).

### Access control & data exposure

- **F17** — Document `canAccess()` on mutations (`9d944e9`).
- **F18** — Member meeting detail omits other attendees’ email/mobile (`9d944e9`).
- **F8** — Requester cannot approve own approval request (`b3bc08c`).
- **F22** — System role names cannot be renamed (`b3bc08c`).
- **F25** — Notice list `stripHtml()` without `innerHTML` (`b3bc08c`).

### Operations & compliance

- **F5** — `member_shares` FK restrict; API refuses delete when financial children exist (`b3bc08c`).
- **F11** — `activity-log:prune` with configurable retention; finance modules exempt (`9d944e9`).
- **F13 / F14** — Safe `UserSeeder`; `.env.example` production notes (`9d944e9`).
- **F12** — Backup import: `confirm_import=IMPORT`, maintenance mode, generic errors; UI updated (`6aac262`, partial earlier on error messages).
- **F10** — Meeting/tour expense **idempotency_key** on API + DB unique indexes (`6aac262`).
- **F19** — Excel export cell sanitization (`9d944e9`).

### Accounting controls (new)

- **F6** — Setting `cash_balance_policy`: `allow` (default), `warn`, `block` on cash/bank **credit** lines in `AccountingService::post()` / draft post.
- **F7** — Setting `books_closed_through` (empty = open); rejects dates on or before close.

### Earlier branch commit (pre-findings doc)

- **5c3de45** — Privilege guards, active-user middleware, teller blocklist/idempotency, rounding, ledger indexes, API rate limits, loan query fixes.

---

## Commits on audit branch (newest first)

```
6aac262  Meeting/tour expense idempotency; backup import hardening
b3bc08c  Share delete protection; ledger FKs; self-approve; system roles; notice XSS
9d944e9  Exports, documents, audit prune, seeder, backup errors
8319c79  Private identity files
1a724e7  API password change
a4d4217  Posted journal / income immutability
9c9ccfc  Report summary vs P&L
a4e57f6  AUDIT_FINDINGS.md
5c3de45  Privilege / teller / indexes (baseline fixes)
```

---

## Findings intentionally not changed

| Item | Reason |
|------|--------|
| Partial loan repayment | Code requires full principal+interest; product rule |
| Auto-post when no approval workflow | Documented product behaviour in `ApprovalService` |
| Max future `transaction_date` | No owner limit provided |
| F15 DB partial uniques | Needs production MariaDB concurrency test |
| Member profile photos public | Lower sensitivity; optional future hardening |

---

## Open / follow-up work

| ID | Severity | Summary |
|----|----------|---------|
| Phase 4 | — | Before/after timing on reports, ledger lists, member dashboards |
| F3 | HIGH | **Done** for NID, nominees, notice attachments; profile photos optional |
| F15 | MEDIUM | MariaDB concurrency uniques shipped in migration `2026_12_11_000006` — validate on staging data (duplicate references / twin actives) before production |
| F21 | LOW | **Done** — removed unrouted `AuthController::register` |
| F23 | LOW | **Done** — legacy `subscriptions:generate` / `subscriptions:process` delegate to scheduled commands |
| F24 | LOW | **Done** — `finance_transaction_id` → `restrictOnDelete` on subsidiary tables (migration `2026_12_11_000006`) |

---

## Owner decisions still required

1. **Negative cash** — Default is **allow** via `cash_balance_policy`; confirm **warn/block** for production.
2. **Books close** — Set `books_closed_through` when year-end process is defined.
3. **Max future journal date** — If required, provide the limit before enabling.
4. **Partial loan repayment** — Confirm current “full repay only” stays.
5. **Audit log retention** — `activity_log_retention_months` (0 = keep all non-pruned general logs; finance never pruned).
6. **Sanctum token lifetime** — Mobile app policy (config default 43200 minutes).
7. **Production DB version** — Confirms CHECK + index strategies (10.4.28 local).
8. **Approval** — Auto-post without workflow; meeting/tour/land/investment approval requirements; self-approve override (currently **denied**).
9. **Identity** — Run `php artisan identity-files:move-private` after deploy of `8319c79`.

---

## Deployment checklist

1. Merge `audit/financial-security-2026-12-11` after review.
2. `composer install --no-dev` (production).
3. `php artisan migrate --force`
4. `php artisan identity-files:move-private` (if upgrading identity work).
5. Set `APP_ENV=production`, `APP_DEBUG=false`, seed passwords via env (never re-seed over live passwords).
6. Configure **Settings**: `cash_balance_policy`, `books_closed_through`, `activity_log_retention_months`, `backup_import_enabled`.
7. Ensure scheduler runs `activity-log:prune` if retention &gt; 0.
8. Run PHPUnit on CI/staging before production.

---

## Test commands

```bash
php vendor/bin/phpunit
```

Key suites added on this branch: finance summary, immutability, API password, private identity files, document ACL, meeting PII, export sanitize, audit prune, member delete guard, approval self-approve, expense idempotency, backup import, accounting guards.

---

*Prepared as part of the financial/security audit workflow. Detailed pre-fix analysis remains in `docs/AUDIT_FINDINGS.md`.*