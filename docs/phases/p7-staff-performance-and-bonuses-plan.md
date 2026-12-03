# Phase P7: Staff Performance and Bonuses, Detailed Plan

**Version:** 1.0
**Date:** 2026-12-02
**Status:** Approved by the product owner on 2026-12-02.

**Approval notes:** all five questions use the recommended defaults. Q1: no written scheme yet, so go-live starts with 5% of monthly allocated contribution for stylists, and other rules are added later from the Rules screen. Q2: staff see their own bonuses only once Approved or Paid. Q3: payouts are cash or transfer with an optional reference. Q4: P7 is signed off on the demo history; the first real bonus cycle is the first full month after go-live. Q5: a positive adjustment is paid in the next calculation even when that period's minimum is missed.

**Roadmap reference:** Stage 4 v1.2, P7 (**Release 2**). **Requirements:** SRS v1.2 §4.17 (FR-PERF-001 to 012), §4.18 (FR-BON-001 to 021), FR-DASH-006 and 007 (moved here from P6), §5.6 (BR-021 to 024), §6.9 (bonus transitions), §7.6.7 (bonus calculation), DR-009, C-11, RR-13, RR-14. **Scenarios:** §14.1, §14.9, §14.21, §14.24 (calculating against approving), worked example E6.

**Estimate:** about **10 to 12 working days** of build (2 to 2.5 weeks). It can run while you work through the go-live checklist; nothing in P7 changes how the desk bills or takes money.

---

## 1. Objective

Give every staff member fair figures for their own work, and pay bonuses from records nobody can quietly change. At the end of P7 you set up a bonus rule such as "5% of monthly allocated contribution", calculate a month, approve it, record the payout, and see that a later correction to that month turns into an adjustment on the next month's bonus instead of silently changing a bonus already paid.

The bonus module is a calculator with an approval trail. It is not payroll (C-11): it does not hold salaries, deductions or bank details, and the screens never call it payroll.

## 2. What you will be able to see at the end

1. **My performance (staff).** Tunde opens **My performance** on his phone and picks today, this week, this month or a custom range. He sees:
   - services done, by service and by category, and how many were solo or with colleagues;
   - customers served (distinct visits he worked on);
   - **Allocated contribution**: his share of what the salon billed for those services, after discounts and before tax;
   - **Collected contribution**: the part of that share the salon has been paid for so far;
   - **Participated value**: the full value of every service he took part in, labelled "not revenue, for information only".

   Each figure has a one-line definition next to it. Work on visits whose bill is not finalised yet shows separately as **Provisional**.
2. **Team performance (supervisor and owner).** **Admin › Performance** shows the same figures for every staff member side by side for a period, with a total row. The allocated total equals the net service revenue on the revenue report for the same period, and the screen says so. Open a person to see their services; download it as CSV.
3. **Bonus rules (owner).** **Admin › Bonuses › Rules**: create a rule by choosing:
   - **Period**: weekly (Monday to Sunday) or monthly;
   - **Basis**: allocated contribution, collected contribution, or number of services;
   - **Formula**: a percentage (or a fixed amount per service), a fixed amount once a threshold is reached, or tiers;
   - **Who and what counts**: service categories, people or roles, and optional minimums (for example "at least 40 services and ₦250,000 allocated").

   A **Try it** box shows what the rule pays for a sample figure, for example ₦600,000 on the tiered rule gives ₦11,000, before you save. Editing a rule saves a new version; bonuses already calculated keep the version they used.
4. **Calculate and review.** **Admin › Bonuses › Calculations**: Ngozi (or you) picks a rule and a finished period, for example November, and presses **Calculate**. Each person gets a line: basis, formula result, adjustments carried in, amount payable, and **Calculated** status. Open a line to see the exact services and bills it used and, for the collected basis, the share of each bill that had been paid at that moment. People who did not qualify are listed with the reason ("38 services, minimum is 40").
5. **Approve, void, pay.** You approve the lines (the person who calculated cannot approve their own run; you are exempt, and it is flagged in the audit log). You can void a Calculated or Approved line with a reason. **Record payment** asks for the date, method (cash or transfer) and a reference, and pays the full approved amount once. Recalculating a period replaces the lines that are still Calculated; approved and paid lines stay as they are.
6. **Corrections become adjustments.** If November's work is corrected after its bonus was approved or paid (a split changed, an amendment, a voided bill), the paid bonus does not change. The system re-runs November's rule version with the corrected figures and records the difference, for example **−₦100**, as an adjustment. December's bonus includes it, and the line shows where it came from. If adjustments would take a bonus below zero, the payout is ₦0 and the rest carries to the following period. **Admin › Bonuses › Adjustments** lists every adjustment and where it was used.
7. **My bonuses (staff).** Staff see their own bonuses with the breakdown, and their payout record once paid (see Q2 for which statuses they see).
8. **Dashboard.** The owner's dashboard gains a staff summary (top contributors for the period, allocated and services) and a bonus summary by status (Calculated, Approved, Paid, with amounts), each matching its report.
9. **Demo data.** Three demo rules (5% of monthly allocated contribution for stylists, ₦10,000 at 60 services a month, and the tiered rule from the PRD), with September paid, October approved and November calculated, plus one correction to October that shows as an adjustment in November.

