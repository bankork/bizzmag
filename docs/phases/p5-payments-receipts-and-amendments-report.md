# Phase P5: Payments, Receipts, Refunds and Amendments, Report

**Date:** 2026-11-30
**Plan:** [p5-payments-receipts-and-amendments-plan.md](p5-payments-receipts-and-amendments-plan.md) v1.0 (approved with the recommended defaults: A4 receipts only; a discount inside a bill correction stays within the corrector's own cap; refunds by cash, transfer or POS; pilot guests with a first name only; only the Owner confirms transfers)
**Branch:** `development`
**Status:** Approved by the product owner on 2026-12-01, with the receipt template (commits 4350c65, 55633c8, f6c0a46). The browser-test fix that followed (closing each person's browser session after every test) is a separate test commit.

---

## 1. What you can do now

Milestone **M5**: the whole chain works. Customer, visit, staff record their work, staff credit, problems list, invoice, payment, receipt, and a history of every step.

| # | Try this | Screenshot |
|---|---|---|
| 1 | As **Kemi**, **Record payment** on an open visit: cash, POS or bank transfer, the amount starts at the balance, and **Cash given** works out the change. Before the bill it is a part payment. | [record](p5-screenshots/01-record-part-payment-with-change.png) |
| 2 | The receipt is ready at once: **PDF to print**, **WhatsApp** (the PDF on a phone, a 7-day link elsewhere) and **Email**. | [receipt](p5-screenshots/02-receipt-ready-to-share.png) |
| 3 | After the bill, **Payments** shows Total, Paid and Balance, every payment with its receipt, and the status (Unpaid, Part paid, Paid). | [paid visit](p5-screenshots/03-desk-visit-paid.png) |
| 4 | As **Ngozi**, **History** on the visit lists every step with who, when and why. | [history](p5-screenshots/04-visit-history.png) |
| 5 | On a paid open visit, removing an item, lowering a price or giving a discount that takes the bill below what was paid asks for the refund of the difference, in the same step. Kemi is told to ask a supervisor. | [refund needed](p5-screenshots/05-remove-item-needs-refund.png) |
| 6 | As **Adunni**, **Correct bill** on a paid invoice: remove, put back or add items, approve a late extra service, change prices or discounts. **Check the new bill** shows old and new side by side; below what was paid, the refund is saved with it. | [correction](p5-screenshots/06-correct-bill-preview-with-refund.png) |
| 7 | The invoice becomes `INV-2026-00040-R2`. **Original** still shows, and prints, revision 1. | [revision 2](p5-screenshots/07-invoice-revision-2.png) |
| 8 | **Admin > Transfers**: transfers waiting to be checked, oldest first, marked after 2 days. **Confirm**, or **Not received**, which reverses it. | [transfers](p5-screenshots/08-owner-transfers.png) |
| 9 | The visits board shows Paid or Part paid on billed visits, and money already taken on open ones. | [board](p5-screenshots/09-board-billed-today-payment-status.png) |
| 10 | **Void bill** on a bill with nothing paid: the number stays as voided, the visit reopens, and billing it again gives a new number. | [voided](p5-screenshots/10-voided-invoice.png) |
| 11 | A share link that expired or was withdrawn, as the customer sees it on a phone. | [expired link](p5-screenshots/11-share-link-expired-phone.png) |

**Receipt template for your approval:** [p5-sample-receipt.pdf](p5-sample-receipt.pdf) (a part payment) and [p5-sample-receipt-final.pdf](p5-sample-receipt-final.pdf) (the balance, with the invoice number). Same look as the invoice you approved; customer's name only, no staff names.

**On your machine:** run `php artisan migrate`, then `php artisan app:demo`. Because your history was built before payments existed, `app:demo` pays its bills once (no deposits or scenarios). For the full Phase 5 history, run `php artisan app:demo --fresh` (it rebuilds the database). Steps to try are in [demo-data.md](../demo-data.md), and the desk guide has new sections on taking payment, receipts and refunds ([desk-billing-guide.md](../desk-billing-guide.md)).

## 2. Results

All run on this machine against MySQL 8.4.

| Check | Result |
|---|---|
| Backend tests (unit, feature, architecture, concurrency) | **580 passed**, 99,260 assertions (P4: 513) |
| Concurrency, real parallel PHP processes | Two desks taking the whole balance at once: one payment, one receipt, no gap in receipt numbers. Two reversals of one payment: one. A payment racing a correction that lowers the bill: never more paid than billed. Passed 3 runs out of 3. |
| Invariants on saved money | 30 random visits with deposits, payments, reversals, refunds, corrections with and without refunds, and voids, all through the real actions: net paid never negative and never above the bill (I-6), one receipt per payment, at most one reversal per payment, at most one live invoice per visit, staff credit equal to the current revision's service lines, no credit left on voided or replaced revisions |
| Pint, Larastan level 6 | Pass, 0 errors |
| OpenAPI contract up to date | Pass (88 paths, P4: 72) |
| Migrations roll back and re-apply cleanly | Pass |
| Dependency audits | Composer: none. pnpm: 1 moderate, below the CI threshold (high), unchanged by P5 |
| Frontend lint, type check | Pass |
| Frontend unit tests | **96 passed** (P4: 87) |
| Static build, export check, no em-dashes | Pass |
| **Browser tests** (Chromium, real API, separate sessions per person) | **25 passed** (P4: 21) |
| Demo history | 1,499 billed visits, 1,674 payments (1,038 cash, 436 POS, 200 transfers; 174 part payments), one reversal, one rejected transfer, three refunds, one correction and one void, in 108 seconds |
| Container deployment verification | **Runs on GitHub after your push.** P5 adds migrations and one queued job (email), both handled by the existing deploy script and the scheduler's queue worker. |

## 3. Acceptance criteria

| Criterion (roadmap P5) | Proven by |
|---|---|
| A full visit end to end: ₦10,000 part payment, finalise, balance by POS, receipt on WhatsApp and by email | Browser test "M5: part payment, bill, balance by POS, receipt on WhatsApp and by email..." (two braiders share the cornrows, a third person does the gel; the WhatsApp link opens the PDF without signing in; the email is recorded as sent); `PaymentTest::test_a_part_payment_before_the_bill_counts_at_finalisation_with_no_action` |
| A refund is refused for a cashier | Browser test "a cashier has no refund or reverse, and the API refuses her too"; `RefundAndReversalTest::test_a_cashier_can_neither_reverse_nor_refund`; the permission matrix |
| An amendment below the amount paid forces a refund | Browser test "a correction below what was paid asks for the refund..."; `AmendmentTest::test_removing_a_paid_service_needs_a_refund_and_keeps_revision_one` (§14.20) |
| The timeline shows every step | Browser test (history lists opened, payments, work, join, bill, share, email); `TimelineTest` |

SRS scenarios covered: §14.6, §14.7 (steps 1 to 3 and 5; step 4 is the closing, P6), §14.11 (all but the closing), §14.16, §14.17 (steps 1, 3, 4; step 2 is the dashboard, P6; the Transfers page shows the days waiting), §14.20, §14.25 (steps 1 to 6; step 7 is the closing).

## 4. Security review

| Requirement | How it is met | Test |
|---|---|---|
| FR-REF-002 Cashiers cannot reverse or refund | Route permissions, and the action checks `refund.issue` again when a refund rides on another change | Permission matrix, `RefundAndReversalTest`, browser test |
| BR-040 Segregation of duties | Nobody reverses a payment they took, refunds a visit they took money on, voids a bill they finalised, or approves or cancels their own work or request inside a correction. The owner may, flagged in the audit log. | `RefundAndReversalTest`, `AmendmentTest` |
| §7.7.4 Idempotency | Every money call needs an `Idempotency-Key`: payment, reversal, refund, transfer decision, correction, void. Item removal, price change, discount and approval need one when they carry a refund. A retry replays the first answer. | `PaymentTest`, `BelowPaidTest`, concurrency tests, frontend retry test |
| §7.7.2 Concurrency, I-6 | Every money action locks the visit first; the database refuses a second reversal of a payment, a second receipt for a payment and a second live invoice for a visit | `PaymentConcurrencyTest`, `AmendmentTest::test_the_database_refuses_a_second_live_invoice_for_a_visit` |
| DR-006, FR-PAY-011, FR-INV-008 Nothing rewritten | Payments, receipts, reversals, refunds, transfer decisions and revisions are append-only in code; a correction adds a revision; a void changes only the invoice's status | `InvoiceTest`, model guards |
| SEC-022 Share links | 128-bit random token, only its SHA-256 hash stored, 7-day expiry, revocable, one document, 20 opens a minute per address, `noindex` | `DocumentTest` |
| Email | The PDF and a two-line message; no amounts in the body, no staff names, no other customer data; the outcome recorded; nothing sent if the request rolls back | `DocumentTest` |
| BR-041 Employees | No payment, receipt, balance or refund field reaches an employee; the key-walking test now forbids them too | `EmployeeOrderViewTest`, `PaymentTest` |
| SEC-003 Business scope | Payments, receipts, refunds, links, deliveries and history of another salon are not found; a share token opens only its own salon's document | `BusinessIsolationTest` (1 new test) |

## 5. Plan tasks

All plan tasks D1 to M4 are done, except the 80 mm receipt, which you chose not to build now (Q1). Notes:

| Task | Note |
|---|---|
| D6 | The P4 rule "one invoice per visit" is now a unique index on a generated column that is empty for voided invoices, so a voided visit can be billed again while two live invoices stay impossible. |
| P1 to P5 | Each payment's reference (FR-PAY-009) is its receipt number, which is unique and gap-free. |
| P6 | The closing guard is called by every money action and lets everything through until P6. |
| G1 | Billing, Orders and Execution may not depend on Payments, so they ask a small shared interface ("does this change need a refund?"), which Payments answers. |
| A4 | A discount above the corrector's cap is refused with `APPROVER_CAP_EXCEEDED` and "ask the owner". |
| C4 | An unknown, expired or revoked link gets a short page (410), not JSON, because customers open it from WhatsApp. |
| C5 | Emails go through the queue that the scheduler already runs on cPanel. A failure is recorded with the reason and not retried, so the desk can see it and send again. |
| M1 | A database that already had the P4 history gets its bills paid once by `app:demo`; the full history with deposits and scenarios comes with `--fresh`. |
| M2 | `app:pilot` loads the CSVs in one transaction: one bad line, with its line number in the message, and nothing is loaded. |

## 6. Where I changed the plan

1. **Refund rule (segregation of duties).** The plan said "against the person who recorded the payments being refunded when the refund covers a single payment". I made it simpler and stricter: nobody gives a refund on a visit where they took a payment (owner exempt, flagged). This stops the desk taking money and handing it back to themselves.
2. **New error code `REFUND_NOT_NEEDED`.** A refund sent with a change that does not need one is refused, so money is never given back by accident. A refund on its own stays a separate action.
3. **R4 "keep it removed" needs no refund.** The service is already off the bill when R4 arises, so confirming the removal never lowers the total.
4. **The sign-in limit is a setting.** `LOGIN_REQUESTS_PER_MINUTE` (default 30, as before) in `.env`. The browser tests raise it, because they sign many people in from one address. Your deployment is unchanged.
5. **One P3 browser test made steadier.** The approvals test waited for the queue to be empty, but the demo has its own request waiting. It now waits only for the request it made to disappear.
6. **No new packages** were added to the frontend or the backend.

## 7. Things you should know

1. **Your turn: the receipt template.** Please approve [p5-sample-receipt.pdf](p5-sample-receipt.pdf), or tell me what to change.
2. **A bug the browser tests caught.** When a payment cleared the balance, the **Record payment** button disappeared together with its dialog, so the receipt step closed before the desk could share it. The dialog now stays until **Done**.
3. **Before the pilot (your turn):** fill in [prices-template.csv](../pilot/prices-template.csv) and [staff-template.csv](../pilot/staff-template.csv), install staging without demo data, run `php artisan app:pilot --prices=... --staff=...`, set the SMTP details and SPF and DKIM ([cPanel runbook](../runbooks/deploy-cpanel.md), step A5), and follow [pilot-checklist.md](../pilot-checklist.md). A sample MyCantant export by mid-pilot lets me prepare the P6 import.
4. **Cash given back as change is not recorded**, as the SRS says (FR-PAY-008). The desk records only what the visit costs.
5. **Still open from earlier phases, unchanged:** the 20-failures-per-address sign-in rule stays; trusted proxies stay unset until you tell me the API is behind Cloudflare or another proxy; HSTS is planned for P6.

## 8. Commit plan

Nothing is staged. Run these from the repository root, in order, then push.

1. **Backend**

   ```bash
   git add backend
   git commit -m "feat(backend): payments, receipts, refunds, transfer checks, bill corrections and voids

   - Payments before and after the bill, up to the balance, with a
     gap-free receipt and its snapshot; transfers start unverified
   - Reversals and refunds with reasons and segregation of duties;
     rejecting a transfer reverses it automatically
   - A change that takes an open bill below what was paid needs a refund
     in the same step; a paid visit cannot be cancelled
   - Bill corrections as new revisions with preview, refund when below
     paid, staff credit rewritten; voids with a new number on re-billing
   - Receipt PDF, share links with hashed expiring tokens, email through
     the queue with the outcome recorded, visit history
   - Demo: payments on the 90-day history; app:pilot loads the real
     price list and staff from CSV for staging
   - 580 tests: concurrency, money invariants, isolation"
   ```

2. **Frontend**

   ```bash
   git add frontend
   git commit -m "feat(frontend): payments panel, receipts and sharing, refunds, bill corrections and transfers

   - Visit: payments panel with total, paid and balance, record payment
     with cash change, receipts to print, WhatsApp or email, reverse and
     refund for supervisors, history of every step
   - Refund step inside remove, price, discount and approve dialogs when
     the bill would fall below what was paid
   - Invoice: revisions, correct bill with side-by-side preview, void
   - Admin: bank transfers to confirm or mark not received
   - Board: payment status on billed visits
   - Browser tests for the M5 journey, refunds, corrections, transfers"
   ```

3. **Docs**

   ```bash
   git add docs
   git commit -m "docs: P5 plan and report, sample receipts, pilot checklist and templates, guides

   - Phase 5 plan (approved) and report with screenshots
   - Sample receipts for approval
   - Pilot checklist and CSV templates for app:pilot
   - Desk guide: taking payment, receipts, refunds, corrections
   - Demo steps, permissions rules, SPF and DKIM in the cPanel runbook
   - OpenAPI description with the payment and document endpoints"
   ```

4. **Check and push**

   ```bash
   git status            # should say "nothing to commit, working tree clean"
   git log --oneline -4
   git push
   ```

## 9. Approval

Please review, approve or comment on the receipt template, push, and share the GitHub Actions results (CI: Backend, Frontend, Browser tests; Verify deployment: cPanel and VPS). When you approve P5, the pilot can start on staging, and I will write the P6 plan (cashier closing, owner dashboard, imports and go-live) for your approval before building anything.
