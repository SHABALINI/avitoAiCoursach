<?php

declare(strict_types=1);

namespace App\Enum;

enum ItemTier: string
{
    case FREE = 'free';
    case CHEAP = 'cheap';
    case MID = 'mid';
    case HIGH = 'high';
    case LUXURY = 'luxury';

    public function label(): string
    {
        return match ($this) {
            self::FREE => 'Бесплатно',
            self::CHEAP => 'Бюджет',
            self::MID => 'Средний',
            self::HIGH => 'Высокий',
            self::LUXURY => 'Роскошь',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::FREE => 'badge-free',
            self::CHEAP => 'badge-cheap',
            self::MID => 'badge-mid',
            self::HIGH => 'badge-high',
            self::LUXURY => 'badge-luxury',
        };
    }
}