# Monitoring

Three things tell you the system is healthy without anybody looking at it: an **uptime check** (is the API answering?), a **heartbeat** (is cron running the scheduler?), and the **backup emails** (did last night's backup happen?). All three work on free plans.

## 1. Uptime check (5 minutes to set up)

Use **UptimeRobot** (uptimerobot.com) or **Better Stack** (betterstack.com, Uptime). Free plans check every 3 to 5 minutes.

Create two HTTP(S) monitors:

| Monitor | Address | Alert when |
|---|---|---|
| API | `https://api.your-domain/up` | Not status 200, or down for 2 checks in a row |
| Web app | `https://app.your-domain/` | Not status 200 |

Send alerts to the owner's email and, if the service offers it, a phone notification. `/up` answers 200 only when the application and its database both work, and 500 otherwise, without showing the error.

## 2. Scheduler heartbeat

The scheduler sends the reminders, the queue (emails and receipts on cPanel), and the nightly backup. If cron stops, nothing breaks at once, which is why it needs watching.

1. Create a heartbeat that expects a ping every **5 minutes**, with **10 minutes** grace: in Better Stack **Heartbeats > Create heartbeat**, or a free check at healthchecks.io (UptimeRobot heartbeats need a paid plan). Copy its address.
2. Put the address in `.env` as `HEARTBEAT_URL=...`, then `php artisan config:cache`.
3. Within 5 minutes the monitor shows **Up**. If cron stops, you get an alert about 15 minutes later.

`php artisan app:preflight` also checks the scheduler ran in the last 5 minutes.

## 3. Backups

No setup beyond [backups.md](backups.md). You get an email when a backup fails, when the clean-up fails, or when the 09:00 check finds nothing from last night.

## 4. Logs

Errors go to `storage/logs/laravel-YYYY-MM-DD.log` (cPanel: `~/apps/bizzmag-api/shared/storage/logs/`), one file a day, kept 14 days. An error page on the API shows a reference that matches a line in the log. Look there first when something fails.

## What to do on an alert

| Alert | First check |
|---|---|
| API down | Open `https://api.your-domain/up`. If the host is down, wait or contact the host. If it shows an error, read the newest log file. |
| Web app down | The host, or a broken upload of the app package: deploy the previous package again. |
| Heartbeat missing | cPanel > Cron Jobs: the line from `infrastructure/cpanel/cron.txt` is there and the PHP path is right. Run it by hand to see the error. |
| Backup failed | The email says why. Usually the bucket key or a full disk ([backups.md](backups.md#troubleshooting)). |

Write every alert that needed action in the [hypercare log](../hypercare-log.md) during the first two weeks.