## 3. Work breakdown

### 3.1 A fix found while planning: date staff credit by the bill's finalisation day

The revenue report dates billed revenue by the day the bill was first finalised and uses its current total. The staff ledger currently dates each row by the day of the bill revision that wrote it, so a November bill amended in December moves that work into December. Staff figures would then stop adding up to revenue for both months (FR-PERF-010), and a correction to November would not reach November's bonus as an adjustment.

**Change:** performance and bonus queries date ledger rows by the invoice's first finalisation day (FR-PERF-011, SRS §7.6.7), the same date the revenue report uses. The ledger rows themselves are not edited. A test amends a past bill and checks that both months still reconcile.

### 3.2 Database

All migrations are additive. Money is kobo, business records use `ON DELETE RESTRICT`, and every table carries `business_id`. The tables follow Stage 3 §6.

| # | Table and key points |
|---|---|
| D1 | `bonus_rules`: name, is_active, current_version_id. Deactivated, never deleted. |
| D2 | `bonus_rule_versions`: bonus_rule_id, version_no, definition JSON with `schema_version` (DR-009), created_by. UNIQUE(bonus_rule_id, version_no). Never changed after it is written. |
| D3 | `bonus_calculations`: bonus_rule_version_id, employee_id, period_start, period_end, basis (kobo or count), formula_kobo, adjustments_kobo, payable_kobo, carry_forward_kobo, breakdown JSON, status (calculated, approved, paid, voided), calculated_by/at, approved_by/at, voided_by/at with reason, inputs_changed_at. One live (not voided) line per rule, employee and period. |
| D4 | `bonus_calculation_inputs`: calculation_id, ledger_id, invoice_id, collected ratio as numerator and denominator (FR-BON-021). |
| D5 | `bonus_adjustments`: bonus_rule_id, employee_id, origin_calculation_id, amount_kobo (signed), reason, linked_calculation_id, consumed_by_calculation_id. Append-only apart from the two link columns. |
| D6 | `bonus_payments`: calculation_id (UNIQUE), amount_kobo, paid_on, method, reference, paid_by. Append-only. |
| D7 | Index on the ledger for (employee_id, superseded_at) joined to invoices by finalisation day, checked with `EXPLAIN` on load data. |

### 3.3 Performance (Performance module)

| # | Item | Done when |
|---|---|---|
| P1 | One set of performance queries used by My performance, Team performance, the dashboard summary and the bonus engine's inputs: services and counts by service and category, solo against collaborative, customers served, participated, allocated and collected contribution. Only current ledger rows on finalised, billable lines with active work count (FR-PERF-012). | Feature tests with the §14.1 numbers (₦20,000 shared by three: ₦6,666.66 + ₦6,666.67 + ₦6,666.67) |
| P2 | Periods: day, week (Monday start), month, custom up to one year, in the Lagos timezone, reusing the P6 period helper. | Edge tests at 23:59 and 00:00 |
| P3 | Provisional figures from work on visits not yet billed, kept apart and labelled (FR-PERF-011). | Feature test |
| P4 | FR-PERF-010: allocated contribution across all staff equals net service revenue for the same period, including amended and voided bills. | A randomised check over the demo history, as in P6 |
| P5 | Access: `report.own` sees only their own figures; `report.team` sees everyone (FR-PERF-008, 009). | Permission matrix, including an employee asking for a colleague's id |

### 3.4 Bonuses (Bonus module)

