<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Restores a nightly backup (P6 hardening, H6; docs/runbooks/restore.md):
 * takes the newest archive (or the one named) from a backup disk, opens it
 * with BACKUP_ARCHIVE_PASSWORD, empties the database, loads the dump with
 * the mysql client, puts the logos back, and prints record counts and the
 * time taken, for the restore drill record.
 *
 * It replaces everything in the database it is pointed at, so it asks for
 * confirmation unless --force is given.
 */
class RestoreBackupCommand extends Command
{
    protected $signature = 'app:restore-backup
        {--disk=backups-local : The backup disk to restore from (backups-local or backups)}
        {--file= : The archive to restore, as listed by --list; the newest when empty}
        {--list : Only list the archives on the disk}
        {--counts : Only print the record counts of the current database (for the drill record)}
        {--force : Do not ask for confirmation}';

    protected $description = 'Restore the database and logos from a nightly backup';

    /** Tables counted before and after, for the drill record. */
    public const COUNTED = ['businesses', 'users', 'customers', 'catalogue_items', 'service_orders', 'invoices', 'payments', 'cashier_closings', 'audit_events'];

    /** MySQL "command denied" (1142) and "access denied to database" (1044). */
    private const ACCESS_DENIED = [1142, 1044];

    public function handle(): int
    {
        $started = microtime(true);

        if ($this->option('counts')) {
            $this->printCounts();

            return self::SUCCESS;
        }

        $disk = Storage::disk((string) $this->option('disk'));
        $archives = collect($disk->allFiles((string) config('backup.backup.name')))->filter(fn (string $path) => str_ends_with($path, '.zip'))->sort()->values();

        if ($this->option('list')) {
            $archives->each(fn (string $path) => $this->line($path.'  '.number_format($disk->size($path) / 1048576, 2).' MB'));

            return self::SUCCESS;
        }

        $chosen = $this->option('file') !== null ? (string) $this->option('file') : $archives->last();

        if (! is_string($chosen) || ! $disk->exists($chosen)) {
            $this->error('No backup archive found on the "'.$this->option('disk').'" disk.');

            return self::FAILURE;
        }

        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (! $this->option('force') && ! $this->confirm("Replace everything in the database \"{$database}\" with {$chosen}?")) {
            return self::FAILURE;
        }

        $work = storage_path('app/restore-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($work);

        try {
            $this->info("Downloading {$chosen}");
            $zipPath = $work.'/backup.zip';
            $stream = $disk->readStream($chosen);
            file_put_contents($zipPath, $stream);
            is_resource($stream) && fclose($stream);

            $this->info('Opening the archive');
            $zip = new ZipArchive;

            if ($zip->open($zipPath) !== true) {
                $this->error('The archive could not be opened.');

                return self::FAILURE;
            }

            $password = (string) config('backup.backup.password');

            if ($password !== '') {
                $zip->setPassword($password);
            }

            if (! $zip->extractTo($work.'/files')) {
                $this->error('The archive could not be read. Check BACKUP_ARCHIVE_PASSWORD.');

                return self::FAILURE;
            }

            $zip->close();
            $dump = collect(File::allFiles($work.'/files'))->first(fn ($file) => str_starts_with($file->getRelativePath(), 'db-dumps'));

            if ($dump === null) {
                $this->error('The archive has no database dump.');

                return self::FAILURE;
            }

            $this->info('Emptying the database');

            try {
                $this->call('db:wipe', ['--force' => true]);
            } catch (QueryException $exception) {
                if (! in_array($exception->errorInfo[1] ?? null, self::ACCESS_DENIED, true)) {
                    throw $exception;
                }

                $this->error("The database user \"{$this->username()}\" may not drop tables, so nothing was changed. Give it the DROP privilege for the restore (docs/runbooks/restore.md, step 2), then take it away again.");

                return self::FAILURE;
            }

            $this->info('Loading the database dump');
            $this->load($dump->getPathname());

            $logos = $work.'/files/logos';

            if (File::isDirectory($logos)) {
                File::copyDirectory($logos, storage_path('app/private/logos'));
            }

            $this->printCounts();
            $this->info(sprintf('Restored %s in %.1f seconds. Run "php artisan migrate --force" if this release is newer than the backup.', $chosen, microtime(true) - $started));

            return self::SUCCESS;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * One "table: rows" line per counted table, easy to compare before and after.
     */
    private function printCounts(): void
    {
        foreach (self::COUNTED as $table) {
            $this->line($table.': '.DB::table($table)->count());
        }
    }

    private function username(): string
    {
        return (string) config('database.connections.'.config('database.default').'.username');
    }

    private function load(string $dumpPath): void
    {
        $connection = config('database.connections.'.config('database.default'));
        $binary = rtrim((string) ($connection['dump']['dump_binary_path'] ?? ''), '/');
        $process = new Process(
            [$binary === '' ? 'mysql' : $binary.'/mysql', '--host='.$connection['host'], '--port='.$connection['port'], '--user='.$connection['username'], '--default-character-set=utf8mb4', (string) $connection['database']],
            null,
            ['MYSQL_PWD' => (string) $connection['password']],
            fopen($dumpPath, 'r'),
            900,
        );
        $process->mustRun();
    }
}
