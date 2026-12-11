# Phase 1 findings (before fixes)

Read-only. Confirmed against the tree on branch `audit/financial-security-2026-12-11` after commit `5c3de45`. Baseline: PHPUnit 127 tests, 365 assertions, OK, PHP 8.2.4, SQLite `:memory:`. Local database is MariaDB 10.4.28, schema `dreamers_assoiciation`, 83 tables, 0 members and 0 ledger rows.

Sources cross-checked in code: money-movement review, schema review, authorization review. Claims that did not match the code are listed under "Not confirmed".

## Not confirmed (do not "fix")

- **Partial loan repayment.** `LoanService::repay()` rejects any amount that is not full principal plus interest, and it allows only one repayment. `LoanApiTest::test_repay_rejects_an_amount_that_does_not_match_principal_plus_interest` matches that rule and passed. Leave both alone unless the owner wants partial repayment.
- **Approval skip when no workflow is configured** is written as the product rule in `ApprovalService::createRequest()` / `autoApprove()`: an unmarked module posts immediately, recorded as approved by the requester. That is not an accidental bypass. Changing it to default-deny would change live behaviour. Owner decision.

## Confirmed findings

### F1 — HIGH — Reports summary income/expense ignores the ledger account types

- **Where:** `app/Services/ReportService.php` `summary()`
- **Problem:** The finance block sums `transaction_entries` only when `transactions.type` is `income` or `expense`. Subscription income, fines, charges, and loan interest post under other transaction types. A cancelled income is a reversal with a different type, so it is not netted.
- **Disagrees with:** `ProfitLossService::balances()`, which sums posted entries on accounts whose `type` is `income` or `expense` (credit−debit for income, debit−credit for expense).
- **Impact:** `/api/reports` summary net surplus can omit the association's main income and can keep cancelled amounts.
- **Fix:** Rebuild the finance block from the same account-type movements as Profit & Loss. Keep the response keys `transactions`, `income`, `expense`, `net`.
- **Verify:** Post a subscription payment and cancel an income; summary finance totals must match P&L for the same dates.

### F2 — HIGH — New member password is the member's email, and the API does not force a change

- **Where:** `app/Services/MemberService.php` `create()` sets `Hash::make($data['email'])` and `must_change_password=true`. `ForcePasswordChange` is appended only to the web stack (`bootstrap/app.php`). No `POST /api/auth/change-password`.
- **Impact:** Anyone who knows the email can call `POST /api/auth/login` and use the bearer token. The web UI would redirect to change-password; the API will not.
- **Fix (already specified):** Add `POST /api/auth/change-password`, then reject other API routes while the flag is set, allowing only change-password, logout, and profile. Stop using the email as the password; issue a setup token instead. Do not turn the flag on for API clients before the endpoint exists.

### F3 — HIGH — Identity files are on the public disk

- **Where:**
  - `MemberService::create()` stores `nid_document` on `public`. `Member::getNidDocumentUrlAttribute()` returns `asset('storage/...')`.
  - `NomineeService::create()` stores nominee photos on `public` under `nominees/{member}/photos`.
  - `NoticeController` stores notice attachments on `public`.
  - Profile photos use the same public disk (lower sensitivity, same pattern).
- **Impact:** A guessed or leaked `/storage/...` URL downloads the file with no login.
- **Fix:** Private disk plus an authorized download route. Keep API field names. Ship a command that moves existing files without deleting a file that failed to copy.

### F4 — HIGH — Posted journals and ledger lines are mutable, and entry delete cascades

- **Where:** `transactions` / `transaction_entries` migrations. `transaction_entries.transaction_id` is `cascadeOnDelete()`. `Transaction` and `TransactionEntry` `$fillable` includes amounts, dates, and status. No `updating`/`deleting` guard. No `Transaction::delete()` call was found in `app/`.
- **Impact:** A tinker session, a future controller, or a raw delete removes the journal and every line. An in-place update rewrites history instead of reversing it.
- **Fix:** Model guard: posted rows cannot be updated or deleted except reversal metadata. Migration: change the entry FK to `restrictOnDelete()`. Do not rewrite existing rows.

### F5 — HIGH — Deleting a non-active member cascades share history

- **Where:** `member_shares.member_id` is `cascadeOnDelete()` (`2026_08_20_174307_create_member_shares_table.php`). `MemberController::destroy()` hard-deletes any member whose status is not `active`. `Member` has no `SoftDeletes`.
- **Impact:** Suspending then deleting a member removes share purchase rows. Loans and subscription payments use `restrictOnDelete`, so those deletes throw instead of cascading; share rows do not get that protection.
- **Fix:** `restrictOnDelete()` on `member_shares.member_id`. Refuse delete when financial children exist. Soft-delete is a separate owner decision.