| # | Item | Done when |
|---|---|---|
| B1 | Rule definition and validation: period, basis, formula (a, b or c), tiers in order without gaps, filters (categories, people, roles), minimums. Saved as versioned JSON. | Validation tests for each field and each bad combination |
| B2 | `BonusEngine`, pure PHP with no database: basis values, the three formulas with the SRS rounding (each tier rounded separately), minimums, adjustments, the ₦0 floor and carry-forward. | Unit tests with the E6 examples (₦20,000; ₦10,000 at 60 services; ₦11,000 on ₦600,000), threshold edges (59, 60, 61 services), tier edges, and randomised property tests (never negative, tiers never pay more than the top rate) |
| B3 | `CalculatePeriod`: only a finished period and an active rule; locks the rule, voids that period's Calculated lines with reason "Recalculated" (FR-BON-018), writes new lines with their inputs and saved ratios, and links unconsumed adjustments. Lines are created for everyone with eligible work or adjustments; people who do not meet a minimum are listed with the reason and get no payable line. | §14.9 steps 1 and 5; a test that collected money arriving after the calculation does not change it |
| B4 | `ApproveCalculation`, `VoidCalculation` (reason; releases linked adjustments), `PayCalculation` (full approved amount, once, idempotency key; marks linked adjustments consumed). Segregation of duties: whoever calculated the run cannot approve it; the owner is exempt and flagged. | One feature test per transition and per refusal; a concurrency test with two payments at once (exactly one wins) |
| B5 | A line whose payable amount is ₦0 because of negative adjustments is closed on approval (no money moves), and the remainder is written as a new adjustment for the next period (S2-D05). | Feature test |
| B6 | `AdjustmentWriter`: the ledger writer announces each change (`LedgerChanged`); in the same transaction, every Approved or Paid line whose period and person the change touches is re-run with its stored rule version, the corrected allocations and its saved ratios, and the difference is written as an adjustment. Calculated lines touched by a change are marked "inputs changed" and cannot be approved until recalculated. | §14.21 end to end (June paid, a correction of −₦2,000, adjustment −₦100, used in July); tests for an amendment, a split override, a void, and a change that cancels out (no adjustment) |
| B7 | Audit events: rule created, versioned, deactivated; bonus calculated, approved, voided, paid; adjustment created. The Audit search shows them in plain words. | Feature tests |

### 3.5 Web app

| # | Screen | Who |
|---|---|---|
| W1 | **My performance**: period picker, figures with definitions, by service, solo and collaborative, provisional section. Works on a phone. | Everyone with `report.own` |
| W2 | **My bonuses**: list and breakdown, payout record. | Staff (see Q2) |
| W3 | **Admin › Performance**: team table with totals and the reconciliation line, person detail, CSV. | `report.team` |
| W4 | **Admin › Bonuses › Rules**: list, create, edit (new version), version history, deactivate, Try it. | `bonus.configure` |
| W5 | **Admin › Bonuses › Calculations**: choose rule and period, calculate, review lines, detail with inputs, approve (one or all), void, record payment. | `bonus.calculate`, `bonus.approve`, `bonus.pay` |
| W6 | **Admin › Bonuses › Adjustments**: every adjustment, its origin and where it was used. | `bonus.approve` |
| W7 | Dashboard: staff summary and bonus summary panels (FR-DASH-006, 007). | `dashboard.view` |

### 3.6 Demo data and documentation

| # | Item |
|---|---|
| G1 | Demo rules, calculations and one adjustment as in §2 item 9. |
| G2 | `docs/guides/owner.md` gains "Running a bonus month"; the employee guide gains My performance. |
| G3 | `docs/bonus-rules.md`: each formula in plain words with worked examples, how adjustments work, and what the module does not do (payroll). |
| G4 | Demo steps for P7 in `docs/demo-data.md`; permission rules for bonuses in `docs/permissions.md`. |

## 4. API changes

| Method and path | Purpose | Permission |
|---|---|---|
| GET `performance/mine?from=&to=` | My figures | `report.own` |
| GET `performance/team?from=&to=`, `?format=csv` | Team figures | `report.team` |
| GET `performance/team/{employee}?from=&to=` | One person's detail | `report.team` |
| GET, POST `bonus-rules` | List, create | `bonus.configure` |
| GET, PATCH `bonus-rules/{id}` | Detail with versions; edit (new version) | `bonus.configure` |
| POST `bonus-rules/{id}/deactivate`, `/activate` | Switch a rule off or on | `bonus.configure` |
| POST `bonus-rules/preview` | Try it: result for a sample figure | `bonus.configure` |
| POST `bonus-rules/{id}/calculate` `{period_start}` | Calculate a finished period | `bonus.calculate` |
| GET `bonus-calculations`, `bonus-calculations/{id}` | Review, with inputs | `bonus.calculate` or `bonus.approve` |
| POST `bonus-calculations/{id}/approve`, `/void` | Approve; void with a reason | `bonus.approve` |
| POST `bonus-calculations/{id}/pay` | Record the payout (idempotency key) | `bonus.pay` |
| GET `bonus-adjustments` | Adjustments | `bonus.approve` |
| GET `bonuses/mine` | My bonuses | `report.own` |

New error codes: `PERIOD_NOT_ENDED` (409), `RULE_INACTIVE` (409), `BONUS_INPUTS_CHANGED` (409, recalculate first). Existing codes are reused where they fit (`INVALID_TRANSITION`, `SEGREGATION_OF_DUTIES`, `VALIDATION_FAILED`). The OpenAPI description is re-exported and checked by CI as before.

## 5. Tests and acceptance criteria

### Tests that must pass in CI

