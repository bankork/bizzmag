# Phase P4: Reconciliation, Discounts, Tax and Invoicing, Detailed Plan

**Version:** 1.0
**Date:** 2026-11-27
**Status:** Approved by the product owner on 2026-11-27. Implemented; see the [report](p4-reconciliation-and-invoicing-report.md).

**Approval notes:** all five questions use the recommended defaults. Q1: the naira cap counts the discounts that person applied on the bill. Q2: one discount per line and one on the whole bill; a new one replaces the old. Q3: only a supervisor (or late-submission rights) adds or removes people after the bill. Q4: the invoice shows the customer's name only and no staff names; a sample PDF goes to the owner in week 1. Q5: about 90 days of billed demo visits.

**Roadmap reference:** Stage 4 v1.2, P4. **Requirements:** SRS v1.2 §4.9 (R1 to R9 and the R4 decision), §4.10 (draft invoice, finalise, finalise with exception, PDF; FR-INV-001 to 006, 008 to 010, 012, 014, 016), §4.11, §4.12, FR-ADD-008 to 011, FR-ATTR-012 and 013, FR-EXE-013, §6.1 (finalisation), §6.4, §6.5 (revision 1), §6.7, §7.5, §7.6.3, §7.6.4, DR-007, DR-011, BR-011 to 016, BR-030 to 034. **Scenarios:** §14.1 (money values), §14.3 (finalisation blocked), §14.4, §14.5, §14.12, §14.13, §14.15, §14.18 (invoice part), §14.19 (R8 shown).

**Estimate:** about **13 to 15 working days** (3 weeks, as in the roadmap).

---

## 1. Objective

Turn what was done in the salon into a correct, locked invoice. The bill is built by the system from the recorded services and products, so the desk can no longer leave work off it. A visit with unrecorded, disputed or unapproved work cannot be billed by a cashier, discounts above a person's limit need a second person's approval, and tax is applied the same way every time once you switch it on.

## 2. What you will be able to see at the end

1. **The bill on the visit page (desk).** Under the items, a **Bill** panel shows the draft invoice, worked out by the server: each line with quantity, price and discount, the discount on the whole bill, tax when it is switched on, and the total. It has no invoice number yet.
2. **What is stopping the bill.** A list of problems on the visit, worked out from the records each time you open it. Red ones stop ordinary billing: a service nobody has recorded (R1), a disputed record (R2), an extra service waiting for approval (R3), work recorded on a removed service that nobody has decided about (R4). Grey ones are for information: work on a rejected extra service, work by someone who was not assigned, a changed price.
3. **Discounts.** Kemi (cashier) gives 10% off a line or off the whole bill, with a reason, and it applies at once. When she asks for 20%, it becomes a request in **Approvals**, the bill stays as it was, and she cannot approve it herself. Ngozi (supervisor) approves it, the total changes, and Kemi is told.
4. **Finalise.** **Finalise bill** locks the invoice and gives it its number, for example `INV-2026-00014`. If the total changed since the screen was loaded (someone added a discount on another computer), it refuses and shows the new total to confirm. Two people pressing it at the same moment produce one invoice.
5. **Finalise with exception.** Ngozi, but not Kemi, can bill a visit that still has red problems, giving a reason. The invoice records which problems existed at that moment. Unrecorded services are still billed, extra services still waiting are left off.
6. **The invoice.** A read-only invoice page and an **A4 PDF** to download or print, with your logo, address, the lines, discounts, tax, total, amount paid so far (₦0 until payments arrive in P5) and the balance.
7. **Tax.** With VAT switched on in Settings, every taxable line gets it, exclusive or inclusive, exactly as in the SRS examples. Changing the rate later never changes an invoice already issued.
8. **Staff credit in naira.** When a bill is finalised, each person on each service gets their share of the line's value after discounts (the three braiders on a ₦20,000 braid get ₦6,666.66, ₦6,666.67 and ₦6,666.67). This is stored for staff performance and bonuses later.
9. **Forgotten work after the bill.** A stylist can still record a service within 48 hours of the bill (your late-window setting). It never changes the invoice. Work recorded on a service that was removed or left off the bill is flagged **R7** as high priority for you.
10. **Exceptions list (admin).** Bills finalised with an exception (R9), changed prices (R8) and late work on removed services (R7), each with **Mark as reviewed**. The P6 dashboard will show the same list.
11. **Invoices list (desk).** Search by invoice number, customer name or date.
12. **Demo data.** `app:demo` adds about 90 days of billed visits at Adunni (weekday flow, busy Saturdays, shared braids, discounts, one bill with an exception), and `app:demo --vat` gives the same history with VAT at 7.5%.

