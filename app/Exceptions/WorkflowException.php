<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when a request, visit or scheduling rule blocks an operation. */
class WorkflowException extends RuntimeException {}
