<?php

namespace App\Console\Backups;

use Spatie\Backup\Notifications\Notifiable;

/**
 * Sends backup alerts to BACKUP_NOTIFY_EMAIL and never fails when it is
 * empty: the failure is still logged and the scheduler heartbeat shows the
 * server is alive.
 */
class BackupNotifiable extends Notifiable
{
    /**
     * @return string|array<int, string>
     */
    public function routeNotificationForMail(): string|array
    {
        $to = config('backup.notifications.mail.to');

        return is_string($to) && $to !== '' ? $to : [];
    }
}