- §14.9: 5% of ₦400,000 allocated is ₦20,000, Calculated; approved by the owner; paid; another voided with a reason; recalculating voids Calculated lines and creates new ones while approved and paid lines stay.
- §14.21: a paid June bonus, a correction reducing A's allocation by ₦2,000, an adjustment of −₦100 used in July's calculation.
- E6: all three PRD examples, plus threshold and tier edges, in the engine's unit tests and once end to end.
- Negative carry-forward: a −₦15,000 adjustment against a ₦10,000 bonus pays ₦0 and carries −₦5,000.
- FR-BON-021: money collected after the calculation does not change an approved bonus; a later correction uses the saved ratios.
- FR-PERF-010: allocated equals net service revenue, including an amended past bill (§3.1) and a voided bill; randomised over the demo history.
- §14.24 for bonuses: the calculator cannot approve their own run; the owner can, flagged.
- Employees see only their own performance and bonuses; every new endpoint in the permission matrix; another salon's rules, calculations and figures never show.
- Concurrency: two payments of one bonus, and a calculation racing a correction.
- Browser tests: an employee's My performance; the owner creates the 5% rule, calculates a month, approves and pays one line; a correction then shows as an adjustment on the next month.
- All earlier tests stay green.

### Acceptance criteria (from the roadmap)

- The owner configures "5% of monthly allocated contribution".
- A month's bonuses are calculated and approved, and one is paid.
- A later correction creates a next-period adjustment.
- You sign off on the bonus figures (see Q4 for which month).

## 6. Security review

| Topic | How it is handled |
|---|---|
| Who sees what | Employees see only their own figures and bonuses (FR-PERF-008); ids in the URL are checked against the signed-in person, not trusted. |
| Who decides money | Rules, approval and payment are owner-only by default; supervisors can calculate. The person who calculated cannot approve (owner exempt, flagged). |
| Records that cannot be quietly changed | Rule versions, inputs, payments and adjustments are append-only; a paid bonus is never edited, only adjusted in a later period. |
| Exports | Team CSV uses the P6 formula-injection guard and needs `report.team`. |
| Audit | Every rule change and bonus transition is in the audit log and searchable. |

## 7. Risks and mitigation

| Risk | Mitigation |
|---|---|
| Your real schemes do not fit the three formula types (A-08) | Q1 asks for them now. Anything that does not fit is written up as a change request before I build it, not squeezed in. |
| A rule is switched off while it still has adjustments | They stay listed under Adjustments with the person and amount, and are used if the rule is switched on again. Settling them another way is your decision, recorded outside the system (not payroll). |
| A person leaves with a negative carry-forward | Same as above: visible, never deducted automatically. |
| Performance queries slow on a year of data | The §3.2 index, periods capped at one year, `EXPLAIN` checked on the load seeder, dashboard under 2 seconds. |
| Production data not ready for the demonstration | See Q4: the demonstration runs on the demo history, and the first real bonus month follows go-live. |

## 8. Not in this phase

- Payroll, salaries, deductions, payslips, tax on bonuses (C-11).
- Paying a bonus in instalments (PRD-7.14-4).
- Automatic monthly calculation: calculations run when someone presses Calculate (FR-BON-019).
- Audit hash chain, shared-device PIN mode, 80 mm receipts, Web Push: P8.

## 9. Questions before I start

1. **Your real bonus schemes (A-08).** Please describe how you reward staff today, for example "5% of everything above ₦300,000 a month" or "₦10,000 for 60 services". If you do not have one yet, I recommend starting with **5% of monthly allocated contribution** for stylists, set up during go-live, and adding others later from the Rules screen.
2. **What staff see of their bonuses.** I recommend staff see their own bonuses only once **Approved** or **Paid**, with the breakdown, so a figure you have not checked yet never reaches them. The alternative is showing Calculated figures too, labelled "not yet approved".
3. **Payout methods.** I recommend **cash** or **transfer**, with an optional reference (for example the transfer reference). The alternative is adding POS or "other".
4. **Which month you sign off.** The roadmap planned November's bonuses from production data, but the salon goes live after November. I recommend you sign off P7 on the demo history (and on staging data if the pilot has run), and that the first real bonus cycle is the first full month after go-live, run with me on call. The alternative is to hold P7's sign-off until that month ends.
5. **Positive adjustments when a minimum is missed.** If a correction owes someone ₦500 from October but they miss November's minimum, I recommend the ₦500 is still paid in November, because it is owed for October. The alternative is holding it until they qualify again.

## 10. Definition of Done

- Acceptance criteria in §5 met, with screenshots and test results in the P7 report.
- All CI jobs green, including deployment verification.
- Bonus rules guide, role guide updates and demo steps delivered.
- Release 2 tagged by you (`v1.1.0`) after approval.
- You approve P7 before the P8 plan is written.
