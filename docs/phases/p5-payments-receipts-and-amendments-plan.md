# Phase P5: Payments, Receipts, Refunds and Amendments, Detailed Plan

**Version:** 1.0
**Date:** 2026-11-30
**Status:** Approved by the product owner on 2026-11-30.

**Approval notes:** all five questions use the recommended defaults. Q1: A4 receipts only for now (no thermal printer confirmed), 80 mm later. Q2: a discount inside a bill correction stays within the corrector's own cap, no approval round. Q3: refunds go back by cash, bank transfer or POS reversal. Q4: during the pilot the desk enters guests with a first name only, no phone numbers. Q5: only the Owner verifies transfers by default.

**Roadmap reference:** Stage 4 v1.2, P5 (milestone **M5**: the complete workflow). **Requirements:** SRS v1.2 §4.13 (FR-PAY-001 to 015), §4.14 (FR-RCT-001 to 010), §4.15 (FR-REF-001 to 009), FR-INV-007, 011, 013, 015, 016, FR-ADD-011, FR-AUD-010, §6.1 (cancel and void), §6.5 (amend, void), §6.6, §7.6.5, §7.7.4, BR-017 to 020, BR-035, BR-036, SEC-022, INT-001 to 003. **Scenarios:** §14.6, §14.7 (except step 4, closings are P6), §14.11 (except step 6), §14.16, §14.17 (except step 2, the dashboard is P6), §14.20, §14.25 (except step 7).

**Estimate:** about **14 to 16 working days** (3 weeks, as in the roadmap).

---

## 1. Objective

Record every naira that comes in or goes out, give the customer a receipt, and allow controlled corrections after the bill. At the end of P5 the whole chain works: customer, visit, staff record their work, staff credit, problems list, invoice, payment, receipt, and an audit trail of every step. This is milestone M5, after which the system runs next to MyCantant in a two-week pilot on staging.

## 2. What you will be able to see at the end

