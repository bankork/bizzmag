# Backups

Every night at 02:00 salon time the API backs up the database and the uploaded logo. Each archive is encrypted, kept on the server and copied to an off-site bucket. You get an email only when something is wrong.

| What | Detail |
|---|---|
| Contents | A full database dump (`mysqldump`, one consistent transaction) and `storage/app/private/logos` |
| Encryption | AES-256 zip, password `BACKUP_ARCHIVE_PASSWORD` |
| Where | `backups-local`: `storage/app/backups` on the server, outside the web root. `backups`: an S3-compatible bucket (Backblaze B2 or Cloudflare R2). |
| Kept | Every backup for 7 days, then one a day for 7 more days, one a week for 4 weeks, one a month for 6 months and one a year for a year. At most 5 GB per disk; the oldest go first. |
| Schedule (salon time) | 01:30 clean up old backups, 02:00 back up, 09:00 check that last night's backup exists |
| Alerts | Email to `BACKUP_NOTIFY_EMAIL` when a backup or a clean-up fails, or when the 09:00 check finds no backup younger than a day |
| Size | About 0.6 MB for the 90-day demo salon; expect a few MB a year |

The schedule runs from the same cron job as everything else. Nothing extra is needed on cPanel.

## 1. Create the bucket (once)

Pick one. Both free tiers are far more than this salon needs.

**Backblaze B2**

1. Create an account at backblaze.com, then **Buckets > Create a Bucket**: name `yoursalon-backups`, **Private**, default encryption on. Note the **Endpoint**, for example `s3.eu-central-003.backblazeb2.com`.
2. **Application Keys > Add a New Application Key**: allow access to **this bucket only**, type **Read and Write**. Note the **keyID** and **applicationKey**; the key is shown once.
3. Optional, recommended: in the bucket's **Lifecycle Settings**, keep only the last version of files.

**Cloudflare R2**

1. In the Cloudflare dashboard open **R2 > Create bucket**: name `yoursalon-backups`, location automatic.
2. **R2 > Manage R2 API Tokens > Create API token**: permission **Object Read & Write**, **apply to this bucket only**. Note the **Access Key ID**, **Secret Access Key** and the endpoint `https://<account-id>.r2.cloudflarestorage.com`.

## 2. Fill in `.env`

```dotenv
BACKUP_ENABLED=true
BACKUP_DISKS=backups-local,backups
BACKUP_ARCHIVE_PASSWORD=a-long-random-password
BACKUP_NOTIFY_EMAIL=owner@your-domain

# Backblaze B2
BACKUP_S3_KEY=the-keyID
BACKUP_S3_SECRET=the-applicationKey
BACKUP_S3_REGION=eu-central-003
BACKUP_S3_BUCKET=yoursalon-backups
BACKUP_S3_ENDPOINT=https://s3.eu-central-003.backblazeb2.com

# or Cloudflare R2
# BACKUP_S3_REGION=auto
# BACKUP_S3_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
```

Make the archive password with `openssl rand -base64 24`. **Write it down away from the server** (a password manager, or on paper in the salon safe). Without it no backup can be opened, and if the server is lost, the copy in `.env` is lost with it.

Then:

```bash
php artisan config:cache
php artisan backup:run          # the first backup, now
php artisan backup:list         # both disks show one backup
php artisan app:preflight       # "Backups" passes
```

If `mysqldump` is not found, ask the host for the MySQL client tools, or set `DB_DUMP_BINARY_PATH` to the folder that holds it (on cPanel usually it is on the path already).

## 3. Check it now and then

- `php artisan backup:list` shows the newest backup, its age and the space used, per disk.
- `php artisan app:preflight` warns when the last backup is more than 26 hours old.
- No email means no problem. Test the email once: set `BACKUP_S3_SECRET` to something wrong, `config:cache`, `backup:run`; you should get an email saying the backup to the bucket failed. Put the secret back and `config:cache`.
- Run a restore drill once a quarter: [restore.md](restore.md).

## Troubleshooting

| Problem | Fix |
|---|---|
| "Access denied; you need the PROCESS privilege" | Fixed in the default settings (`--no-tablespaces`). If you set `DB_DUMP_EXTRA_OPTIONS` yourself, include `--no-tablespaces`. |
| `mysqldump: not found` | `DB_DUMP_BINARY_PATH=/usr/bin` (the folder, not the file) |
| "Could not connect" or "Access Denied" from the bucket | Check the endpoint (with `https://`), region and key; the key must be allowed on this bucket |
| Backup takes the site down at 02:00 | It should not: the dump runs in one transaction without locking tables. Tell your developer. |
| Disk full on the server | Lower the 5 GB limit with your developer, or remove `backups-local` from `BACKUP_DISKS` (off-site only) |
