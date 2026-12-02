# Phase P6: Cashier Closing, Owner Dashboard, Imports and Go-live, Detailed Plan

**Version:** 1.0
**Date:** 2026-12-01
**Status:** Approved by the product owner on 2026-12-01.

**Approval notes:** all five questions use the recommended defaults. Q1: the cashier enters an optional opening float each day (₦0 when empty). Q2: a supervisor or the owner approves closings, never the person who submitted it (the owner may approve their own, flagged). Q3: unsubmitted closings are reminded (morning notification and dashboard), not blocked. Q4: no MyCantant export yet, so go-live imports the price list from the template and customers are created as they visit (or imported later from the template). Q5: Backblaze B2 or Cloudflare R2 for off-site backups, go-live on a Monday or Tuesday morning in a week the owner picks.

**Roadmap reference:** Stage 4 v1.2, P6 (**Release 1: production go-live**). **Requirements:** SRS v1.2 §4.16 (FR-CASH-001 to 011), §4.19 (FR-DASH-001 to 005 and 008 to 016), FR-AUD-007, FR-AUD-008, §4.21 (FR-IMP-001 to 008), §7.6.6, BR-025, BR-026, BR-050, §10 (security review), NFR-PERF-001 and 003, the go-live plan in roadmap §5.3. **Scenarios:** §14.8, §14.7 step 4, §14.11 step 6, §14.17 step 2, §14.25 step 7.

**Estimate:** about **12 to 14 working days** of build (2 to 3 weeks), then go-live on a date you choose and 2 weeks of hypercare.

---

## 1. Objective

Control the money every day and give you one screen that shows what needs your attention, then move the salon onto the system in production. At the end of P6 each person who took money closes their day against what the system expected, you see every shortfall, and your real customers and price list are loaded. This is Release 1: the salon stops using MyCantant for new visits.

## 2. What you will be able to see at the end

1. **My closing (desk).** At the end of the day Kemi opens **End of day**. The system shows what she should have, worked out from her own payments, reversals and refunds that day: cash, POS and transfers separately. She enters the cash she counted (and the float she started with, if any), the POS total from the terminal's end-of-day slip, and ticks that the transfer list is right. Any difference shows straight away, for example **Cash: −₦2,000**, and needs a note before she can submit.
2. **Submitted means closed.** Once Kemi submits, her closing is read-only and she cannot record another payment, refund or reversal for that day. The screen says why (`CLOSING_SUBMITTED`). Payments for the next business day work as normal.
3. **Closings review (supervisor and owner).** **Admin › Closings** lists every closing by day and status (Draft, Submitted, Approved), with the discrepancies in red. Ngozi opens one, sees expected against declared per method and each transfer with its status, and either **Approves** it or **Returns** it to Kemi with a reason. A day's POS total across everyone is shown next to the closings, to compare with a shared terminal's slip. Only you can **Reopen** an approved closing, with a reason.
4. **Nobody forgets.** A closing exists automatically for everyone who took or gave back money that day. Closings not submitted by the next morning show on the dashboard and in Ngozi's notifications.
5. **Owner dashboard (Adunni).** One screen with a period picker (today, this week, this month, this year, a custom range):
   - **Billed**, **Collected** and **Outstanding**, each labelled so they are never confused (billed is dated at the bill, collected at the payment);
   - payments by method; outstanding balances by invoice and by age;
   - open visits by age, services done, services waiting to be done;
   - discounts and tax for the period;
   - closings by status with their discrepancies;
   - transfers unverified for longer than your alert period (2 days now), and rejected transfers;
   - a **Needs attention** panel and a feed of recent sensitive activity.
