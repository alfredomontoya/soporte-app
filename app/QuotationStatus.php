<?php

namespace App;

/** Quotation lifecycle. Accepted versions keep their original amounts. */
enum QuotationStatus: string
{
    case DRAFT = 'draft';
    case SENT = 'sent';
    case ACCEPTED = 'accepted';
    case REJECTED = 'rejected';
    case EXPIRED = 'expired';
    case SUPERSEDED = 'superseded';
}
