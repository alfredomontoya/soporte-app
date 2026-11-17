<?php

namespace App\Policies;

use App\Models\BackupRecord;
use App\Models\User;

/** Backup creation, download and restore are administrator-only operations. */
class BackupRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage backups');
    }

    public function view(User $user, BackupRecord $backupRecord): bool
    {
        return $user->can('manage backups');
    }

    public function create(User $user): bool
    {
        return $user->can('manage backups');
    }

    public function download(User $user, BackupRecord $backupRecord): bool
    {
        return $user->can('manage backups');
    }

    public function restore(User $user, BackupRecord $backupRecord): bool
    {
        return $user->can('restore backups')
            && $backupRecord->status === 'completed';
    }

    public function delete(User $user, BackupRecord $backupRecord): bool
    {
        return $user->can('manage backups');
    }
}
