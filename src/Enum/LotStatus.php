<?php

declare(strict_types=1);

namespace App\Enum;

enum LotStatus: string
{
    case ACTIVE = 'active';
    case BOUGHT = 'bought';
    case ABANDONED = 'abandoned';
}