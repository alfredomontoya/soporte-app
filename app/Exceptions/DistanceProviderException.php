<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when the configured distance provider cannot return a real route distance. */
class DistanceProviderException extends RuntimeException {}
