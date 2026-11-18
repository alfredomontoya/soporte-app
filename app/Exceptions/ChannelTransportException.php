<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when an external channel cannot deliver an outbound message. */
class ChannelTransportException extends RuntimeException {}
