# Phase P6: Cashier Closing, Owner Dashboard, Imports and Go-live, Report

**Date:** 2026-12-02
**Plan:** [p6-closing-dashboard-imports-and-go-live-plan.md](p6-closing-dashboard-imports-and-go-live-plan.md) v1.0 (approved with the recommended defaults: an optional opening float each day; a supervisor or the owner approves, never the person who submitted; unsubmitted closings are reminded, not blocked; the price list from our template and customers as they visit; Backblaze B2 or Cloudflare R2, go-live on a Monday or Tuesday)
**Branch:** `development`
**Status:** Waiting for your review and approval. Go-live itself (checklist from T−10 days) starts after you approve.

---

## 1. What you can do now

Milestone **Release 1** is built: every person who took money closes their day against what the system expected, you have one screen for the money and what needs your attention, your data can be imported, and production has backups, monitoring and a go-live plan.

| # | Try this | Screenshot |
|---|---|---|
| 1 | As **Emeka**, take two cash payments, then open **End of day**. It expects ₦24,000 in cash from his own payments. With a ₦5,000 float and ₦27,000 counted, it shows **-₦2,000.00 short** at once, and the note becomes required. | [end of day](p6-screenshots/01-desk-end-of-day-short.png) |
| 2 | **Submit end of day**: the figures are frozen and the screen says why no more money can be taken for that day. | [submitted](p6-screenshots/02-desk-end-of-day-submitted.png) |
| 3 | Another payment for today is refused, with the reason and what to do. Tomorrow works as normal. | [refused](p6-screenshots/03-payment-refused-after-closing.png) |
| 4 | As **Ngozi**, **Admin > Closings** lists the closings waiting, with each difference in red, and the day's POS total across everyone for a shared terminal. | [closings](p6-screenshots/04-admin-closings.png) |
| 5 | Open one: expected against declared per method, the float, the note, each transfer and the history. **Approve**, or **Return** with a reason. Nobody approves their own. | [detail](p6-screenshots/05-admin-closing-detail.png) |
| 6 | A returned closing tells the person why; they correct it and submit again. Both submissions are kept. | [returned](p6-screenshots/06-desk-end-of-day-returned.png) |
| 7 | As **Adunni**, **Admin** opens on the **Dashboard**: Billed, Collected and Outstanding (labelled so they are never confused), Needs attention, money by method, amounts owed by age, end of day, bank transfers, visits and services, discounts and tax, and recent sensitive activity, for today, this week, this month, this year or your own dates. | [dashboard](p6-screenshots/07-owner-dashboard-month.png), [on a phone](p6-screenshots/14-owner-dashboard-phone.png) |
| 8 | **Needs attention**: bills with an exception, changed prices, discounts above a limit, removed items, reversals, refunds, end-of-day differences and transfers not received. **Mark as reviewed** takes it off the list; it stays in the reports. | [needs attention](p6-screenshots/08-needs-attention.png) |
| 9 | **Reports**: revenue, payments by method, outstanding balances, transfers, discounts and tax. Each matches its dashboard figure and downloads as CSV for Excel. | [payments](p6-screenshots/09-report-payments.png), [outstanding](p6-screenshots/10-report-outstanding.png) |
| 10 | **Imports**: download the customer or price-list template, upload CSV or Excel, and see every problem by row and field before anything is saved. Fix the file, upload again, **Import**: all rows or none. | [check](p6-screenshots/11-import-check-with-errors.png), [history](p6-screenshots/12-import-history.png) |
| 11 | **Audit**: search every recorded action by dates, person, action and visit reference. | [audit](p6-screenshots/13-audit-search.png) |

