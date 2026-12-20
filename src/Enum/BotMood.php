<?php

declare(strict_types=1);

namespace App\Enum;

enum BotMood: string
{
    case FRIENDLY = 'friendly';
    case NEUTRAL = 'neutral';
    case ANNOYED = 'annoyed';
    case ANGRY = 'angry';

    public function label(): string
    {
        return match ($this) {
            self::FRIENDLY => 'Дружелюбен',
            self::NEUTRAL => 'Нейтрален',
            self::ANNOYED => 'Раздражён',
            self::ANGRY => 'Злой',
        };
    }

    public static function tryFromSafe(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::NEUTRAL;
    }
}