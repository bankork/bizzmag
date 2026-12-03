# Bonus rules

How the bonus module works, in plain words, for the owner and supervisors. The rules are set up in **Admin › Bonuses › Rules**; this page explains what each choice does. Requirements: SRS v1.2 §4.18, §7.6.7; PRD 1.4 §7.14.

The bonus module works out bonuses from billed work and keeps a record of who approved and paid them. **It is not payroll**: it holds no salaries, deductions, tax or bank details.

## The figures a rule can use

| Basis | What it is |
|---|---|
| **Allocated contribution** | Each person's share of what was billed for the services they did, after discounts and before tax. A ₦20,000 braid done by three people with an equal split gives ₦6,666.66 to the one who recorded it and ₦6,666.67 to each of the other two. Across everyone it adds up exactly to the service revenue of the period. |
| **Collected contribution** | Allocated contribution, counted only for the part of each bill that had been paid **when the bonus was calculated**. Money collected on that bill afterwards does not change a bonus already calculated. |
| **Number of services** | Each service a person worked on counts 1, also when colleagues worked on it with them. |

Work counts on the day its bill was first finalised, the same day the revenue report uses. Work on a visit not billed yet does not count (it shows as "provisional" on the performance screens).

## Period

- **Weekly**: Monday to Sunday.
- **Monthly**: the calendar month.

A period can be calculated only once it has ended.

## Formulas

| Formula | Example | Result |
|---|---|---|
| A percentage | 5% of monthly allocated contribution | ₦400,000 gives ₦20,000 |
| A fixed amount per service (number of services only) | ₦500 for each service | 42 services give ₦21,000 |
| A fixed amount once a target is reached | ₦10,000 for 60 or more services in a month | 59 services give ₦0; 60 give ₦10,000 |
| Tiers (money only) | 0% up to ₦300,000, 3% from ₦300,000 to ₦500,000, 5% above | ₦600,000 gives ₦6,000 + ₦5,000 = ₦11,000 |

With tiers, each rate applies only to the part of the figure inside its tier. Each tier is rounded to the kobo on its own, then added up.

## Who and what counts

- **Service categories**: only services in these categories count. Empty means every category.
- **Roles** and **people**: only these people get the bonus. Empty means everyone. When both are set, a person must match both. Roles are the person's roles at the time of the calculation.
- **Minimums** (optional): for example "at least 40 services" and "at least ₦250,000 allocated". All must be met, within what the rule counts; if one is missed, the rule pays nothing that period. The calculation lists who missed and why.

**Try it** in the rule editor shows what a rule pays for a sample figure before you save it.

## From calculation to payout

1. **Calculate** (owner or supervisor): pick the rule and a finished period. Each person gets a bonus line, **Waiting for approval**. The line keeps the rule version, the figures and every bill it used, with the share of each bill paid at that moment.
2. **Approve** (owner): one line or the whole period. Whoever calculated a period cannot approve it; the owner may, and the record flags it.
3. **Record payment** (owner): date, cash or transfer, optional reference. A bonus is paid once, for the full approved amount.
4. **Void** (owner), with a reason: a line waiting for approval, or approved and not paid.

Calculating a period again replaces the lines still waiting for approval. Lines already approved or paid stay as they are.

## When work changes after a bonus is approved

A paid bonus never changes. If work in its period is corrected later (a split changed, a bill corrected or voided), the system works the period out again with the version of the rule that was used and the share of each bill that was paid at the original calculation. The difference is recorded as an **adjustment** and added to the next calculation of that rule for that person.

Example: Ada's June bonus of 5% is paid. In July a supervisor changes the split on one of her June services so that her share falls by ₦2,000. An adjustment of -₦100 is recorded, and her July bonus is ₦100 lower.

If adjustments would make a bonus negative, nothing is paid and the rest carries forward to the following period. An adjustment that is owed to someone (a plus) is paid with their next bonus even if they miss that period's minimum.

If the period was calculated but not yet approved when the work changed, the screen says so and the period must be calculated again before anyone can approve it.

Adjustments of a rule that has been switched off, or of someone who has left, stay listed under **Adjustments**. The system never takes them off anything outside the bonus module.

## Starting out

At go-live the salon starts with one rule: **5% of monthly allocated contribution for stylists** (plan P7, Q1). Other rules are added from the Rules screen when you decide on them. The first real bonus month is the first full month after go-live.
