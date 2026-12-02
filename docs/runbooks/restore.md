# Restoring a backup, and the restore drill

Use this when the database is lost or damaged, and once a quarter as a **drill**, so you know the backups really open and how long a restore takes. Target: the salon working again within **4 hours**.

`php artisan app:restore-backup` takes the newest archive (or the one you name) from the server or the bucket, opens it with `BACKUP_ARCHIVE_PASSWORD`, empties the database it is pointed at, loads the dump, puts the logo back, and prints record counts and the time taken.

> It replaces **everything** in the database named in `.env`. For a drill, always use a separate server or a separate, empty database, never the live one.

## Before you start

- The archive password (from your password manager or the salon safe).
- The bucket settings (`BACKUP_S3_*`), the same as on the live server.
- A server with the **same release** of the API installed ([deploy-cpanel.md](deploy-cpanel.md) Part B, or [deploy-vps.md](deploy-vps.md)). For a drill on cPanel, a second database on the same account is enough, with a copy of the API in another folder and no domain pointed at it.
- The MySQL client (`mysql`) on the server. It comes with `mysqldump`, which the backups already need.

## Steps

Write down the time at each step for the drill record.

1. **Start the clock.** Note the time.
2. **Let the database user drop tables, for the restore only.** The everyday user has no DROP privilege ([production-env.md](production-env.md#database-user)), and the restore needs it.
   - cPanel: **MySQL Databases > Current Databases**, click the user next to the database, tick **DROP**, **Make Changes**.
   - VPS: `GRANT DROP ON salon_live.* TO 'salon'@'localhost';`

   Without it the command stops before changing anything and says so.
3. **Fill in `.env`** on the restore server: the database to restore into (`DB_*`), and the same `BACKUP_ARCHIVE_PASSWORD`, `BACKUP_DISKS` and `BACKUP_S3_*` as the live server. Then `php artisan config:cache`.
4. **See the archives:**

   ```bash
   php artisan app:restore-backup --disk=backups --list
   ```

   Use `--disk=backups-local` when restoring on the original server from its own copy.
5. **Restore the newest one** (or add `--file=bizzmag/2026-12-02-02-00-04.zip` for a particular night):

   ```bash
   php artisan app:restore-backup --disk=backups
   ```

   Type `yes` when it names the database. It prints one line per table, for example `payments: 1655`, and `Restored ... in 4.4 seconds`.
6. **Bring the schema up to date** if the release is newer than the backup, and check:

   ```bash
   php artisan migrate --force
   php artisan config:cache
   php artisan app:preflight
   ```

7. **Compare** with the live server (drill), or with what you know (real restore):
   - The counts from step 5 against `php artisan app:restore-backup --counts` on the live server. Run the drill early in the morning, before the salon opens, so nothing has changed since the 02:00 backup.
   - Three money totals, on both databases:

     ```sql
     SELECT SUM(amount_kobo) FROM payments;
     SELECT SUM(total_kobo) FROM invoice_revisions;
     SELECT SUM(amount_kobo) FROM refunds;
     ```

   - Sign in (drill: with a hosts-file entry or a temporary subdomain), open yesterday's last invoice and print it.
8. **Take DROP away again** (step 2 in reverse: untick **DROP**, or `REVOKE DROP ON salon_live.* FROM 'salon'@'localhost';`).
9. **Stop the clock.** Fill in the drill record below.
10. **Drill only: wipe the drill copy.** Drop the drill database and delete the drill folder. Real salon data must not stay on a test server.

## A real restore

Do steps 2 to 8 on the live server (or on a new server), restoring from the bucket. Then:

- point `api.your-domain` at the new server if it changed, and wait for DNS;
- tell the desk which visits and payments since 02:00 must be entered again from the paper receipts or the POS slips;
- open a line in the [hypercare log](../hypercare-log.md) (or tell your developer) with what happened.

Anything recorded after the last backup is lost. That is at most one day of work, which is why the desk keeps POS slips and transfer alerts until the next morning.

## Drill record

| No. | Date | Where | Backup | Restore time | Counts and totals match | By |
|---|---|---|---|---|---|---|
| 1a | 2026-12-01 | Developer machine, MySQL 8.4, 90-day demo salon | 0.58 MB, 3 s | 5.4 s (7 s with download and checks) | Yes: 9 tables, payments, invoice revisions, refunds, closing lines | Developer |
| 1b | 2026-12-02 | Developer machine, database user without DROP (refused, nothing changed), then with DROP for the restore | 0.58 MB | 4.4 s | Yes: 9 tables | Developer |
| 1c | Every push | **Verify deployment** workflow: cPanel-like and VPS containers, backup to an S3-compatible server (MinIO), database emptied, restored from the bucket | | | Counts compared by the script; first run with the Phase 6 push | CI |
| 1d | | **Your host**, before go-live | | | | Owner |

Repeat once a quarter (add a row) and after any change of host.