6. **Needs attention.** One list of everything you should look at: bills finalised with an exception, changed prices, discounts above a cashier's limit, removed services, reversals, refunds, late work on removed services, closing shortfalls and rejected transfers. **Mark as reviewed** (with an optional note) moves an item off the list; it stays in the reports.
7. **Reports.** Revenue (billed and collected, by day), payments by method, outstanding balances, transfer exceptions, discounts and tax. Every report downloads as CSV, and every dashboard figure equals its report (tested).
8. **Imports (owner).** **Admin › Imports**: download the customer or price-list template, upload a CSV or Excel file, and see a check before anything is saved: rows that are fine, rows with errors (row number, field and what is wrong), and likely duplicates (same phone for customers, same name in a category for the price list), which you choose to skip or create. **Import** saves all of it or none of it. Every import stays in the import history.
9. **Audit search.** **Admin › Audit** searches every recorded action by date, person, action, record and visit reference, for example "all refunds by Ngozi in November".
10. **Production safety.** Nightly encrypted backups of the database and logo to off-site storage, a failed-backup alert, uptime and scheduler monitoring, HSTS on the API, a written security review against SRS §10, and a restore drill: a backup restored to a clean server, with the time taken recorded.
11. **Go-live.** A step-by-step go-live checklist (T−10 days to cutover) and a rollback plan. On your production server you import your real price list, staff and customers, the staff are trained, and the desk starts new visits in the system on the day you choose. A hypercare log records the first two weeks.
12. **Demo data.** The 90-day history gets its closings: most approved, one with a ₦2,000 cash shortage, one returned and resubmitted, today's still in Draft. The dashboard and Needs attention list are filled with real-looking items.

## 3. Work breakdown

### 3.1 Database

All migrations are additive. Money is kobo, business records use `ON DELETE RESTRICT`, and every table carries `business_id`.

| # | Table and key points | Where |
|---|---|---|
| D1 | `cashier_closings`: user_id, business_day, status (draft, submitted, approved), opening_float_kobo, declared cash and POS, transfers_confirmed, note, submitted_by/at, approved_by/at, version for safe concurrent edits. UNIQUE(business_id, user_id, business_day). | Migration |
| D2 | `cashier_closing_lines`: closing_id, submission_no, method, expected_kobo, declared_kobo, discrepancy_kobo. Written when the closing is submitted and never changed; a resubmission after a return adds a new set, so every version stays. | Migration |
| D3 | `closing_events`: returned, reopened, with who, when and the reason (the history of one closing; the audit log has it too). | Migration |
| D4 | `import_batches`: type (customers, catalogue), original file name, stored file, status (checked, imported, failed, discarded), totals (rows, valid, invalid, duplicates, created, skipped), created_by. | Migration |
| D5 | `import_row_results`: batch_id, row_no, outcome, errors (json), cleaned values (json), duplicate_of. Rows of a discarded or imported batch are pruned after 90 days; the batch summary stays. | Migration |
| D6 | `exception_reviews` (from P4) gains the new kinds: reversal, refund, item cancellation, over-limit discount, closing discrepancy, rejected transfer. | Migration |
| D7 | Indexes for the dashboard: invoices by (business_id, finalised_at), payments by (business_id, business_day, method), checked with `EXPLAIN` on load data. | Migration |

### 3.2 Cashier closing (Closing module)

| # | Item | Done when |
|---|---|---|
| C1 | `ExpectedCollections` (SRS §7.6.6), for one person on one business day: cash = payments − reversals of cash payments − cash refunds; POS the same; transfers = payments − reversals, **excluding** reversals made by rejecting a transfer (listed in the transfer exceptions report instead), with each transfer's status. | Unit tests with the §14.8 numbers |
| C2 | A Draft closing is created in the same transaction as the person's first payment, refund or reversal of the day. | Feature test |
| C3 | Save the declaration (draft), submit, return to draft with a reason, approve, reopen (owner, `closing.reopen`, with a reason). Submitting writes the frozen lines; a discrepancy needs a note. | Feature tests, one per transition and refusal |
| C4 | The P5 closing guard becomes real: while a person's closing for that business day is Submitted or Approved, their payments, refunds and reversals for that day are refused with `409 CLOSING_SUBMITTED`. It goes through a Shared interface, so Payments still does not depend on Closing. | Feature and concurrency test (submit and a payment at the same moment: exactly one wins, and the figures agree) |
| C5 | Segregation of duties: nobody approves or returns their own closing; the owner is exempt and the exemption is flagged in the audit log. | Feature test |
| C6 | The day's POS total across everyone (FR-CASH-011). | Feature test |
| C7 | A morning reminder (scheduler): closings from earlier days still in Draft notify the person and the supervisors. | Feature test |

### 3.3 Dashboard, reports and Needs attention (Reporting module)

