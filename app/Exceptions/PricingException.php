<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when a quotation cannot be calculated from the supplied data. */
class PricingException extends RuntimeException {}
