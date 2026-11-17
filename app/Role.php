<?php

namespace App;

/**
 * Roles recognized by the support system.
 * Permissions are granted to these roles through Spatie Laravel Permission.
 */
enum Role: string
{
    case ADMIN = 'admin';
    case TECHNICIAN = 'technician';
    case CUSTOMER = 'customer';
}