## 3. Work breakdown

### 3.1 Database

All migrations are additive. Money is kobo with `CHECK (>= 0)`, rates are basis points, business records use `ON DELETE RESTRICT`, and every table carries `business_id` so lookups by ID use the same fail-closed business scope as P3.

| # | Task | Output |
|---|---|---|
| D1 | `discounts`: service_order_id, order_item_id (null means the whole bill), kind (fixed, percent), value_kobo or value_bp, reason, applied_by, approval_request_id, status (active, pending, removed), removed_by, removed_at, removed_reason. At most one active discount per line and one for the whole bill. | Migration |
| D2 | `approval_requests`: subject_type (discount), subject_id, requested_by, status (pending, approved, rejected, withdrawn), decided_by, decided_at, decision_reason. INDEX(business_id, status, created_at). | Migration |
| D3 | `invoices`: service_order_id, number, current_revision_no, status (finalised; voided arrives in P5). **UNIQUE(service_order_id)** and UNIQUE(business_id, number). | Migration |
| D4 | `invoice_revisions`: invoice_id, revision_no, subtotal_kobo, line_discount_kobo, invoice_discount_kobo (with its kind and value), tax_kobo, total_kobo, tax_enabled, tax_name, tax_rate_bp, tax_mode, reason, created_by, business_day. UNIQUE(invoice_id, revision_no). Append-only. | Migration |
| D5 | `invoice_lines`: invoice_revision_id, order_item_id, type, description, quantity, unit_price_kobo, original_price_kobo (when overridden), line_value_kobo, line_discount_kobo, invoice_discount_share_kobo, net_kobo, tax_kobo, line_total_kobo, taxable. Append-only. | Migration |
| D6 | `finalisation_exceptions`: service_order_id, invoice_id, reason, discrepancies (JSON list of codes and items), created_by. Append-only. | Migration |
| D7 | `reconciliation_decisions` (moved here from P3): order_item_id, execution_id, decision (reinstate, confirm_cancellation), reason, decided_by. Append-only. | Migration |
| D8 | `exception_reviews`: subject_type, subject_id, reviewed_by, note. UNIQUE(subject_type, subject_id). A flag only. | Migration |
| D9 | `contribution_ledger`: invoice_revision_id, invoice_line_id, execution_id, employee_id, share_bp, allocated_kobo, participated_kobo, business_day, superseded_at, superseded_reason. INDEX(employee_id, business_day, superseded_at); INDEX(invoice_line_id, superseded_at). Rows are superseded, never edited. | Migration |

### 3.2 Reconciliation

| # | Task | Output |
|---|---|---|
| R1 | `ReconciliationQuery`: R1 to R9 calculated from items, executions, approval requests, decisions, invoice lines and exceptions. Nothing is stored except the three records in §6.7. The same answer every time for the same records (FR-REC-008). | Query, tests |
| R2 | Rules worth knowing: R6 is raised only when a service has assignments and someone outside them is on the record, so visits without assignments stay quiet. R7 is work recorded after the bill on a service that is not on it (removed, or left off by an exception). | Query, tests |
| R3 | `DecideCancelledWork` (`execution.correct`): for R4, reinstate the service (it becomes billable again) or confirm the cancellation (the work stays on record, not billed, no credit). Reason required, segregation of duties against the person who recorded it. | Action, tests |
| R4 | When R4 actually happens: with the P3 rules nobody can record work on a removed service while the visit is open, so R4 arises once a billed visit is reopened by a void (P5) after late work on a removed service. P4 builds and tests the check and the decision with fixtures; reinstating on a billed visit needs an amendment and comes with P5. | Note |