### F6 — MEDIUM — Cash and bank can go negative on every outflow except teller

- **Where:** `AccountingService::post()` locks accounts and checks that debits equal credits. It does not read the cash/bank balance. `allow_negative_balance` is enforced only in `TellerService`. Confirmed callers with no cash check: expense post, loan disburse, welfare disburse, member-exit settle, investment purchase, land purchase, meeting expense, tour expense, asset disposal cash leg.
- **Welfare** checks the welfare fund allocation, not the cash account.
- **Fix (do not change today's behaviour):** a setting, default **allow** (current behaviour), with **warn** and **block** modes. Block must run inside the same transaction as the post, using the locked account balance.

### F7 — MEDIUM — No accounting-period bound on `transaction_date`

- **Where:** `AccountingService::post()` and `createDraft()` store the caller date with no minimum, maximum, or closed-through check.
- **Fix:** optional `books_closed_through` setting (null = no close). Reject dates on or before it. A max future date needs an owner number; do not invent one and turn it on by default.

### F8 — MEDIUM — Requester can approve their own request when the workflow assigns them

- **Where:** `ApprovalService::approve()` requires `approver_user_id === userId`. It does not compare `userId` with `requested_by`.
- **Impact:** Segregation of duties fails when the workflow step names the same user who created the request.
- **Fix:** reject when `requested_by === userId`, unless the owner wants an explicit override. Do not change the "no workflow configured" auto-approve path without that decision.

### F9 — MEDIUM — Posted income `member_id` can be changed

- **Where:** `IncomeService::update()` blocks amount, accounts, and date after `finance_transaction_id` is set, and still writes `member_id`.
- **Impact:** Member attribution changes with no ledger trace.
- **Fix:** reject `member_id` changes once the income is posted.

### F10 — MEDIUM — Meeting and tour expenses post immediately, with no idempotency key

- **Where:** `MeetingService::addExpense()`, `TourService::addExpense()`. Both call `AccountingService::post()` inside a transaction and omit `idempotency_key`. They do not go through `ApprovalService`.
- **Impact:** A double submit creates two expenses and two journals. Cash can go negative (F6).
- **Fix:** client or row idempotency key. Approval integration is an owner decision (land and investment purchases also post without the approval engine).

### F11 — MEDIUM — Financial audit logs are deleted after six months

- **Where:** `routes/console.php` schedule name `activity-log:prune` deletes every `ActivityLog` older than six months.
- **Fix:** keep finance-module rows by default. Make retention configurable. Default for financial actions: do not delete.

### F12 — MEDIUM — Backup import blocklist is not a security boundary

- **Where:** `BackupService::validateSqlFile()` rejects a short list of substrings (`drop database`, `grant all privileges`, …). Comments, split tokens, and other statements pass. `import()` runs `mysql < file` with no maintenance mode.
- **Already present:** `BackupController::import` requires System Analyst and `backup_import_enabled`, stores the upload on the local disk, and calls `BackupService::run('pre_import')` before import. A failed import returns `$e->getMessage()` to the client (line 152).
- **Fix:** require an explicit confirmation flag and enable maintenance mode around the import. Keep the safety backup. Return a generic error to the client and log the detail. Do not trust the substring list.

### F13 — MEDIUM — UserSeeder resets a live super-admin password

- **Where:** `database/seeders/UserSeeder.php` `updateOrCreate` on a fixed email and writes a new password hash on every seed.
- **Fix:** read the email and initial password from env. If the user row exists, do not change `password`.

### F14 — MEDIUM — `.env.example` is not production-safe

- **Where:** `.env.example` has `APP_ENV=local` and `APP_DEBUG=true`.
- **Fix:** document production values (`APP_ENV=production`, `APP_DEBUG=false`) and keep local overrides commented.

### F15 — MEDIUM — One-active-subscription and one-outstanding-loan are application locks only

- **Where:** `member_subscriptions` indexes `(member_id, is_active)` but does not make "one active" unique. `loans` has no partial unique for outstanding statuses. `subscription_payments.transaction_reference` is indexed, not unique.
- **Impact:** two concurrent verifies can both pass the PHP check.
- **Fix:** partial unique indexes on MariaDB 10.4 need a generated column or a trigger (10.4 has no partial indexes). Confirm the production engine before adding them. Concurrency test belongs on a throwaway MariaDB, not the empty local schema's "production" label.

### F16 — MEDIUM — No CHECK constraints on journal lines

- **Where:** `transaction_entries.debit` / `credit` are `decimal(15,2)` default 0. No CHECK in any migration. `AccountingService::normalizeEntries()` rejects negatives and both-sides-positive in PHP only.
- **Fix:** `CHECK (debit >= 0 AND credit >= 0 AND NOT (debit > 0 AND credit > 0))` if the production MariaDB version accepts it (10.4.28 does, from 10.2.1).

### F17 — MEDIUM — Document update and delete skip the read ACL

- **Where:** `DocumentController::show()` and `download()` call `canAccess()`. `update()` and `destroy()` do not. Routes still require `Document.update` / `Document.delete`.
- **Impact:** a staff user who can update documents can alter or replace a `private` document they are not allowed to read.
- **Fix:** call `canAccess()` on update and destroy.

### F18 — MEDIUM — Member meeting detail returns every attendee's email and mobile

- **Where:** `MemberMeetingController::show()` eager-loads `member.user:id,name,email,mobile` for all attendees after the meeting visibility check.
- **Impact:** any member who can open the meeting receives the contact list.
- **Fix:** return the caller's attendance row, or omit email and mobile on the member portal.

### F19 — MEDIUM — Excel exports do not neutralize formula injection

- **Where:** `app/Exports/GenericReportExport.php` writes raw row values. Member names and descriptions come from user input (`ReportService` member export).
- **Impact:** a name starting with `=` can run as a formula when the file is opened in Excel.
- **Fix:** prefix cells that start with `=`, `+`, `-`, `@`, tab, or CR with a single quote, in one export helper.

### F20 — LOW — Failed login logs the raw login string

- **Where:** `AuthService::authenticate()` and the `Failed` listener in `AppServiceProvider`.
- **Impact:** activity log stores the typed login (email, mobile, or a mistyped password if the user typed it in the login field).
- **Fix:** log a redacted identifier. Do not store the raw string.

### F21 — LOW — `AuthController::register` has no route

- Dead method. Leave it or remove it in a cleanup commit. Not a financial fix.

### F22 — LOW — `RoleController::update` can rename `is_system` roles other than `system_analyst`

- `update()` blocks only `name === 'system_analyst'`. `destroy()` blocks every `is_system` role. An admin can rename `admin` or `member`.
- **Fix:** reject name changes when `is_system` is true.

### F23 — LOW — Three subscription generation commands

- Scheduler uses `subscriptions:generate-dues` and `subscriptions:apply-fines` only, and comments say not to schedule `subscriptions:process`. Confirm the other two commands are unused before deleting them.

### F24 — LOW — `finance_transaction_id` foreign keys use `nullOnDelete`

- Subsidiary rows (payments, dues, incomes, expenses, charges, teller, investments, land, assets) keep their row and lose the journal link if a `transactions` row is deleted. Combined with F4. Prefer `restrictOnDelete()` once posted journals cannot be deleted.

### F25 — LOW — Member notice list assigns notice HTML to `innerHTML`

- **Where:** `resources/views/member/notices.blade.php` `stripHtml()` sets `element.innerHTML` from notice `content`, then reads `textContent`.
- **Impact:** A notice body with an event handler can run in the member browser while the text is being stripped. Display of the result is escaped later; the parse step is not.
- **Fix:** strip tags without parsing them as HTML, or sanitize on save.

## Flows checked and left alone

- Welfare disburse/reverse: transaction, row locks, idempotency keys, reversal swaps debit and credit. No cash check (F6).
- Member share verify: pending until approval, idempotency key `member-share:verify:{id}`. No `redeem()`; exit settlement retires shares.
- Loan disburse/repay: locks, idempotency, full repayment only.
- Land sale/purchase and asset disposal: idempotency keys and status guards. No approval engine (owner decision, with F10).
- Depreciation: per-asset period lock and idempotency key.
- Member portal loans, welfare documents, nominees, feedback attachments, exit cancel, and due payment check `member_id`. Notification ids are scoped to the user.
- Backup import route is System Analyst plus a settings flag, and the controller already creates a pre-import safety backup.
- Money columns in migrations are `decimal`. No `float`/`double` money columns.

## Owner decisions still required

1. Negative cash: keep **allow** as the default, and add warn/block? (recommended, matches current behaviour)
2. Books closed through: setting only, or also a max future date? What is the max?
3. Partial loan repayment: current code says no. Confirm that stays.
4. Keep financial activity logs forever, or a longer retention than 6 months?
5. Sanctum token lifetime for the mobile app (default in config is 43200 minutes).
6. Production engine and version. This machine's configured database is MariaDB 10.4.28 and it is empty. Partial unique indexes and CHECK constraints depend on that answer.
7. Should a missing approval workflow keep auto-posting? The code says yes.
8. Should meeting/tour expenses, land purchases, and investments require the approval workflow?
9. May a workflow assign the requester as approver?
