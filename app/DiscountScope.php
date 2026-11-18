<?php

namespace App;

/** What a promotion or coupon is allowed to discount. */
enum DiscountScope: string
{
    case ALL = 'all';
    case SERVICE = 'service';
    case CATEGORY = 'category';
    case CUSTOMER = 'customer';
}