### 3.3 Discounts

| # | Task | Output |
|---|---|---|
| S1 | `ApplyDiscount` (`discount.apply`): a line or the whole bill, a fixed amount or a percentage, reason required, open visits only. Within the person's cap it applies at once and replaces any earlier discount on the same line or bill (the earlier one is kept as removed). | Action, tests |
| S2 | Cap check (FR-DIS-004, P1 caps): the percentage is measured against the line value, or the bill after line discounts; a fixed amount is converted to a percentage of the same base. The naira cap counts the discounts that person has applied on this bill (Q1). With several roles the highest cap wins (P1 rule). | Rule, tests |
| S3 | Over the cap: an approval request instead (§6.4). The discount is not applied; users with `discount.approve` are notified. Absolute limits (FR-DIS-006) are checked first, so nobody can even ask for more than the bill is worth. | Action, tests |
| S4 | `DecideDiscount` (`discount.approve`): approve or reject (reason required). Segregation of duties: not your own request (Owner exempt and flagged). The approver's own cap must cover the discount, so a supervisor (30%) cannot approve 40%. On approval the bill is recalculated and must still be at least what has been paid (always true until P5). | Action, tests |
| S5 | `WithdrawDiscountRequest` (the requester) and `RemoveDiscount` (`discount.apply`, reason). Pending requests are withdrawn automatically, with a system reason, when the visit is billed or cancelled. | Actions, tests |
| S6 | A discount on a service that is later removed is ignored while the service is off the bill. A fixed discount that becomes larger than what is left on the bill shows as a problem on the draft and stops finalisation until it is changed. | Rule, tests |

### 3.4 Invoices and finalisation

| # | Task | Output |
|---|---|---|
| F1 | `DraftInvoice`: turns the visit's billable items (with overrides and discounts) and the current tax setting into the P0 `InvoiceCalculator` input. The same code serves the preview, finalisation and, in P5, amendments. | Service, tests |
| F2 | `FinaliseOrder` (`invoice.finalise`, `Idempotency-Key` required). Lock order: visit, then invoice sequence. Checks after the lock: visit open; no red problems; the displayed total equals the server total (else `409 TOTAL_CHANGED` with the breakdown); at least one billable line (else `422 NOTHING_TO_BILL`, cancel the visit instead); no fixed discount larger than the bill; amount paid not above the total (always ₦0 until P5, wired now). | Action, tests |
| F3 | In the same transaction: invoice number from the `numbering.invoice` sequence, revision 1 with the tax snapshot, the lines, the visit set to Finalised with its business day and the end of the late window, pending discount requests withdrawn, the audit event, and `InvoiceRevisionCreated`. | Action, tests |
| F4 | Finalise with exception (`invoice.finalise_with_exception`, reason): allowed with red problems. A `finalisation_exceptions` row lists them. Unrecorded and disputed services are billed; extra services still waiting are left off; services under R4 are treated as removed (FR-INV-014). | Action, tests |
| F5 | Concurrency (§14.15): the visit lock plus UNIQUE(service_order_id) on invoices. A second finalisation waits, then gets `409 ORDER_NOT_OPEN`; exactly one invoice and one number exist. A retry with the same key replays the first answer. | Tests |
| F6 | Invoices are read-only: no route and no model path updates or deletes a revision or a line, or adds or removes a line (FR-INV-012). A route-list test proves it. | Tests |
| F7 | Invoice PDF: dompdf, A4, one simple template (header with logo, name, address and phone; invoice number, date and customer name; lines; discounts; tax line only when tax applied, with name, rate and mode; total, paid so far, balance; your invoice footer). Generated on request, never stored. I send you a sample in week 1 to approve (Q4). | Template, tests |

