<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when a database dump, restore or integrity check cannot complete. */
class BackupException extends RuntimeException {}