| # | Item | Done when |
|---|---|---|
| R1 | Report queries, each used by both its report and the dashboard: revenue (billed at the bill's date, collected at the payment's date, BR-050), payments by method, outstanding by invoice and by age, visit activity, discounts and tax, closings, transfer exceptions. | Feature tests; a test asserts dashboard figure = report figure for each (FR-DASH-010) |
| R2 | Periods in the business timezone: today, this week (Monday start), this month, this year, custom range up to 1 year. | Unit tests at the edges (23:59 and 00:00 Lagos) |
| R3 | **Needs attention**: one list built from the P4 exceptions plus the new kinds (D6), with Mark as reviewed and a note. | Feature tests |
| R4 | Recent sensitive activity from the audit log (FR-DASH-015). | Feature test |
| R5 | CSV download of every report, with a formula-injection guard (cells starting with `=`, `+`, `-`, `@` are quoted). | Feature test |
| R6 | Permissions: the dashboard needs `dashboard.view`, financial reports `report.financial`; a cashier sees neither (FR-DASH-008). | Permission matrix |
| R7 | Speed: the dashboard answers in under 2 seconds on load data (NFR-PERF-001/003); query plans are checked. | Timed test on the load seeder |

### 3.4 Imports (Imports module)

| # | Item | Done when |
|---|---|---|
| I1 | Downloadable templates (CSV and XLSX) for customers and the price list, with an example row. | Feature test |
| I2 | Upload (CSV or XLSX, up to 5 MB and 5,000 rows), read with openspout, check every row with the same rules as the screens: phones normalised to +234, prices in naira to kobo, categories and variant parents found by name. | Fixture tests: valid, invalid, duplicate, mixed |
| I3 | Duplicates flagged (normalised phone; name within a category, and against the file itself); the owner chooses skip or create per batch. | Feature tests |
| I4 | Import in one transaction: all rows or none (FR-IMP-008); totals recorded; audited. | Feature test that fails a row mid-way and finds nothing saved |
| I5 | A MyCantant mapping note: once I have your export, a short guide (or a converter) to turn it into the template. | Depends on your sample (Q4) |

### 3.5 Audit search (Audit module)

| # | Item | Done when |
|---|---|---|
| A1 | Search by date range, person, action, record type and id, and visit reference, newest first, paged (FR-AUD-007, 008). Read-only. | Feature tests, including another business's events never showing |
| A2 | Labels and details reuse the P5 visit history wording. | Feature test |

### 3.6 Production hardening

| # | Item | Done when |
|---|---|---|
| H1 | Backups with `spatie/laravel-backup`: database and uploaded files nightly at 02:00 Lagos to an S3-compatible bucket (Backblaze B2 or Cloudflare R2), encrypted with a password you keep, kept 7 daily, 4 weekly, 6 monthly; a failed or missing backup emails you. Works from cron on cPanel. | Tested against a local S3-compatible server in CI |
| H2 | Monitoring: the existing scheduler heartbeat plus an uptime check on `/up` (free UptimeRobot or Better Stack), set up from the runbook. | Runbook step, preflight check |
| H3 | HSTS on API responses and in the VPS Nginx config (6 months, no preload), closing the gap noted since P1. | Header test; deploy verification |
| H4 | Log retention (14 days daily logs), production `.env` template, a least-privilege database user (no DROP or GRANT), AutoSSL, SPF and DKIM: all in the runbooks and checked by `app:preflight` where a check is possible. | Preflight tests |
| H5 | **Security review**: the OWASP ASVS level 1 checklist against SRS §10, each item with evidence (test, config or reason), plus `composer audit`, `pnpm audit` and a header scan. Anything open is fixed or agreed with you before go-live. | `docs/security-review-r1.md`, signed off by you |
| H6 | **Restore drill no. 1**: restore last night's backup to a clean server with the runbook, compare record counts and a few totals, and record how long it took (target under 4 hours). I run it in the deployment-verification containers; you run it once on your host. | `docs/runbooks/restore.md` and the drill record |

### 3.7 Web app

