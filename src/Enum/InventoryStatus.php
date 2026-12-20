<?php

declare(strict_types=1);

namespace App\Enum;

enum InventoryStatus: string
{
    case IN_STOCK = 'in_stock';
    case SELLING = 'selling';
    case SOLD = 'sold';
}