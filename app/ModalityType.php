<?php

namespace App;

/** Service delivery modalities and their pricing behaviour. */
enum ModalityType: string
{
    case BRANCH = 'branch';
    case PICKUP = 'pickup';
    case HOME = 'home';
}