### 3.5 Staff credit (Performance module, ledger writer)

| # | Task | Output |
|---|---|---|
| L1 | `LedgerWriter`, listening inside the same transaction: on a new revision, one row per contributor on every billed service line with an active record. Base = the line's value after all discounts, before tax (BR-011). Shares and amounts from the P0 `AllocationCalculator`; the remainder goes to the primary. | Listener, tests |
| L2 | After the bill, when a billed line's record changes (correction, split override, cancellation, supervisor adding or removing someone, late work on a billed but unrecorded line), the line's rows are superseded and new ones written in the same transaction. | Listener, tests |
| L3 | Invariant: for every billed line with an active record, the active rows add up exactly to the line net (I-5). Products and lines without a record have no rows. | Tests |

### 3.6 After the bill (changes to P3 behaviour)

| # | Task | Output |
|---|---|---|
| A1 | Late work (FR-EXE-013, §14.12, §14.13): within the late window any `execution.submit` user may record work on a billed visit, and after it only `execution.submit_late`. Work on a billed line writes credit; work on a removed or left-off service is now **accepted** (P3 refused it), raises R7 and notifies users with `dashboard.view`. The invoice never changes. | Change, tests |
| A2 | Employees' **Today** also shows visits billed within the late window, under **Recently billed**, with the same restricted fields. Otherwise a stylist could not record forgotten work, because P3 shows employees open visits only. | Change, tests |
| A3 | Adding or removing people on a billed visit: `execution.submit_late` (within the window) or `execution.correct`, as in FR-ATTR-013 (Q3). Disputes, dismissals, corrections and split overrides stay possible and rewrite the credit. | Change, tests |
| A4 | Adding items, removing items, price changes and discounts on a billed visit are refused (`ORDER_NOT_OPEN`) until amendments arrive in P5. An extra service can still be requested within the window (it raises R7) and can be rejected or withdrawn; approving it needs an amendment, so it returns `409 AMENDMENT_REQUIRED` until P5 (FR-ADD-011). | Change, tests |

### 3.7 Exceptions and reviews

| # | Task | Output |
|---|---|---|
| X1 | `ExceptionsQuery`: R7 (high priority), R8 and R9, newest first, with whether each was reviewed. | Query, tests |
| X2 | `ReviewException` (`dashboard.view`, optional note): a flag only, never changes business data (DR-011). | Action, tests |

### 3.8 Web app

| # | Task | Output |
|---|---|---|
| W1 | Visit page, Bill panel: draft invoice from the server, problems list with red and grey badges, discount dialog (line or bill, % or ₦, reason, "needs approval above your limit of 10%"), pending discount requests with withdraw, **Finalise bill** (with the reasons when blocked), **Finalise with exception** for permitted users, the `TOTAL_CHANGED` confirmation. | Components |
| W2 | R4 decision dialog for supervisors. | Component |
| W3 | Invoice page (read-only) with **Download PDF** and **Print**; Desk › Invoices list with search. | Pages |
| W4 | Visits board: **Open** and **Billed today** tabs. | Change |
| W5 | Admin › Approvals takes discount requests next to extra services, each person seeing only what they may decide. | Change |
| W6 | Admin › Exceptions with **Mark as reviewed**. | Page |
| W7 | Staff: **Recently billed** on Today (A2). Employees still never see the bill. | Change |
| W8 | Playwright: unrecorded service blocks a cashier and a supervisor finalises with an exception; 10% bill discount with 7.5% VAT matches E3 to the kobo; a cashier's 20% request is approved by the supervisor; two finalisations at once give one invoice; late work on a removed service shows R7; the PDF downloads. | Browser tests |

### 3.9 Demo data and documentation

