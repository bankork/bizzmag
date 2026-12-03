# Guide for the owner

One page. **Admin** opens on your **Dashboard**. You can do everything a supervisor can, plus the owner-only actions below.

**Finding your way.** The side menu has four headings: **Overview** (Dashboard, Approvals, Review queue), **Money** (Visits, Invoices, Closings, Transfers, Reports), **Team** (Performance, Bonuses, Staff, Roles) and **Salon** (Catalogue, Customers, Settings, Imports, Audit). A number next to a link is how many things wait there. To jump to a visit, a bill or a customer, use the search bar at the top (or press Ctrl K). On a phone, tap the menu button at the top left; the **Admin / Front desk / Staff** switch is at the top of that menu.

## Every morning (10 minutes)

1. **Dashboard**: billed, collected and owed for the period you pick. Billed is dated at the bill, collected at the payment, so the two differ on days with deposits or late payments.
2. **Review queue**: bills finalised with an exception, changed prices, discounts above a limit, removed services, reversals, refunds, late work on removed services, end-of-day shortages and transfers not received. Look at each, then **Mark as reviewed** (with a note if useful). It stays in the reports.
3. **Transfers**: confirm the bank transfers that arrived; mark **Not received** the ones that did not. The visit then owes the money again.
4. **End of day** on the dashboard: closings not yet submitted or approved, and any differences.

## Only you

| Action | Where |
|---|---|
| Staff accounts, roles and discount limits | **Staff**, **Roles** |
| Price list and credit splits | **Catalogue** |
| Salon details, tax, time limits | **Settings** |
| Confirm or reject bank transfers | **Transfers** |
| Void a bill with nothing paid | The invoice |
| Reopen an approved closing, with a reason | **Closings** |
| Import customers or the price list | **Imports** |
| Search every recorded action | **Audit** |
| Bonus rules; approve, void and pay bonuses | **Bonuses** |
| Remove a customer's personal data | The customer |

When you approve or correct something you did yourself, it is allowed for you, and the record flags it.

## Every month

- **Reports** for the month: download the CSVs for your accountant.
- **Running a bonus month** (on or after the 1st):
  1. **Performance**, period **Choose dates** for last month: check each person's figures. The line at the top must say the staff figures add up to the revenue report.
  2. **Bonuses**: Ngozi (or you) picks the rule and last month and presses **Calculate**. Each person gets a line; people below a minimum are listed with the reason.
  3. Open a line with **How** to see the bills it used. **Approve all** when you agree. If Ngozi calculated it, you approve it; if you calculated it yourself, the record flags it.
  4. Pay each person, then **Record payment** with the date, cash or transfer and the reference. A bonus is paid once, in full.
  5. If last month's work is corrected later, the paid bonus does not change: the difference shows under **Adjustments** and is added to (or taken off) the next month's bonus.

  The rules are explained in [bonus-rules.md](../bonus-rules.md). The bonus module is not payroll.
- Check the backup email: you hear from the system only when a backup fails or is missing. Once a quarter, ask your developer for a restore drill ([restore.md](../runbooks/restore.md)).
- Review staff and roles: disable anyone who has left (**Staff > Disable**). They are signed out everywhere at once.

## If something goes wrong

- **Locked out**: wait 15 minutes, or have your developer reset your password on the server ([deploy-cpanel.md](../runbooks/deploy-cpanel.md#if-the-owner-cannot-sign-in)).
- **The desk cannot bill for more than an hour**: follow the rollback steps in the [go-live checklist](../go-live-checklist.md#rollback).

Details: [permissions.md](../permissions.md) lists every rule.