| # | Screen | Who |
|---|---|---|
| W1 | **Desk › End of day**: expected against declared per method, cash count with float, POS slip total, transfer list to confirm, note, submit. Shows Returned with the reason. | Everyone with `closing.submit` |
| W2 | **Admin › Closings**: list by day and status, detail with lines and history, approve, return, reopen, day POS total. | Supervisor, owner |
| W3 | **Admin › Dashboard** (the owner's home page): figures, period picker, panels from §2 item 5, Needs attention. | `dashboard.view` |
| W4 | **Admin › Reports**: the reports with filters and CSV download. | `report.financial` |
| W5 | **Admin › Imports**: templates, upload, check results with row errors and duplicates, import, history. | Owner (`import.run`) |
| W6 | **Admin › Audit**: search form and results, linking to the visit. | `audit.view` |
| W7 | Payment, refund and reversal dialogs explain `CLOSING_SUBMITTED` in plain words. | Cashier, supervisor |

### 3.8 Demo data, go-live and documentation

| # | Item |
|---|---|
| G1 | Demo closings on the 90-day history as in §2 item 12, and Needs attention items with some already reviewed. |
| G2 | `docs/go-live-checklist.md`: roadmap §5.3 turned into tick boxes with commands, owners and dates, plus rollback criteria. |
| G3 | Role guides (one page each): employee, cashier, supervisor, owner; the desk guide gains End of day. |
| G4 | Runbooks: backups and restore, monitoring, production `.env`, database user; the cPanel and VPS runbooks link them. |
| G5 | `docs/hypercare-log.md` template: date, issue, severity, fix, released. |
| G6 | Findings from the staging pilot that need code are fixed here; anything larger is listed for your decision. |
| G7 | Release `v1.0.0` tagged by you after the security review and restore drill; CI builds the packages as before. |

## 4. API changes

| Method and path | Purpose | Permission |
|---|---|---|
| GET `closings/mine?day=` | My closing with expected figures | `closing.submit` |
| PATCH `closings/{id}` | Save the declaration (draft) | `closing.submit`, own |
| POST `closings/{id}/submit` | Submit (idempotency key) | `closing.submit`, own |
| GET `closings` | List with filters | `closing.approve` |
| GET `closings/{id}` | Detail, lines, history | `closing.approve` or own |
| POST `closings/{id}/approve`, `/return` | Approve or return with a reason | `closing.approve` |
| POST `closings/{id}/reopen` | Reopen with a reason | `closing.reopen` (owner) |
| GET `closings/pos-total?day=` | Day POS total, all people | `closing.approve` |
| GET `dashboard?from=&to=` | Dashboard figures | `dashboard.view` |
| GET `dashboard/attention`, POST `exceptions/review` | Needs attention, mark reviewed | `dashboard.view` / `exception.reviewed` |
| GET `reports/{revenue,payments,outstanding,transfers,discounts-tax}` | Reports, `?format=csv` | `report.financial` |
| GET `imports/templates/{type}` | Template download | `import.run` |
| POST `imports` | Upload and check | `import.run` |
| GET `imports`, `imports/{id}`, `imports/{id}/rows` | History and results | `import.run` |
| POST `imports/{id}/commit`, `/discard` | Import or discard | `import.run` |
| GET `audit` | Audit search | `audit.view` |

New error codes: `CLOSING_SUBMITTED` (409), `CLOSING_NOT_EDITABLE` (409), `DISCREPANCY_NOTE_REQUIRED` (422), `IMPORT_NOT_CHECKED` (409), `IMPORT_FILE_INVALID` (422). Existing codes are reused where they fit (`INVALID_TRANSITION`, `SEGREGATION_OF_DUTIES`, and `CONFLICT` for a closing changed by someone else). The OpenAPI description is re-exported and checked by CI as before.

## 5. Tests and acceptance criteria

### Tests that must pass in CI

- §14.8 end to end: cash ₦50,000, POS ₦30,000, transfers ₦20,000; declared cash ₦48,000 gives −₦2,000 and needs a note; submit makes it read-only; a supervisor approves; only the owner reopens.
- RR-15: a submitted closing blocks that person's payments, refunds and reversals for that day, and only that day; a concurrency test races a submit against a payment.
- RR-16: a rejected transfer's reversal is not in the expected transfer figure and is in the transfer exceptions report.
- Two cashiers on one day: each closing shows only their own events; the POS day total is the sum.
- Dashboard billed total equals the sum of invoices for the period; every dashboard figure equals its report (FR-DASH-010); a randomised check over the demo history.
- Period edges in the Lagos timezone.
- Import fixtures: valid, invalid (each rule), duplicate (in the file and in the database), mixed; all-or-nothing on failure; XLSX and CSV give the same result.
- Audit search filters, paging and business isolation; denied attempts for every new endpoint in the permission matrix.
- CSV export formula-injection guard.
- Backup to an S3-compatible test server and a restore of it (CI); preflight checks for backup and HSTS settings.
- Performance: dashboard and reports under 2 seconds on the load seeder.
- Browser tests: a cashier's end of day with a shortage and a note, submitted, then a payment refused; a supervisor returns and the cashier resubmits; the owner's dashboard and Needs attention with Mark as reviewed; a customer import with one bad row fixed and re-uploaded.
- All earlier tests stay green.

### Acceptance criteria (from the roadmap)

- A day's closing for two cashiers shows the correct expected amounts by method and flags a −₦2,000 cash discrepancy.
- A submitted closing blocks further payments by that cashier.
- The dashboard billed total equals the sum of invoices.
- The restore drill succeeds within 4 hours.
- Security review signed off; production live; hypercare log open.

## 6. Security review

| Topic | How it is handled |
|---|---|
| Money after closing | The closing guard runs inside the same order lock and transaction as every money action, so a payment cannot slip in after submission. |
| Segregation of duties | Own closings cannot be approved or returned (owner exempt, flagged). |
| Imports | Files are stored outside the web root, size and row limits, type checked by content, never executed; formulas in cells are treated as text; imports are owner-only and audited. |
| Exports | CSV formula-injection guard; financial reports need `report.financial`. |
| Data on staging | Production data never goes to staging; the restore drill uses a separate clean server and is wiped after. |
| Backups | Encrypted archives, bucket keys limited to one bucket, write-only where the provider allows. |
| Transport | HSTS on the API and Nginx; HTTPS enforced by preflight in production. |
| Review | ASVS level 1 checklist with evidence, signed off by you before go-live. |

## 7. Risks and mitigation

| Risk | Mitigation |
|---|---|
| No MyCantant export yet | The importer works from our templates; customers can also be created as they visit. The export is only needed for the mapping guide (Q4). |
| Off-site storage not set up | Backups also go to a local folder outside the web root; go-live waits for the bucket (it is on the checklist). |
| Cashiers forget to close | Automatic drafts, morning reminders, and the dashboard shows closings not submitted. |
| Shared POS terminal | The day POS total across everyone (FR-CASH-011). |
| Dashboard speed on cPanel | Indexes checked with `EXPLAIN` on load data; periods capped at 1 year. |
| Go-live disruption | Staging pilot first, checklist, rollback criteria (desk falls back to MyCantant for invoicing if billing is blocked for over an hour), developer on call at opening. |

## 8. Not in this phase

- Staff performance and bonus summaries on the dashboard (FR-DASH-006 and 007): P7, with the performance reports and bonuses.
- Audit hash chain, shared-device PIN mode, 80 mm receipts, Web Push: P8.
- Importing past visits, invoices or payments from MyCantant: not planned (MyCantant stays read-only for history).
- Moving production to a VPS: only if cPanel limits show up (Stage 3 §11.2).

## 9. Questions before I start

1. **Opening float.** I recommend an optional float entered by the cashier each day (₦0 if left empty), deducted from the cash count. The alternative is a fixed float set once in settings.
2. **Who approves closings.** I recommend the supervisor or the owner, never the person who submitted it (the owner may approve their own, flagged). The alternative is owner only.
3. **Unsubmitted closings.** I recommend reminding (morning notification and dashboard) without blocking the next day's payments. The alternative is blocking a cashier's payments until yesterday's closing is submitted, which is stricter but can stop the desk at opening.
4. **MyCantant export.** Can you send a sample export (customers and services, a few rows, real or with names changed)? If not, I recommend go-live with the price list imported from our template and customers created as they visit, and importing customers later.
5. **Backups and go-live date.** I recommend Backblaze B2 or Cloudflare R2 (both have a free tier enough for this salon) and a go-live on a Monday or Tuesday morning, the quietest days. Please tell me which storage you prefer and a target week; the bucket keys stay with you.

Open from earlier phases, unchanged unless you say otherwise: the 20-failures-per-address sign-in rule stays; trusted proxies stay unset until you tell me the API sits behind Cloudflare or another proxy. HSTS is now part of this phase (H3).

## 10. Definition of Done

- Acceptance criteria in §5 met, with screenshots and test results in the P6 report.
- All CI jobs green, including deployment verification.
- Security review and restore drill no. 1 recorded and signed off by you.
- Go-live checklist, runbooks and role guides delivered.
- Production live on the date you choose, and the hypercare log open.
- You approve P6 before the P7 plan is written.