1. **Payments on the visit page (desk).** A **Payments** panel under the bill shows **Total**, **Paid** and **Balance** as three separate figures, with the payment status (Unpaid, Partially paid, Paid). **Record payment** takes the method (cash, POS, bank transfer), the amount (filled in with the balance) and a reference (the POS slip number, or the sender's name for a transfer). For cash, **Cash given** shows the change to hand back; only the amount due is recorded.
2. **Part payment before the bill.** Kemi takes ₦10,000 from a customer before the braids are finished. The receipt says **Part payment, visit not yet invoiced** and shows the draft total and the balance at that moment. When the bill is finalised, the ₦10,000 counts towards it without anyone doing anything.
3. **No overpaying.** A payment above the balance is refused, both before and after the bill. A ₦1 payment on a paid bill is refused.
4. **Receipts.** Every payment gets a receipt with its own number, for example `RCT-2026-00031`: A4 PDF and print, with your logo, the visit reference, the invoice number when there is one, the amount, the method, the balance after the payment and your receipt footer. A reversed payment's receipt shows **Reversed** across it.
5. **Sharing.** **Share on WhatsApp** on a phone opens the share sheet with the PDF attached. On a computer it opens WhatsApp addressed to the customer's phone, with a link to the document that expires after 7 days (your setting). **Send by email** sends the PDF through your SMTP account, and the screen shows whether it was sent or failed. The same works for invoices.
6. **Bank transfers.** A transfer counts towards the balance at once but shows **Unverified**. Adunni (owner) gets **Admin › Transfers** listing the unverified ones, oldest first, with how many days each has waited. **Confirm** marks it Verified. **Not received** rejects it, reverses it automatically and restores the balance.
7. **Reversals and refunds.** Ngozi (supervisor) can reverse a payment entered by mistake (once, with a reason, not her own) or give a full or part refund (with the method used and a reason). Kemi has neither button, and the API refuses her too. The original payment always stays visible.
8. **Correcting a final bill (amendment).** On a billed visit, Ngozi opens **Correct bill**: remove a service, add a service or product, reinstate a removed one, change a price, change a discount, approve a waiting extra service. She sees the new bill next to the old one before saving, and gives a reason. Saving makes revision 2 of the same invoice (`INV-2026-00014-R2`). Revision 1 stays exactly as it was. Staff credit is rewritten for the new bill.
9. **A correction below what was paid.** If the corrected bill would be less than what the customer has paid, the screen asks for a refund of the difference and saves both together, or neither.
10. **Void.** Adunni can void a bill with nothing paid on it, with a reason. The visit reopens for changes and gets a **new** invoice number when it is billed again; the voided number is kept and shown as Voided.
11. **Money on open visits.** Removing a service, adding a discount or changing a price on an open visit that would bring the total below what was paid is refused for a cashier. A supervisor can do it with a refund of the difference in the same step. A visit with money paid cannot be cancelled until it is refunded or reversed.
12. **Visit history.** A **History** tab on the visit page (supervisors and the owner) shows every step in order: created, items, work recorded, disputes, discounts, bill, payments, receipts sent, refunds, corrections, with who did it and when.
13. **Demo data.** The 90 days of billed visits get their payments: mostly cash and POS, some transfers (a few still unverified, one rejected), part payments before the bill, one reversal, two refunds, one correction with a refund and one void.
14. **Pilot ready.** Staging set up with your real price list and staff, and a pilot checklist for the two weeks next to MyCantant.

## 3. Work breakdown

### 3.1 Database

All migrations are additive. Money is kobo with `CHECK (> 0)` on amounts, business records use `ON DELETE RESTRICT`, and every table carries `business_id`. Payment rows are never changed (DR-006): reversals, verifications and refunds are separate rows.

| # | Task | Output |
|---|---|---|
| D1 | `payments`: service_order_id, method (cash, pos, transfer), amount_kobo, external_reference, recorded_by, recorded_at, business_day. INDEX(business_id, business_day, recorded_by) for the P6 closing. | Migration |
| D2 | `receipts`: payment_id **UNIQUE**, number UNIQUE(business_id, number), and a snapshot taken when the payment is recorded: visit reference, invoice number and revision (null before the bill), total, net paid and balance after the payment, part-payment flag, customer name. FR-RCT-007 holds because a receipt is only created with its payment. | Migration |
| D3 | `payment_reversals`: payment_id **UNIQUE** (once only, §7.6.5), kind (manual, transfer_rejected), reason, created_by, business_day. | Migration |
| D4 | `transfer_verifications`: payment_id, status (verified, rejected), reason, decided_by. Latest row wins (§6.6). | Migration |
| D5 | `refunds`: service_order_id, invoice_id (null on an open visit), invoice_revision_id (when part of an amendment), amount_kobo, method, reason, created_by, business_day. | Migration |
| D6 | `invoices`: add voided_at, voided_by, void_reason; status gains **voided**. **Replace UNIQUE(service_order_id)** with a unique index on a generated column that is the order ID only while the invoice is not voided, so a voided visit can be billed again with a new number while two live invoices remain impossible (the same technique as P3's one-active-record rule). | Migration |
| D7 | `invoice_revisions`: add change_set (JSON: what the amendment did) and refund_id. Revision 1 keeps both empty. | Migration |
| D8 | `shared_document_links`: token_hash (SHA-256 of a 128-bit token, the token itself is never stored), document_type (invoice, receipt), document_id, expires_at, revoked_at, created_by, opened_count, last_opened_at. | Migration |
| D9 | `document_deliveries`: document_type, document_id, channel (email), recipient, status (queued, sent, failed), error, sent_at, created_by (FR-RCT-009). | Migration |

### 3.2 Payments (Payments module)

| # | Task | Output |
|---|---|---|
| P1 | `BalanceQuery`: net paid = payments − reversed payments − refunds; current total = draft total (open visit) or current revision total (billed); balance; status Unpaid, Partially paid or Paid, calculated, not stored (§7.6.5). One query shared by every screen, PDF and check. | Query, tests |
| P2 | `RecordPayment` (`payment.record`, `Idempotency-Key` required). Lock the visit. Visit open or billed, not cancelled, invoice not voided. 0 < amount ≤ balance, else `422 AMOUNT_EXCEEDS_BALANCE` with the balance. Receipt number from the `numbering.receipt` sequence and the receipt snapshot in the same transaction. Transfers start Unverified. | Action, tests |
| P3 | `ReversePayment` (`payment.reverse`, idempotent, reason). Lock the visit. Not already reversed (`409 INVALID_TRANSITION`). Segregation of duties against the person who recorded it (Owner exempt and flagged). Not allowed on a voided invoice's payments (there are none, a void needs ₦0 paid). | Action, tests |
| P4 | `IssueRefund` (`refund.issue`, idempotent, reason, method). Lock the visit. 0 < amount ≤ net paid. Segregation of duties against the person who recorded the payments being refunded when the refund covers a single payment. A refund never changes staff credit (FR-REF-009). | Action, tests |
| P5 | `VerifyTransfer` and `RejectTransfer` (`transfer.verify`, idempotent). Reject needs a reason and creates a system reversal tagged `transfer_rejected` in the same transaction. A verified transfer can still be rejected with a reason before any refund on it; a rejected one is final. | Actions, tests |
| P6 | The closing guard (`409 CLOSING_SUBMITTED`) is wired into P2 to P5 but always passes until cashier closings arrive in P6, as P4 did with "amount paid". | Hook, tests |

### 3.3 The total never falls below what was paid (Billing and Orders)

| # | Task | Output |
|---|---|---|
| G1 | Open visits (FR-PAY-015): removing an item, applying or approving a discount, changing a price, and confirming a cancellation under R4 recalculate the draft. If it would fall below net paid, the action is refused with `409 REFUND_REQUIRED` and the amount. The same request may include a refund; with `refund.issue` both are saved together. | Change, tests |
| G2 | Cancelling a visit with net paid above ₦0 is refused (`409 ORDER_HAS_PAYMENTS`), as promised in the P3 report. | Change, tests |
| G3 | Finalisation: the P4 check "paid not above the total" now uses the real net paid (FR-INV-016), and the bill panel shows part payments already received. | Change, tests |
| G4 | Pending discount and extra-service approvals are decided against the current net paid: an approval that would bring the total below it is refused with `REFUND_REQUIRED`. | Change, tests |

### 3.4 Amendments and voids (Billing module)

| # | Task | Output |
|---|---|---|
| A1 | `AmendmentChangeSet`: items to remove, items to add (catalogue snapshot as in P3), items to reinstate (including R4), price overrides with reasons, discount changes, extra services to approve, a reason, and an optional refund. Validated as a whole before anything is saved. | Value object, tests |
| A2 | `PreviewAmendment` (`invoice.amend`): runs the same calculation as finalisation on the visit with the change set applied, inside a transaction that is rolled back. Returns old and new revision side by side, net paid, the new balance and the refund needed, if any. | Action, tests |
| A3 | `AmendInvoice` (`invoice.amend`, idempotent). Lock the visit, then the invoice. Displayed total equals server total (`409 TOTAL_CHANGED`). New total ≥ net paid, or a refund of at least the difference is in the change set (FR-INV-013) and the user has `refund.issue`. Creates revision n+1 with its lines; the old revision stays untouched. | Action, tests |
| A4 | Rules inside an amendment: a discount must be within the amender's own cap (Q2); approving an extra service also needs `additional.decide` (FR-ADD-011) and segregation of duties against the requester; R4 reinstate needs `execution.correct`. | Rules, tests |
| A5 | Staff credit: the P4 ledger writer supersedes the credit rows of the old revision and writes them for the new one in the same transaction. Invariant I-5 is checked on every revision. Bonus adjustments (FR-BON-020) have nothing to adjust until bonuses exist in P7. | Listener, tests |
| A6 | `VoidInvoice` (`invoice.void`, reason, segregation of duties against whoever finalised it, Owner exempt and flagged). Net paid must be ₦0 (`409 ORDER_HAS_PAYMENTS`). The invoice becomes Voided with its number kept, credit rows are superseded, and the visit returns to Open with its late window cleared. Re-finalising gives a new number. | Action, tests |
| A7 | P4's "billed visit refuses item, price and discount changes" now points the desk to **Correct bill**; the API answer stays `409 ORDER_NOT_OPEN` for the old endpoints. `409 AMENDMENT_REQUIRED` on approving a late extra service points to the amendment. | Change, tests |

### 3.5 Receipts, sharing and email (Documents module)

| # | Task | Output |
|---|---|---|
| C1 | Receipt PDF: A4, the same look and font as the invoice (₦ sign embedded), built from the stored snapshot so it never changes later; **Reversed** stamp when viewed after a reversal (FR-RCT-010). Plus an **80 mm thermal** layout if you choose it (Q1). | Template, tests |
| C2 | Invoice PDF: **Paid so far** and **Balance** become real, worked out when the PDF is made; voided invoices carry a **Voided** stamp; revisions show the revision suffix. | Change, tests |
| C3 | `CreateShareLink` (`document.share`): a random 128-bit token, expiry from `windows.share_link_days`, one document only (SEC-022). **Revoke** on the document's page. | Action, tests |
| C4 | Public `GET /share/{token}` on the API: returns that one PDF, no sign-in, no other data. Expired or revoked links get a plain page that says so (410). Rate limited per address. Each open is counted. | Route, tests |
| C5 | `SendDocumentByEmail` (`document.share`): to an address typed in or the customer's stored email. Queued (the scheduler already runs the queue worker on cPanel), the PDF attached, a short message with nothing beyond the document. The delivery row records queued, sent or failed with the error, and the screen shows it. | Action, mail, tests |
| C6 | WhatsApp: on phones the browser share sheet with the PDF file; elsewhere a `wa.me` link to the customer's phone (when known) with a fresh share link. No WhatsApp Business API (INT-003). | Frontend, tests |

### 3.6 Visit history (Audit module)

| # | Task | Output |
|---|---|---|
| H1 | `OrderTimelineQuery` (`order.view_all`): the audit events of the visit and everything on it (items, work records, approvals, discounts, invoice and revisions, payments, receipts, deliveries, refunds, reversals, verifications), oldest first, with person, time and a plain description. Amounts shown only to users who may see them. | Query, tests |

### 3.7 Web app

| # | Task | Output |
|---|---|---|
| W1 | Visit page: **Payments** panel (Total, Paid, Balance, status; payment list with method, reference, receipt number, verification state, reversed marker), **Record payment** dialog with the cash-given helper, receipt view with **Print**, **Download PDF**, **WhatsApp**, **Email**. | Components |
| W2 | **Reverse** and **Refund** dialogs, shown only with the permission; `REFUND_REQUIRED` dialog for actions on open visits. | Components |
| W3 | **Correct bill** wizard: choose changes, preview old and new side by side, refund step when needed, reason, save. **Void bill** for the owner. | Components |
| W4 | Invoice page: revision list (R1, R2...) with each revision's PDF, voided state, share and email. | Change |
| W5 | Admin › Transfers: unverified transfers, oldest first, days waiting, **Confirm** and **Not received**. | Page |
| W6 | Visit **History** tab. | Component |
| W7 | Visits board: a payment-status badge on billed visits; **Billed today** shows the balance still owed. | Change |
| W8 | Playwright: the full M5 journey (§14.11 without the closing): guest visit, two stylists on the braids, one on the pedicure, ₦10,000 part payment, finalise, balance by POS, receipt by WhatsApp link and email (captured by the test mail server). Also: a cashier has no refund or reverse button and the API refuses her; a correction below the amount paid asks for a refund; an owner rejects a transfer and the balance comes back; the history shows every step. | Browser tests |

### 3.8 Demo data, pilot and documentation

| # | Task | Output |
|---|---|---|
| M1 | `app:demo` adds payments to the 90-day history through the real actions: about 60% cash, 30% POS, 10% transfer; part payments before the bill on longer services; three unverified transfers from the last few days and one rejected; one reversal; two refunds; one correction with a refund; one void and re-bill. Still under 3 minutes. | Seeder |
| M2 | `app:pilot` (staging only): loads your real price list and staff from two CSV files you send, without demo visits, and prints the sign-in details to share. Refuses to run in production. | Command |
| M3 | `docs/pilot-checklist.md`: daily routine for the two weeks (enter each MyCantant visit here too, staff record their own work, end-of-day comparison sheet), who the shift champions are, and how findings come back to me. | Doc |
| M4 | `docs/desk-billing-guide.md` gains taking payments, receipts and sharing; `docs/demo-data.md` steps for P5; `docs/permissions.md` rules for refunds, reversals, amendments and voids; OpenAPI. | Docs |

## 4. API changes

All under `/api/v1`, cookie session, scoped to the current business. • = `Idempotency-Key` required.

| Endpoint | Permission |
|---|---|
| `GET /orders/{id}/payments` (with the balance) | `payment.record` or `order.view_all` |
| `POST /orders/{id}/payments` • | `payment.record` |
| `POST /payments/{id}/reverse` • | `payment.reverse` |
| `POST /orders/{id}/refunds` • | `refund.issue` |
| `GET /transfers?filter[status]=unverified` | `transfer.verify` |
| `POST /payments/{id}/verify`, `/reject-transfer` • | `transfer.verify` |
| `POST /orders/{id}/amendments/preview` | `invoice.amend` |
| `POST /orders/{id}/amendments` • | `invoice.amend` (+ `refund.issue`, `additional.decide`, `execution.correct` for those parts) |
| `POST /invoices/{id}/void` • | `invoice.void` |
| `GET /receipts/{id}`, `GET /receipts/{id}/pdf` | `document.share` |
| `POST /documents/share-links`, `POST /share-links/{id}/revoke` | `document.share` |
| `POST /documents/email` | `document.share` |
| `GET /share/{token}` (public, rate limited) | None, token only |
| `GET /orders/{id}/timeline` | `order.view_all` |

Existing endpoints that cancel items, apply discounts, change prices, decide R4 or cancel visits accept an optional `refund` (amount, method, reason) and may answer `REFUND_REQUIRED`.

No new permissions: all ten used here are already in the SRS table and the P1 role defaults (cashiers have `payment.record` and `document.share` only). New error codes: `AMOUNT_EXCEEDS_BALANCE`, `REFUND_REQUIRED` (409, with the amount), `REFUND_EXCEEDS_NET_PAID`, `ORDER_HAS_PAYMENTS`, `LINK_EXPIRED` (410); the SRS codes `INVALID_TRANSITION`, `SOD_VIOLATION`, `TOTAL_CHANGED`, `IDEMPOTENCY_MISMATCH` and `CLOSING_SUBMITTED` are used as defined. Employee responses still contain no money; the key-walking test is extended.

## 5. Tests and acceptance criteria

### Tests that must pass in CI

1. Permission matrix and business isolation for every new endpoint and table; a share token from one business never opens another's document.
2. §14.6: ₦30,000 bill, ₦10,000 then ₦20,000, status Paid, ₦1 refused.
3. §14.25 steps 1 to 6: part payment receipt labelled and showing ₦20,000 balance; ₦25,000 refused; extra service raises the balance to ₦25,000; finalisation counts the ₦10,000; cancelling a ₦4,000 item needs a ₦4,000 refund; cancelling a paid visit refused.
4. §14.7 (steps 1 to 3 and 5): cashier refused; supervisor reverses, receipt shows Reversed, balance restored; ₦5,000 partial refund leaves ₦5,000; refund above net paid refused; a payment reversed twice refused.
5. §14.16: same payment sent twice with one key gives one payment and one receipt; same key with a different amount gives `IDEMPOTENCY_MISMATCH`.
6. §14.17 (steps 1, 3, 4): transfer Unverified, owner rejects, automatic reversal tagged `transfer_rejected`, balance restored.
7. §14.20: fully paid ₦30,000, amendment removes the ₦10,000 item, refused without a ₦10,000 refund, saved with it; revision 1 unchanged, revision 2 ₦20,000; credit rewritten and I-5 holds.
8. Void: refused with money paid; with ₦0 paid the visit reopens, credit rows superseded, re-finalising gives a new number and both numbers exist.
9. **Invariants on stored money:** many random visits with random payments, reversals, refunds, amendments and voids through the real actions, then on the saved rows: net paid never above the current total (I-6), at most one reversal per payment, refunds never above net paid, one receipt per payment, at most one live invoice per visit, ledger equal to billed service line nets.
10. Concurrency with real parallel processes: a payment racing an amendment that lowers the total (never ends below net paid); two payments for the full balance at once (one succeeds); two reversals of one payment (one succeeds).
11. Share links: 128-bit token, only the hash stored, expiry and revoke honoured, rate limit, only one document served. Email: queued after commit, sent with the PDF attached, failure recorded; nothing sent on rollback.
12. No route or code path changes or deletes payments, receipts, reversals, refunds, verifications, revisions or deliveries.
13. Timeline lists every event of a visit in order; refused without `order.view_all`.
14. Demo runs twice without duplicates; `app:pilot` refuses in production.
15. Frontend unit tests for the payments panel, cash-given helper, amendment wizard and refund dialog; Playwright journeys in W8; Pint, Larastan, lint, build, export check, em-dash check.

### Acceptance criteria (from the roadmap)

- A full visit runs end to end: ₦10,000 part payment, then finalise, then the balance by POS, then a receipt on WhatsApp and by email.
- A refund is refused for a cashier.
- An amendment below the amount paid forces a refund.
- The timeline shows every step.

## 6. Security review

- All amounts and balances come from the server; the browser's displayed total is only used to refuse a stale screen.
- Cashiers hold no reversal, refund, verification, amendment or void permission; segregation of duties on reversals, refunds of a single payment, voids and approvals inside amendments, with the Owner exemption flagged.
- Every money call needs an `Idempotency-Key` and locks the visit first; unique keys on reversals, receipts and live invoices are the backstop.
- Share links follow SEC-022: 128-bit random tokens stored only as hashes, 7-day expiry, revocable, one document each, rate limited, no listing.
- Emails contain the document and a one-line message only; no other customer data, no staff names.
- Payment history is never edited or deleted; reversals, verifications and refunds are new rows.
- Employees never receive payment, receipt or refund data.

## 7. Risks and mitigation

| Risk | Mitigation |
|---|---|
| Email from shared hosting lands in spam | SPF and DKIM on your domain before the pilot (steps in the runbook); WhatsApp sharing works without email. |
| A payment racing a correction leaves the bill below what was paid | Both lock the visit; the invariant and the parallel-process tests prove the order. |
| Re-billing after a void breaks the one-invoice rule | The unique index on live invoices replaces the old one, with a test that a second live invoice is refused by the database itself. |
| The amendment screen is hard to understand | One change list and a side-by-side preview before saving; screenshots in the report and the desk guide. |
| Pilot fatigue for staff | Two weeks only, one champion per shift, a one-page checklist. |
| The phase is large | Three slices, each tested before the next: payments, receipts, reversals, refunds, transfers and the below-paid rules (week 1); amendments and voids (week 2); sharing, email, history, demo, pilot and browser tests (week 3). |

## 8. Not in this phase

- Cashier closing, the expected-versus-counted check and `CLOSING_SUBMITTED` in practice: P6. Payments already store the business day and the person, so P6 needs nothing new from them.
- The owner dashboard, including "transfers unverified for 2 days" (§14.17 step 2): P6. In P5 the Transfers page shows the days waiting.
- Importing customers from MyCantant: P6. The export is needed by mid-P5 to start mapping it.
- Bonus adjustments when credit changes: P7.
- Online payment gateways and the WhatsApp Business API: not in the MVP (INT-001, INT-003).

## 9. Questions before I start

1. **80 mm thermal receipts.** The SRS has A4 as a must and 80 mm as a should. If your desk has (or will buy) a thermal receipt printer, I build the 80 mm layout too, about one extra day. Recommended: yes if you have the printer; otherwise A4 only, and 80 mm later.
2. **Discounts inside a bill correction.** On a billed visit there is no approval round: the person correcting the bill may give a discount only within their own cap (a supervisor up to 30%). Anything larger is done by you. Recommended: yes, because a correction is already a supervisor action with a reason.
3. **Refund methods.** A refund records how the money went back: cash, bank transfer, or a POS reversal on the terminal. Recommended: these three, the same as payments.
4. **Real data during the pilot.** The pilot runs on staging with your real price list and staff. For customers I recommend the desk enters each visit as a **guest with a first name only**, no phone numbers, so no personal data sits on staging; customer records come with the MyCantant import in P6. The alternative is entering real customers with phones on staging.
5. **Who verifies transfers.** In the role defaults only you (Owner) have `transfer.verify`. Recommended: keep it that way, since you are the one who sees the bank account. You can give it to a supervisor later in **Roles**.

Also decided without a question, tell me if you disagree: the payment amount is filled in with the balance; cash change is never recorded (FR-PAY-008); a verified transfer can still be rejected with a reason until it has been refunded; the receipt shows the customer's name only, like the invoice.

**What I need from you during P5:** your real price list and staff list as two CSV files (I send the templates in week 1) by the end of week 2; SMTP details set on staging and SPF and DKIM on the domain before the pilot; a sample MyCantant export by mid-P5.

Open from earlier phases, unchanged unless you say otherwise: the 20-failures-per-address sign-in rule stays; trusted proxies stay unset until you tell me the API sits behind Cloudflare or another proxy; HSTS is planned for P6.

## 10. Definition of Done

- The acceptance criteria are met and shown with screenshots in the P5 report.
- All tests in §5 pass locally, and GitHub Actions passes after your push.
- You have approved the receipt template (sample PDF sent in week 1).
- The demo data, desk guide, permissions reference, API description and pilot checklist are updated.
- Staging is ready for the pilot and the pilot log is created.
- A commit plan with ready commit messages is in the report.
- You approve P5 before the P6 plan is written.