| # | Task | Output |
|---|---|---|
| M1 | `app:demo` adds about 90 days of billed visits (around 2,000), built through the real actions so every total and credit row obeys the same rules. Includes busy Saturdays, three-person braids, discounts within and above caps, a price change, a bill with an exception and late work. Target: under 3 minutes. | Seeder |
| M2 | `app:demo --vat`: the same with VAT 7.5% exclusive switched on. | Option |
| M3 | `docs/demo-data.md` steps for P4, `docs/permissions.md` (rules on top of permissions for discounts and billing), OpenAPI, and a one-page "Billing a visit" guide for the desk. | Docs |

## 4. API changes

All under `/api/v1`, cookie session, scoped to the current business. • = `Idempotency-Key` required.

| Endpoint | Permission |
|---|---|
| `GET /orders/{id}/reconciliation` | `reconciliation.view` |
| `GET /orders/{id}/invoice-preview` | `invoice.view` |
| `POST /orders/{id}/discounts`, `POST /discounts/{id}/remove` | `discount.apply` |
| `GET /approvals?filter[type]=discount\|additional_service` | `additional.decide` or `discount.approve` (each sees their own kind) |
| `POST /approvals/{id}/approve`, `/reject` | `discount.approve` |
| `POST /approvals/{id}/withdraw` | The requester |
| `POST /order-items/{id}/reconciliation-decision` | `execution.correct` |
| `POST /orders/{id}/finalise` • | `invoice.finalise`, or `invoice.finalise_with_exception` with `with_exception` |
| `GET /invoices`, `GET /invoices/{id}` | `invoice.view` |
| `GET /invoices/{id}/pdf` | `document.share` |
| `GET /exceptions`, `POST /exceptions/review` | `dashboard.view` |

No new permissions. Discounts use the role caps from P1. New error codes: `FINALISATION_BLOCKED` (409, with the problems), `TOTAL_CHANGED` (409, with the breakdown), `NOTHING_TO_BILL`, `DISCOUNT_TOO_LARGE`, `APPROVER_CAP_EXCEEDED`, `AMENDMENT_REQUIRED`, `NOT_NEEDED` (an R4 decision on a service without R4). Employee responses never contain invoice data; the P3 key-walking test is extended to the new shapes.

## 5. Tests and acceptance criteria

### Tests that must pass in CI

