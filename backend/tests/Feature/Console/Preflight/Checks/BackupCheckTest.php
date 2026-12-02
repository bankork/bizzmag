<?php

namespace Tests\Feature\Console\Preflight\Checks;

use App\Console\Preflight\Checks\BackupCheck;
use App\Console\Preflight\CheckStatus;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class BackupCheckTest extends TestCase
{
    private function enable(array $overrides = []): void
    {
        config(array_merge([
            'bizzmag.backups.enabled' => true,
            'backup.backup.password' => 'a long archive password',
            'backup.backup.destination.disks' => ['backups-local', 'backups'],
            'filesystems.disks.backups.bucket' => 'salon-backups',
            'filesystems.disks.backups.key' => 'key',
            'filesystems.disks.backups.endpoint' => 'https://s3.eu-central-003.backblazeb2.com',
            'database.connections.mysql.dump.dump_binary_path' => dirname((string) (new ExecutableFinder)->find('mysqldump', '/usr/bin/mysqldump')),
        ], $overrides));
    }

    public function test_switched_off_backups_fail_in_production_and_warn_elsewhere(): void
    {
        config(['bizzmag.backups.enabled' => false]);
        $this->assertSame(CheckStatus::Warn, $this->app->make(BackupCheck::class)->run()[0]->status);

        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame(CheckStatus::Fail, $this->app->make(BackupCheck::class)->run()[0]->status);
    }

    public function test_an_unencrypted_or_server_only_backup_is_flagged(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->enable(['backup.backup.password' => '', 'backup.backup.destination.disks' => ['backups-local']]);

        $results = collect($this->app->make(BackupCheck::class)->run())->mapWithKeys(fn ($result) => [$result->detail => $result->status]);

        $this->assertSame(CheckStatus::Fail, $results['Backups are not encrypted.']);
        $this->assertSame(CheckStatus::Warn, $results['Backups stay on this server only.'], 'a server can be installed before the bucket exists');
    }

    public function test_a_missing_mysqldump_fails(): void
    {
        $this->enable(['database.connections.mysql.dump.dump_binary_path' => '/nowhere']);

        $this->assertStringContainsString('mysqldump was not found', $this->app->make(BackupCheck::class)->run()[0]->detail);
    }

    public function test_passes_with_a_recent_backup_and_warns_on_an_old_one(): void
    {
        Storage::fake('backups-local');
        $this->enable();
        Storage::disk('backups-local')->put(config('backup.backup.name').'/2026-12-01-02-00-00.zip', 'zip');

        $this->assertSame(CheckStatus::Pass, $this->app->make(BackupCheck::class)->run()[0]->status);

        $this->travel(3)->days();
        $this->assertSame(CheckStatus::Warn, $this->app->make(BackupCheck::class)->run()[0]->status);
    }
}