**On your machine:** run `php artisan migrate`, then `php artisan app:demo --fresh` for the full history with closings (it rebuilds the database; about 3 minutes). Steps to try are in [demo-data.md](../demo-data.md#things-to-try-in-phase-6).

**New documents:**

| For | Document |
|---|---|
| Go-live | [go-live-checklist.md](../go-live-checklist.md) (T−10 days to cutover, rollback, end of hypercare), [hypercare-log.md](../hypercare-log.md) |
| Security | [security-review-r1.md](../security-review-r1.md), **for your sign-off** |
| Your host | [backups.md](../runbooks/backups.md), [restore.md](../runbooks/restore.md) (with the drill record), [monitoring.md](../runbooks/monitoring.md), [production-env.md](../runbooks/production-env.md); the cPanel and VPS runbooks link them |
| Staff | One page per role: [employee](../guides/employee.md), [cashier](../guides/cashier.md), [supervisor](../guides/supervisor.md), [owner](../guides/owner.md); the desk guide gains [End of day](../desk-billing-guide.md#end-of-day) |
| Reference | [permissions.md](../permissions.md) (Phase 6 rules), [demo-data.md](../demo-data.md) |

## 2. Results

All run on this machine against MySQL 8.4.

| Check | Result |
|---|---|
| Backend tests (unit, feature, architecture, concurrency) | **640 passed**, about 99,830 assertions (P5: 580) |
| Concurrency, real parallel PHP processes | A submit racing a payment for the same person and day: either the payment is in the closing's figures or it is refused, never lost between them. Passed 3 runs out of 3, with the P5 races. |
| Pint, Larastan level 6 | Pass, 0 errors |
| OpenAPI contract up to date | Pass (106 paths, P5: 88) |
| Dependency audits | Composer: none. pnpm: 2 moderate in a build-time tool, below the CI threshold (security review §4) |
| Frontend lint, type check | Pass |
| Frontend unit tests | **106 passed** (P5: 96) |
| Static build, export check, no em-dashes | Pass |
| **Browser tests** (Chromium, real API, separate sessions per person) | **28 passed**, no retries, in CI mode with the browser on UTC (P5: 25) |
| Demo history | About 1,550 visits and 1,700 payments as in P5, plus 179 closings through the real actions (one ₦2,000 shortage, one returned and resubmitted, yesterday's waiting, today's in Draft), in 195 seconds |
| Speed (90-day demo, this machine) | Dashboard 0.3 to 0.5 s for any period up to a year; each report under 0.1 s (target: under 2 s) |
| **Restore drill no. 1** (developer machine) | Backup 0.58 MB in 3 s; restore 5.4 s (7 s in all); 9 table counts and the payment, invoice, refund and closing totals match. Repeated with a database user without DROP: refused cleanly, then restored in 4.4 s once DROP was given. Recorded in [restore.md](../runbooks/restore.md#drill-record). |
| Least-privilege database user | Migrations, the 90-day demo load, a backup and preflight all pass with only the privileges in [production-env.md](../runbooks/production-env.md#database-user) |
| Container deployment verification | **Runs on GitHub after your push.** New this phase: an S3-compatible server (MinIO) next to the stacks, an encrypted backup to the server and the bucket, the database emptied and restored from the bucket with counts compared, the no-store header, and a CSRF refusal check (HSTS needs https, so it is tested in `SecurityHeadersTest`). Not run on this machine (no Docker). |

## 3. Acceptance criteria

| Criterion (roadmap P6) | Proven by |
|---|---|
| A day's closing for two cashiers shows the correct expected amounts by method and flags a −₦2,000 cash discrepancy | `ClosingTest::test_scenario_14_8_...` (§14.8: cash ₦50,000, POS ₦30,000, transfers ₦20,000; ₦48,000 declared gives −₦2,000 and needs a note); `test_people_see_only_their_own_closing_and_approvers_see_the_list_and_the_day_pos_total` (two cashiers, each with their own figures; the POS day total is the sum); browser test "a cashier closes the day ₦2,000 short with a note..." |
| A submitted closing blocks further payments by that cashier | `ClosingTest::test_a_submitted_day_blocks_only_that_day` (payments, refunds and reversals refused for that day only; RR-15), the concurrency race, the browser test |
| The dashboard billed total equals the sum of invoices | `DashboardTest::test_billed_is_the_sum_of_live_invoices_...` (every dashboard figure equals its report, FR-DASH-010) and a randomised check over the demo history |
| The restore drill succeeds within 4 hours | Drill no. 1 in seconds on this machine; CI repeats it from the bucket on every push. **On your host: checklist T−10.** |
| Security review signed off; production live; hypercare log open | Review written, waiting for your signature. Production and hypercare follow the go-live checklist after you approve. |

Also covered, from the plan's test list: a rejected transfer's reversal is left out of the expected transfer figure (RR-16); period edges at midnight Lagos; import fixtures valid, invalid, duplicate in the file and in the database, all-or-nothing, and Excel and CSV giving the same check; CSV formula guard; audit search filters, paging and isolation; every new endpoint in the permission matrix; backup and preflight tests.

## 4. Security review

The full review against SRS §10 and ASVS level 1 is [security-review-r1.md](../security-review-r1.md): 20 of 24 requirements met, 3 met except their shared-device PIN parts (P8), and the audit hash chain in P8 by plan. Nothing is open before go-live.

The phase's own points:

| Topic | How it is handled |
|---|---|
| Money after closing | The closing is checked under the same lock and transaction as every payment, refund and reversal; a race between submit and payment is tested with real parallel processes. |
| Segregation of duties | Nobody approves or returns their own closing (owner exempt, flagged); only the owner reopens. |
| Imports | Owner only; files outside the web root, deleted after use; 5 MB and 5,000 rows; cells read as text; every row checked before anything is saved. |
| Exports | CSV cells that could run as formulas are made safe; reports need `report.financial`. |
| Transport and caching | HSTS on the API (and already on the web app); every API response `no-store`. |
| Backups | AES-256 encrypted archives, a bucket key limited to one bucket, failure emails; preflight fails in production when backups are off or unencrypted. |

## 5. Plan tasks

| Plan | Delivered |
|---|---|
| 3.1 Database | Closings, closing lines (frozen per submission), closing history, import batches and row results |
| 3.2 Closing | Expected figures from the person's own events; declaration, float, note; submit, approve, return, reopen; automatic drafts; morning reminders; the money gate in every payment, refund and reversal |
| 3.3 Dashboard and reports | Dashboard, Needs attention (P4 items plus discounts, removed items, reversals, refunds, end-of-day differences and transfers), five reports with CSV; dashboard and reports share their queries |
| 3.4 Imports | Templates (CSV and Excel), check, duplicates, all-or-nothing import, history |
| 3.5 Audit search | Filters, paging, plain-words descriptions shared with the visit history |
| 3.6 Hardening | H1 backups, H2 monitoring (heartbeat and `/up` with a database check), H3 HSTS, H4 production settings, log retention and the database user (preflight checks logs and backups), H5 security review, H6 restore command and drill no. 1 |
| 3.7 Web app | W1 to W7 as planned |
| 3.8 Go-live | G1 demo closings; G2 checklist; G3 role guides; G4 runbooks; G5 hypercare log. G6: no pilot findings have come back yet. G7: you tag `v1.0.0` after the security sign-off and the drill on your host. |

## 6. Where I changed the plan

1. **HSTS for one year, not six months.** The web app already sent one year since P1; the API now matches, so the two never disagree.
2. **A closing changed by someone else gives `STALE`**, the code every other screen already uses, not `CONFLICT`.
3. **Two more error codes:** `DECLARATION_INCOMPLETE` (submit without the cash count, the POS total or the transfer tick) and `IMPORT_FAILED` (a row that passed the check fails while saving; nothing is kept).
4. **A transfer refund is taken off the expected transfer figure**, like cash and POS refunds, so the closing matches what really came in.
5. **A negative POS total is allowed.** A terminal slip can be negative after a POS refund.
6. **Duplicate price-list rows are always skipped.** "Create anyway" applies to customers only; two services with the same name in one category would confuse the desk.
7. **An import is refused while any row has an error.** You fix the file and upload it again, so the history always matches a real file.
8. **One new backend dependency:** `league/flysystem-aws-s3-v3`, for the off-site bucket. The AWS SDK is trimmed to S3 only (5.2 MB in the release package).
9. **Nginx security headers fixed.** An `add_header` inside a `location` drops the server-level ones, so the VPS config now repeats them in each location (found while adding HSTS).
10. **Staff performance and bonuses on the dashboard (FR-DASH-006, 007) are in P7**, as the plan's §8 says, with the performance reports.
11. **Found during the security review and fixed:** the nightly backup would have failed on a hosting database user (`--no-tablespaces`); `/up` now reports a lost database; API responses are `no-store`; a missing off-site bucket warns instead of blocking the first production install (go-live still waits for it); the restore says clearly when the database user may not drop tables; the smoke test checks that a request without the CSRF header is refused; preflight warns about production log settings. Small wording fixes from the screenshots: the admin menu wraps on a wide screen instead of hiding Imports and Audit; the audit search names the person and the day of a closing.

## 7. Things you should know

1. **Your turn: the security review.** Read [security-review-r1.md](../security-review-r1.md), especially §5 (three decisions with defaults), and sign §6.
2. **Your turn: the bucket.** Create the Backblaze B2 or Cloudflare R2 bucket and keep the archive password away from the server ([backups.md](../runbooks/backups.md)). Production installs without it, but preflight warns and go-live waits for it.
3. **Your turn: choose the cutover day** (a Monday or Tuesday) and start the [go-live checklist](../go-live-checklist.md) at T−10 days. Restore drill no. 1 on your host is part of T−10.
4. **The database user on your host** should have only the privileges in [production-env.md](../runbooks/production-env.md#database-user), not All Privileges. If production is already set up with All Privileges, it still works; tightening it is on the checklist.
5. **Pilot findings (G6):** none have come back to me yet. Anything the pilot finds that needs code is fixed before cutover; larger items come to you first.
6. **Customers at go-live:** without a MyCantant export, customers are created as they visit (P6 Q4). The customer template is ready if you get a list later.
7. **Still open, unchanged:** the 20-failures-per-address sign-in rule and trusted proxies (security review §5).

## 8. Commit plan

Nothing is staged. Run these from the repository root, in order, then push.

1. **Dependency fix** (the cross-spawn advisory that stopped CI; not yet committed)

   ```bash
   git add frontend/pnpm-workspace.yaml frontend/pnpm-lock.yaml
   git commit -m "fix(frontend): pin cross-spawn to a patched version for the dependency audit"
   ```

2. **Backend**

   ```bash
   git add backend
   git commit -m "feat(backend): end-of-day closing, dashboard, reports, imports, audit search and backups

   - Closings from each person's own payments, reversals and refunds, with
     float, POS slip and transfer check; submit, approve, return, reopen;
     a submitted day blocks that person's money actions for that day
   - Dashboard and five reports sharing one set of queries, CSV export
     with a formula guard; Needs attention gains discounts, removed items,
     reversals, refunds, closing differences and transfers
   - Customer and price-list imports from CSV or Excel: check, duplicates,
     all-or-nothing, history
   - Audit search with plain-words descriptions
   - Encrypted nightly backups to the server and an S3-compatible bucket,
     restore command, preflight backup and log checks, HSTS and no-store
     headers, a database check on /up
   - Demo closings on the 90-day history
   - 640 tests: concurrency, isolation, permission matrix"
   ```

3. **Frontend**

   ```bash
   git add frontend
   git commit -m "feat(frontend): end of day, closings review, dashboard, reports, imports and audit

   - Desk: End of day with expected and declared figures per method
   - Admin: Closings to approve, return or reopen; the owner's Dashboard
     with a period picker; Reports with CSV download; Imports; Audit
   - Needs attention shows amounts and end-of-day items
   - Admin menu wraps on wide screens
   - Browser tests for closing, imports, reports and audit"
   ```

4. **Infrastructure**

   ```bash
   git add infrastructure
   git commit -m "ci(verify): backup and restore drill against S3-compatible storage, cache and CSRF checks

   - MinIO next to the cPanel and VPS stacks; backup, empty, restore from
     the bucket, compare counts
   - MySQL client tools in both images
   - Nginx repeats the security headers in each location and adds HSTS
   - Smoke test: no-store and a refused request without CSRF"
   ```

5. **Docs**

   ```bash
   git add docs
   git commit -m "docs: P6 report, security review, go-live checklist, runbooks and role guides

   - Phase 6 report with screenshots; plan marked approved
   - Security review for Release 1 (SRS 10 and ASVS level 1)
   - Go-live checklist with rollback, hypercare log
   - Runbooks: backups, restore with the drill record, monitoring,
     production settings and the database user
   - One-page guides for each role; End of day in the desk guide
   - Demo steps and permission rules for Phase 6; OpenAPI description"
   ```

6. **Check and push**

   ```bash
   git status            # should say "nothing to commit, working tree clean"
   git log --oneline -6
   git push
   ```

## 9. Approval

Please review, push, and share the GitHub Actions results (CI: Backend, Frontend, Browser tests; Verify deployment: cPanel and VPS, which now include the backup and restore drill). When you approve P6, sign the security review and start the go-live checklist on the date you choose; I stay available for cutover and hypercare. The P7 plan (staff performance and bonuses) comes after your approval, before anything is built.
