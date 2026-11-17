<?php

namespace App;

/** Payment lifecycle recorded against a service request. */
enum PaymentStatus: string
{
    case PENDING = 'pending';
    case PAID = 'paid';
    case REFUNDED = 'refunded';
}
