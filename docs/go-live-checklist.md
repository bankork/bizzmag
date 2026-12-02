# Go-live checklist (Release 1)

From the roadmap's go-live plan (Stage 4 §5.3). Pick the cutover day first, a **Monday or Tuesday** (P6 plan Q5), and write the dates in. **Owner** means you; **Dev** means your developer. Tick each box when it is done; anything not ticked by its day moves the cutover, it is not skipped.

Cutover day (T): ______________

## T−10 days: the production server

| Done | Step | Who | How |
|:-:|---|---|---|
| ☐ | Hosting, domain and both subdomains (`api.`, `app.`) ready, AutoSSL on, Force HTTPS on | Owner | [deploy-cpanel.md](runbooks/deploy-cpanel.md) Part A |
| ☐ | Database user with the limited privileges, not All Privileges | Owner | [production-env.md](runbooks/production-env.md#database-user) |
| ☐ | Release `v1.0.0` installed, `shared/.env` filled in for production | Owner or Dev | [deploy-cpanel.md](runbooks/deploy-cpanel.md) Part B, [production-env.md](runbooks/production-env.md) |
| ☐ | Cron job added; preflight "Scheduler (cron)" passes | Owner | cPanel > Cron Jobs |
| ☐ | Owner account created with `app:install` | Owner | Part B6. Do **not** run `app:demo` or `app:pilot` here. |
| ☐ | Off-site bucket created (Backblaze B2 or Cloudflare R2), `BACKUP_*` filled in, archive password stored away from the server | Owner | [backups.md](runbooks/backups.md) |
| ☐ | First backup run by hand; `backup:list` shows it on both disks | Dev | `php artisan backup:run` |
| ☐ | **Restore drill no. 1 on this host**: the time and results written in the drill record | Dev, Owner watching | [restore.md](runbooks/restore.md) |
| ☐ | Uptime monitors for `api.` and `app.`, heartbeat set in `HEARTBEAT_URL` | Owner | [monitoring.md](runbooks/monitoring.md) |
| ☐ | SPF and DKIM on the domain; a test receipt to Gmail shows both PASS | Owner | [production-env.md](runbooks/production-env.md#https-and-email-on-cpanel) |
| ☐ | `php artisan app:preflight`: no FAIL, and no WARN except "Business installed" before setup | Dev | [preflight.md](runbooks/preflight.md) |
| ☐ | **Security review signed off** | Owner | [security-review-r1.md](security-review-r1.md) |

## T−7 days: the salon's data

| Done | Step | Who | How |
|:-:|---|---|---|
| ☐ | Salon details, receipt and invoice footers (put the bank account for transfers here), and logo | Owner | **Settings > Salon details** |
| ☐ | Tax confirmed (off unless your accountant says otherwise) | Owner | **Settings**, tax section |
| ☐ | Visit, invoice and receipt numbering checked | Owner | **Settings > Numbering** |
| ☐ | Price list imported from the template, then checked line by line against MyCantant | Owner | **Imports** (price list template), then **Catalogue** |
| ☐ | Staff accounts created with the right roles; discount limits checked | Owner | **Staff**, **Roles** |
| ☐ | Customers: imported from the template if you have a list, otherwise created as they visit (P6 plan Q4) | Owner | **Imports** (customer template) |
| ☐ | Time limits checked: unconfirmed transfer alert (2 days), late work window, sign-out times | Owner | **Settings > Time limits** |

## T−5 to T−2 days: training (30 minutes per role)

| Done | Who | Covers | Hand out |
|:-:|---|---|---|
| ☐ | Employees | Sign in on their own phone, add to home screen, **I did this**, **With colleagues**, **Ask for an extra service** | [guides/employee.md](guides/employee.md) |
| ☐ | Cashiers | New visit to receipt, deposits, discounts, end of day | [guides/cashier.md](guides/cashier.md) |
| ☐ | Supervisors | Approvals, corrections, reversals and refunds, Correct bill, Closings | [guides/supervisor.md](guides/supervisor.md) |
| ☐ | Owner | Dashboard, Needs attention, Transfers, Closings, Reports, Imports, Audit | [guides/owner.md](guides/owner.md) |

## T−1 day: readiness check

| Done | Step | Who |
|:-:|---|---|
| ☐ | Every person signs in on the device they will use and changes their one-time password | Everyone |
| ☐ | One **training visit**: each stylist records a service on it; the desk bills it and takes a ₦100 cash payment | Champion |
| ☐ | Training cleaned up: a supervisor reverses the ₦100 payment, the owner voids the bill (nothing paid on it any more); it stays in the audit record as training | Supervisor, Owner |
| ☐ | Cashiers submit their end of day for the training day, the supervisor approves | Cashiers, Supervisor |
| ☐ | Last night's backup is there (`backup:list`) and no monitor is red | Dev |
| ☐ | Developer's phone number on the desk; cutover time agreed | Owner |

## Cutover day

| Done | Step | Who |
|:-:|---|---|
| ☐ | From opening, **every new visit** starts in the new system | Desk |
| ☐ | MyCantant stays **read-only**: history, and visits already started there are finished there | Desk |
| ☐ | Developer on call during opening hours | Dev |
| ☐ | Mid-day check: visits on the board, staff recording, payments recorded | Owner |
| ☐ | Evening: every cashier submits their end of day | Cashiers |
| ☐ | First line in the [hypercare log](hypercare-log.md) | Owner |

## Rollback

**When:** a defect stops billing for **more than 1 hour**.

1. The desk bills and takes payment in **MyCantant** for new customers, and keeps the receipts aside.
2. Staff **keep recording their work** in the new system, so no accountability data is lost.
3. Write it in the hypercare log with the time and what was blocked.
4. The developer fixes and deploys; if the new release is the cause, roll back to the previous one (`deploy-api.sh rollback`, [deploy-cpanel.md](runbooks/deploy-cpanel.md#rolling-back)).
5. The desk returns to the new system. Visits billed in MyCantant meanwhile stay there; nobody enters them twice.

If the server or the database is lost: [restore.md](runbooks/restore.md#a-real-restore).

## Hypercare: the first two weeks

- Every day: the dashboard's Needs attention, closings, and anything in the log file ([monitoring.md](runbooks/monitoring.md#4-logs)).
- Defects are looked at within 1 business day; Critical ones are fixed the same day.
- A short weekly review with the developer.

**Hypercare ends** when all three are true:

- ☐ 10 business days in a row with no Critical or High defect;
- ☐ every closing in that time submitted and approved;
- ☐ you confirm, and release `v1.0.0` stays the production release (tag it on GitHub if not done).