1. Permission matrix and business isolation for every new endpoint and table, including the action-level checks (approver's cap, requester-only withdraw, exception permission).
2. §14.4: three items, one unrecorded: R1 shown, ordinary finalisation refused, a cashier cannot finalise with an exception, a supervisor can and all three are billed, R9 listed.
3. §14.5: E3 (exclusive) and E4 (inclusive) to the kobo; cashier 10% accepted, 20% becomes a request she cannot approve, a supervisor approves and the totals change; after a rate change the earlier invoice still shows 7.5%.
4. **Invariants on stored invoices:** many random visits finalised through the real action, then I-1 to I-5 and FR-DIS-006 checked on the saved rows, and the ledger total equal to the billed service line nets.
5. §14.12 and §14.13: late work on a removed service accepted with R7 and the invoice unchanged; refused 49 hours after the bill; accepted for a supervisor with `execution.submit_late`.
6. §14.15: real parallel processes finalising one visit give one invoice and one number. Same key replays the first answer, a different body with the same key is refused.
7. §14.18 and §14.19: the invoice keeps ₦20,000 after the catalogue moves to ₦25,000; a changed price shows R8 and the original price on the invoice line.
8. Ledger: E1 and E2 amounts; rewritten on correction, override and cancellation after the bill; no rows for products or rejected work.
9. No route or code path changes or deletes invoice revisions, lines, ledger rows, exceptions or decisions.
10. Notifications for discount requests, decisions and R7, without amounts.
11. PDF: renders A4 with the number, lines, tax line and totals; refused without `document.share`.
12. Demo runs twice without duplicates, and with `--vat`.
13. Frontend unit tests for the bill panel, discount dialog and finalise conflict; Playwright journeys in W8; Pint, Larastan, lint, build, export check, em-dash check.

### Acceptance criteria (from the roadmap)

- A visit with an unrecorded service cannot be finalised by a cashier.
- A supervisor's exception is recorded and shown.
- A 10% bill discount and 7.5% tax match E3 to the kobo.
- Two simultaneous finalisations produce one invoice.

## 6. Security review

- All amounts come from the server. The browser sends the total it showed only so the server can refuse a stale screen.
- Nobody can add or remove an invoice line directly; lines exist only through finalisation (FR-INV-012), and issued invoices never change.
- Discount caps and segregation of duties on approval, with the Owner exemption flagged; an approver cannot approve above their own cap.
- Finalising with an exception needs its own permission and a reason, and records exactly what was wrong.
- Every command locks the visit first; the unique index on invoices is the backstop against a second invoice.
- Employees never receive invoice, discount or credit amounts in P4.
- PDFs escape everything they print and are generated on request only.

## 7. Risks and mitigation

| Risk | Mitigation |
|---|---|
| Calculation edge cases | P0 property tests on the calculator, plus P4 property tests on saved invoices and credit rows. |
| PDF layout limits, and the ₦ sign in PDF fonts | A simple template with a font that has the ₦ sign; sample sent to you in week 1. |
| Behaviour changes after the bill confuse staff | The changes in §3.6 are listed in the desk guide and the report, and shown in screenshots. |
| 90 days of demo data is slow to build | Built through the real actions with a time target; if it runs long I reduce the volume, not the rules. |
| The phase is large | Three slices, each tested before the next: problems list, draft bill and discounts (week 1); finalisation, invoice, PDF and credit (week 2); after-the-bill rules, exceptions, demo history and browser tests (week 3). |

## 8. Not in this phase

- Payments, receipts, part payments, refunds and the real "amount paid" check: P5.
- Amendments (new revisions), voids, approving extra services on a billed visit, reinstating under R4 on a billed visit: P5.
- Sharing invoices to WhatsApp, share links and email: P5, with receipts.
- The owner dashboard (it will show the exceptions list): P6.
- Staff seeing their credit in naira, and bonuses: P7. Until then **My work** keeps showing percentages.

## 9. Questions before I start

1. **The naira discount cap.** A cashier's default cap is 10% and at most ₦5,000 per invoice. I plan that the ₦5,000 counts the discounts **that person** applied on the bill; a discount someone else applied or approved does not use up her allowance. Recommended: yes. The alternative counts every discount on the bill.
2. **One discount per line and one on the whole bill.** A new discount on the same line (or on the whole bill) replaces the earlier one, which is kept as removed. Recommended: yes. Stacking several discounts on one line makes the bill harder to read and to check.
3. **Adding people to a record after the bill.** The SRS lets only a supervisor (or someone with late-submission rights) add or remove people once the bill is finalised. A stylist who forgot to join asks a supervisor; she can still record forgotten work herself within 48 hours. Recommended: yes, because credit changes after billing are worth a second pair of eyes.
4. **What the invoice shows.** Customer or guest **name** only (no phone or email), no staff names. I send you a sample PDF in week 1, and you approve the template before the phase ends (roadmap Definition of Done). Recommended: yes.
5. **Demo history.** About 90 days and around 2,000 billed visits, built now so you can test P5 payments and P6 reports on realistic volume. Recommended: yes.

Also decided without a question, tell me if you disagree: a visit with nothing billable (everything removed or rejected) cannot be finalised and should be cancelled instead.

Open from earlier phases, unchanged unless you say otherwise: the 20-failures-per-address sign-in rule stays; trusted proxies stay unset until you tell me the API sits behind Cloudflare or another proxy; HSTS is planned for P6.

## 10. Definition of Done

- The acceptance criteria are met and shown with screenshots in the P4 report.
- All tests in §5 pass locally, and GitHub Actions passes after your push.
- You have approved the invoice template.
- The demo data, desk guide, permissions reference and API description are updated.
- A commit plan with ready commit messages is in the report.
- You approve P4 before the P5 plan is written.
