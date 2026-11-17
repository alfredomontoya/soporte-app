<?php

namespace App;

/** Backup execution outcome recorded in backup_records and backup_logs. */
enum BackupStatus: string
{
    case RUNNING = 'running';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
}
