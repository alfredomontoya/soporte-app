<?php

namespace App\Contracts;

use App\Exceptions\BackupException;

/** Replaces the configured database with the contents of a SQL dump. */
interface DatabaseRestorer
{
    /**
     * @throws BackupException
     */
    public function restore(string $sql): void;
}
