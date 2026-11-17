<?php

namespace App;

/** Service request lifecycle, independent from conversation and visit states. */
enum RequestStatus: string
{
    case PENDING_REVIEW = 'pending_review';
    case NEEDS_INFORMATION = 'needs_information';
    case QUOTED = 'quoted';
    case AWAITING_CUSTOMER = 'awaiting_customer';
    case CONFIRMED = 'confirmed';
    case SCHEDULED = 'scheduled';
    case IN_PROGRESS = 'in_progress';
    case AWAITING_APPROVAL = 'awaiting_approval';
    case COMPLETED = 'completed';
    case DELIVERED = 'delivered';
    case CANCELLED = 'cancelled';
}
