<?php

namespace App\Contracts;

use App\Exceptions\BackupException;

/** Produces a SQL dump of the configured database connection. */
interface DatabaseDumper
{
    /**
     * Return the raw SQL contents of a new database dump.
     *
     * @throws BackupException
     */
    public function dump(): string;
}
