<?php

namespace App\Console\Preflight\Checks;

use App\Console\Preflight\CheckResult;
use App\Console\Preflight\PreflightCheck;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;

/**
 * Nightly backups (P6 hardening): switched on, encrypted, copied off the
 * server, mysqldump available, and last night's archive present. In
 * production a missing piece fails, except the off-site copy, which warns
 * until the bucket is set up; elsewhere everything warns.
 */
final class BackupCheck implements PreflightCheck
{
    private const NAME = 'Backups';

    public function run(): array
    {
        $production = app()->isProduction();
        $problem = fn (string $detail, string $fix) => $production ? CheckResult::fail(self::NAME, $detail, $fix) : CheckResult::warn(self::NAME, $detail, $fix);

        if (! config('bizzmag.backups.enabled')) {
            return [$problem('Nightly backups are switched off.', 'Set BACKUP_ENABLED=true with BACKUP_ARCHIVE_PASSWORD and an off-site bucket (docs/runbooks/backups.md).')];
        }

        $disks = (array) config('backup.backup.destination.disks');
        $results = [];

        if ((string) config('backup.backup.password') === '') {
            $results[] = $problem('Backups are not encrypted.', 'Set BACKUP_ARCHIVE_PASSWORD and keep a copy of it away from the server.');
        }

        if (! in_array('backups', $disks, true)) {
            // A warning even in production, so the server can be installed
            // before the bucket exists; the go-live checklist waits for it.
            $results[] = CheckResult::warn(self::NAME, 'Backups stay on this server only.', 'Add the off-site bucket before go-live: BACKUP_DISKS=backups-local,backups and the BACKUP_S3_* settings.');
        } elseif (blank(config('filesystems.disks.backups.bucket')) || blank(config('filesystems.disks.backups.key')) || blank(config('filesystems.disks.backups.endpoint'))) {
            $results[] = CheckResult::fail(self::NAME, 'The off-site bucket is not fully set.', 'Fill in BACKUP_S3_KEY, BACKUP_S3_SECRET, BACKUP_S3_BUCKET and BACKUP_S3_ENDPOINT.');
        }

        $binaryPath = rtrim((string) config('database.connections.'.config('database.default').'.dump.dump_binary_path'), '/');
        $dump = $binaryPath === '' ? (new ExecutableFinder)->find('mysqldump') : (is_executable($binaryPath.'/mysqldump') ? $binaryPath.'/mysqldump' : null);

        if ($dump === null) {
            $results[] = CheckResult::fail(self::NAME, 'mysqldump was not found, so the database cannot be backed up.', 'Ask the host for the MySQL client tools, or set DB_DUMP_BINARY_PATH to the folder that holds mysqldump.');
        }

        if ($results !== []) {
            return $results;
        }

        return [$this->latest($disks)];
    }

    /**
     * @param  array<int, string>  $disks
     */
    private function latest(array $disks): CheckResult
    {
        if (! in_array('backups-local', $disks, true)) {
            return CheckResult::pass(self::NAME, 'Switched on, encrypted and copied off the server.');
        }

        try {
            $times = array_map(fn (string $path) => Storage::disk('backups-local')->lastModified($path), Storage::disk('backups-local')->allFiles((string) config('backup.backup.name')));
        } catch (Throwable) {
            $times = [];
        }

        if ($times === []) {
            return CheckResult::warn(self::NAME, 'Switched on, encrypted and copied off the server. No backup has run yet.', 'Normal on a new server; the first runs tonight at 02:00. To run one now: php artisan backup:run');
        }

        $hours = (int) floor((now()->getTimestamp() - max($times)) / 3600);

        return $hours <= 26
            ? CheckResult::pass(self::NAME, "Switched on, encrypted and copied off the server. Last backup {$hours} hour(s) ago.")
            : CheckResult::warn(self::NAME, "The last backup is {$hours} hours old.", 'Check cron is running and read storage/logs for backup errors.');
    }
}
