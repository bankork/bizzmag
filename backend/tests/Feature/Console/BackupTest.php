<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Tests\Feature\Api\V1\ApiTestCase;
use ZipArchive;

/**
 * Nightly backups (P6 hardening, H1): an encrypted archive with the
 * database dump and the logos lands on each backup disk, and cannot be
 * opened without the password. The restore itself is proven by the
 * restore drill in the deployment check (infrastructure/verify).
 */
class BackupTest extends ApiTestCase
{
    public function test_a_backup_is_an_encrypted_archive_with_the_database_and_the_logos(): void
    {
        $binaryPath = (string) config('database.connections.mysql.dump.dump_binary_path');

        if ($binaryPath === '' && (new ExecutableFinder)->find('mysqldump') === null) {
            $this->markTestSkipped('mysqldump is not installed here; set DB_DUMP_BINARY_PATH to run this test.');
        }

        $this->installSalon();
        Storage::fake('backups-local');
        Storage::fake('backups');
        Storage::disk('local')->put('logos/1-test.png', 'logo-bytes');
        config([
            'backup.backup.destination.disks' => ['backups-local', 'backups'],
            'backup.backup.password' => 'correct horse battery staple',
            'backup.backup.source.files.include' => [Storage::disk('local')->path('logos')],
            'backup.backup.source.files.relative_path' => Storage::disk('local')->path(''),
            'backup.notifications.notifications' => [],
        ]);

        $this->app->forgetScopedInstances();

        $this->artisan('backup:run', ['--disable-notifications' => true])->assertSuccessful();

        foreach (['backups-local', 'backups'] as $disk) {
            $archives = Storage::disk($disk)->allFiles(config('backup.backup.name'));
            $this->assertCount(1, $archives, "One archive on {$disk}");
        }

        $path = Storage::disk('backups-local')->path(Storage::disk('backups-local')->allFiles(config('backup.backup.name'))[0]);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $names = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $names[] = (string) $zip->getNameIndex($index);
            $this->assertSame(ZipArchive::EM_AES_256, $zip->statIndex($index)['encryption_method'] ?? null);
        }

        $this->assertContains('logos/1-test.png', $names);
        $dump = collect($names)->first(fn (string $name) => str_starts_with($name, 'db-dumps/'));
        $this->assertNotNull($dump);
        $this->assertFalse($zip->getFromName($dump), 'Unreadable without the password');
        $zip->setPassword('correct horse battery staple');
        $this->assertStringContainsString('CREATE TABLE `cashier_closings`', (string) $zip->getFromName($dump));
        $zip->close();
    }
}
