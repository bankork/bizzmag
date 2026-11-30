# Pilot checklist: two weeks next to MyCantant

The pilot runs on **staging** for two weeks. Every real visit is still billed and paid in MyCantant as usual; the desk also enters it here, and staff record their own work on their phones. At the end we compare the two and decide what to fix before going live (Phase 6).

## Before day 1 (owner)

1. Staging is installed without demo data: `php artisan migrate:fresh --force`, then `php artisan app:install` (your owner account).
2. Fill in the two CSV files from `docs/pilot/` (`prices-template.csv`, `staff-template.csv`) with the real price list and staff, then run on staging:

   ```bash
   php artisan app:pilot --prices=prices.csv --staff=staff.csv
   ```

   It prints each new person's one-time password. They choose their own at first sign-in. Running it again only adds what is new.
3. Set the SMTP details on staging (`MAIL_*` in `.env`) and SPF and DKIM on the domain (see the cPanel runbook, step A5). Send yourself a receipt to check.
4. Choose one **champion per shift**: the person staff ask first, who also writes the day's notes.
5. Run the 20-minute rehearsal in [staff-walkthrough.md](staff-walkthrough.md) with everyone.

## Rules for the two weeks

- **Customers: first name only, as guests.** No phone numbers or surnames on staging. Customer records arrive with the MyCantant import in Phase 6.
- Take payments here exactly as in MyCantant (same amount and method). Do not hand out receipts from staging; customers keep getting MyCantant's.
- Staff record their own work on their phone when they finish, not at the end of the day.
- If something is confusing or wrong, the champion writes it down at once, with the visit reference (for example V-261203-014).

## Every day

| When | Who | What |
|---|---|---|
| Opening | Champion | Everyone can sign in; phones charged; staging opens on the desk computer. |
| Each visit | Desk | Open it here as soon as the customer sits down: guest first name, services, who is doing them. |
| After each service | Stylist | **I did this** on the phone (or **Join** when sharing). |
| Paying | Desk | Finalise the bill here, then record the payment here with the same method as MyCantant. |
| Closing | Desk and champion | Fill in the day's row of the comparison sheet below. |
| Closing | Owner | Check **Admin > Transfers** and **Exceptions**. |

## Comparison sheet (one row per day)

| Date | Visits in MyCantant | Visits here | Total billed in MyCantant | Total billed here | Cash / POS / transfer here | Services nobody recorded | Notes and visit references |
|---|---|---|---|---|---|---|---|
| | | | | | | | |

A difference is not a failure; it is what the pilot is for. Write down the visit references so we can look at each one.

## What comes back to me

At the end of each week, send:

1. the comparison sheet;
2. the champions' notes (what was confusing, what was slow, what was missing);
3. anything staff asked for twice.

I turn them into a short list of fixes, which you approve before Phase 6.

## Pilot log

| Date | Champion | Notes |
|---|---|---|
| | | |
