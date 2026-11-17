<?php

namespace App;

/** Discount calculation mode used by promotions and coupons. */
enum DiscountType: string
{
    case PERCENT = 'percent';
    case FIXED = 'fixed';
}
