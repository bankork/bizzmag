# Phase P4: Reconciliation, Discounts, Tax and Invoicing, Report

**Date:** 2026-11-30
**Plan:** [p4-reconciliation-and-invoicing-plan.md](p4-reconciliation-and-invoicing-plan.md) v1.0 (approved with the recommended defaults: the naira cap counts the discounts that person gave on the bill; one discount per line and one on the whole bill; only a supervisor changes people on recorded work after the bill; the invoice shows the customer's name only; about 90 days of demo history)
**Branch:** `development`
**Status:** Approved by the product owner on 2026-11-30, with the invoice template (commits f6a0e50, 987125d, 470e9f6). The CI fixes that followed (API description title, server and database) are in commits f568b5a and 69a999d.

---

## 1. What you can do now

The desk can no longer under-bill: the bill is built from what was done, and a cashier cannot finalise while work is missing.

| # | Try this | Screenshot |
|---|---|---|
| 1 | As **Kemi**, open a visit where a service is not recorded: **Things to check** marks it **Stops the bill**, and **Finalise bill** is greyed out. | [blocked](p4-screenshots/01-desk-bill-blocked.png) |
| 2 | **Discount on the bill**, or **Discount** next to a line: a percentage or an amount, with a reason. The dialog tells Kemi her limit. | [discount](p4-screenshots/02-discount-dialog.png) |
| 3 | Above her limit, the discount shows **Waiting for approval** and the total stays the same. | [waiting](p4-screenshots/03-discount-waiting-for-approval.png) |
| 4 | As **Ngozi**, **Approvals** lists the discount with the total now and the total if approved. She approves; Kemi is told. | [approvals](p4-screenshots/04-approvals-with-discount.png) |
| 5 | With VAT on at 7.5%, a 10% discount on ₦20,000 + ₦10,000 gives ₦29,025.00, exactly as SRS example E3. | [bill](p4-screenshots/05-desk-bill-with-discount-and-vat.png) |
| 6 | **Finalise bill** gives the invoice its number. The invoice page is read-only; **PDF to print** opens the A4 invoice. | [invoice](p4-screenshots/06-invoice.png) |
| 7 | As **Ngozi**, **Finalise with exception** with a reason bills a blocked visit. The invoice records what was not sorted out. | [exception](p4-screenshots/07-finalise-with-exception.png) |
| 8 | On a phone, **Today** has **Recently billed**: forgotten work can still be recorded for 48 hours, without changing the invoice. | [phone](p4-screenshots/08-staff-recently-billed-phone.png) |
| 9 | As **Adunni**, **Exceptions** lists bills finalised with an exception, changed prices, and late work on services not on the bill, with **Mark as reviewed**. | [exceptions](p4-screenshots/09-owner-exceptions.png) |
| 10 | **Invoices** in the desk menu, searchable by number, visit or name. | [invoices](p4-screenshots/10-desk-invoices.png) |

**Your part: approve the invoice template.** A sample is in [p4-sample-invoice.pdf](p4-sample-invoice.pdf) (A4, 24 KB). It shows your logo when one is uploaded in Settings, the salon's address and phone, the invoice number, date and visit, the customer's name (no phone, no staff names), the lines, discounts, tax when it applies, the total, paid so far and the balance, and your invoice footer. Tell me anything to change.

**On your machine:** run `php artisan migrate` for the new tables, or `php artisan app:demo --fresh` to rebuild the demo with about 90 days of billed visits (about 2 minutes; add `--vat` to bill them with VAT). The steps to try are in [demo-data.md](../demo-data.md) and the one-page desk guide is [desk-billing-guide.md](../desk-billing-guide.md).

## 2. Results

All run on this machine against MySQL 8.4.

| Check | Result |
|---|---|
| Backend tests (unit, feature, architecture, concurrency) | **513 passed**, 98,346 assertions (P3: 457) |
| Concurrent finalisation, real parallel PHP processes | 3 people finalising one visit at once: one invoice, one number, no gap in the numbering. Passed 3 runs out of 3. |
| Invariants on saved invoices | 40 random visits (prices, quantities, products, line and bill discounts, tax mode, 1 to 3 people) finalised through the real action; I-1 to I-5 and FR-DIS-006 hold on every saved row, and the credit total equals the billed service line nets |
| Pint, Larastan level 6 | Pass, 0 errors |
| OpenAPI contract up to date | Pass (72 paths, P3: 58) |
| Migrations roll back and re-apply cleanly | Pass |
| Frontend lint, type check | Pass |
| Frontend unit tests | **87 passed** (P3: 80) |
| Static build, export check, no em-dashes | Pass |
| **Browser tests** (Chromium, real API, separate sessions per person) | **21 passed** (P3: 17) |
| Demo history | 1,495 billed visits over 90 days in 108 seconds; the credit total equals the billed service line nets |
| Container deployment verification | **Runs on GitHub after your push.** P4 adds migrations only. |

## 3. Acceptance criteria

| Criterion (roadmap P4) | Proven by |
|---|---|
| A visit with an unrecorded service cannot be finalised by a cashier | Browser test "an unrecorded service stops the cashier..."; `FinalisationTest::test_an_unrecorded_service_stops_the_cashier_and_a_supervisor_bills_it_with_an_exception` |
| A supervisor's exception is recorded and shown | Same tests: the finalisation exception keeps the open problems, R9 appears on the visit and in the owner's Exceptions list |
| A 10% bill discount and 7.5% tax match E3 to the kobo | Browser test "a 10% bill discount with 7.5% VAT matches E3..." (₦29,025.00 on screen and on the invoice); `FinalisationTest::test_a_ten_percent_bill_discount_with_exclusive_vat_matches_e3_to_the_kobo`; E4 (inclusive) has its own test |
| Two simultaneous finalisations produce one invoice | `FinalisationConcurrencyTest` (3 real processes); browser test with two people at once |

SRS scenarios covered: §14.1 (money values: E1 credit 6,666.66 / 6,666.67 / 6,666.67), §14.3 (blocked until decided), §14.4, §14.5, §14.12, §14.13, §14.15, §14.18 (invoice keeps the visit's price), §14.19 (R8 with the original price on the invoice line).

## 4. Security review

| Requirement | How it is met | Test |
|---|---|---|
| FR-INV-012 No direct line changes | Lines exist only through finalisation. No route writes to invoices, and revisions, lines, exceptions and R4 decisions refuse any update or delete in code. Credit rows can only be marked superseded. | `InvoiceTest` (route scan, append-only checks) |
| BR-016 Server calculates | One calculator path for preview and finalisation. The browser sends the total it showed only so a stale screen is refused (`TOTAL_CHANGED`). | `FinalisationTest`, frontend unit test |
| FR-DIS-004, BR-034, BR-040 Discount caps and segregation | Caps from the role; over the cap becomes a request; nobody decides their own request (owner flagged); the approver's own cap must cover it | `DiscountTest` |
| `invoice.finalise_with_exception` | Supervisors and the owner only; reason required; the open problems are kept | `FinalisationTest`, permission matrix |
| §7.7.2 Concurrency | Visit lock first, then the invoice sequence; UNIQUE(service_order_id) on invoices as the backstop; one active discount per scope enforced by a unique generated column | `FinalisationConcurrencyTest` |
| §7.7.4 Idempotent finalise | `Idempotency-Key` required; a retry returns the same invoice; a different total with the same key is refused | `FinalisationTest` |
| BR-041 Employees | No invoice, discount or credit amounts; billed visits within the window show the same restricted fields | `EmployeeOrderViewTest` (key walk), `AfterTheBillTest` |
| SEC-003 Business scope | Every new table is scoped; another salon's bills, invoices, PDFs, discounts, approvals and exceptions cannot be seen or changed | `BusinessIsolationTest` |
| FR-NOT-004 Notifications | Discount requests, decisions and R7 carry no amounts | `DiscountTest`, `AfterTheBillTest` |
| PDF | Blade escapes everything; generated on request, never stored; `Cache-Control: no-store` | `InvoiceTest` |

## 5. Plan tasks

All plan tasks D1 to M3 are done. Notes:

| Task | Note |
|---|---|
| D1 | One active discount per line and one for the bill is also enforced by the database (a unique generated column), not just the code. |
| R4 | As planned, P3's rules mean work cannot be recorded on a removed service while a visit is open, so R4 is tested with a fixture. It arises for real when a billed visit is reopened by a void in P5. |
| S2 | A fixed discount counts as the percentage it is of the line, or of the bill after line discounts. |
| F7 | Fonts are embedded as subsets, so the PDF is about 24 KB, small enough to send on WhatsApp in P5. |
| L1 | The credit base is the line's value after both discounts, before tax (BR-011). Equal splits give each assistant the rounded share and the main person the remainder (E1). |
| A2 | Staff see **Recently billed** collapsed under Today, so the list stays short. |
| A4 | Staff screens hide **Ask for an extra service** on billed visits. The API still accepts a late request within the window (FR-ADD-011) and flags it R7; approving it waits for amendments in P5. |
| M1 | 1,495 billed visits (the plan said about 2,000; the weekday flow came out lower at about 15 a day). Built in one database transaction per day, which took it from 210 to 108 seconds with the same result. |

## 6. Where I changed the plan

1. **Error code for a too-large discount.** Applying one returns `DISCOUNT_TOO_LARGE`, as planned. The P0 calculator's own `DISCOUNT_INVALID` stays for a percentage over 100%, which the form already refuses.
2. **A late window error is 403, not 409.** `LATE_WINDOW_CLOSED` keeps the status P3 gave it.
3. **Demo history length is configurable** (`DEMO_HISTORY_DAYS`, default 90). The browser tests use 2 days so they start quickly; your demo is unchanged.
4. **No new packages.** dompdf was already installed in P0.

## 7. Things you should know

1. **Your turn: the invoice template** (section 1). It is part of the Definition of Done.
2. **Disk space.** During this phase your Mac's disk reached 336 MB free of 466 GB, and the local MySQL server stopped while writing. It restarted cleanly and nothing was lost. Space has since been freed (12 GB free). Keep a few GB free when running `app:demo --fresh` and the browser tests.
3. **A billed visit is locked for billing changes** (items, prices, discounts) until amendments arrive in P5. Supervisors can still correct recorded work, which rewrites the staff credit without changing the invoice.
4. **Paid so far is ₦0** on every bill until payments exist (P5). The checks that compare the total with what was paid are already in place.
5. **Still open from P1, unchanged:** the 20-failures-per-address sign-in rule stays; trusted proxies stay unset until you tell me the API is behind Cloudflare or another proxy; HSTS is planned for P6.

## 8. Commit plan

Nothing is staged. Run these from the repository root, in order, then push.

1. **Backend**

   ```bash
   git add backend
   git commit -m "feat(backend): reconciliation, discounts with approval, tax, finalisation, invoices and staff credit

   - Reconciliation R1 to R9 worked out from the records, and the R4
     decision (put back on the bill or keep removed)
   - Discounts on a line or the whole bill within the role cap; over the
     cap an approval request, with segregation of duties and the
     approver's own cap; one active discount per scope in the database
   - Finalise: gate, displayed-total check, idempotent, invoice number,
     revision 1 with the tax snapshot, lines, finalisation exceptions;
     invoices and their lines can never change
   - Staff credit ledger written with the bill and rewritten when
     recorded work changes after it
   - After the bill: late work within the window (R7 when not billed),
     people changed by supervisors only, extra services wait for
     amendments
   - A4 invoice PDF, exceptions list with review flag, notifications
   - Demo: about 90 days of billed visits, --vat option
   - 513 tests: concurrency, invariants on saved invoices, isolation"
   ```

2. **Frontend**

   ```bash
   git add frontend
   git commit -m "feat(frontend): bill panel, discounts and approvals, finalise, invoices and exceptions

   - Visit page bill: things to check, draft lines, discounts, pending
     requests, finalise and finalise with exception, changed-total notice
   - Invoice page and list, A4 PDF to print
   - Approvals queue takes discount requests; owner exceptions list
   - Visits board: billed today; staff Today: recently billed
   - Browser tests for the gate, E3 with VAT, discount approval and
     simultaneous finalisation"
   ```

3. **Docs**

   ```bash
   git add docs
   git commit -m "docs: P4 plan and report, desk billing guide, sample invoice, API description

   - Phase 4 plan (approved) and report with screenshots
   - P3 report marked approved
   - Sample invoice PDF for the template approval
   - Desk billing guide; Phase 4 steps in the demo guide; billing rules
     in the permissions reference
   - OpenAPI description with the billing endpoints"
   ```

4. **Check and push**

   ```bash
   git status            # should say "nothing to commit, working tree clean"
   git log --oneline -4
   git push
   ```

## 9. Approval

Please review, approve or comment on the invoice template, push, and share the GitHub Actions results. When you approve P4, I will write the P5 plan (payments, receipts, refunds and amendments) for your approval before building anything.

