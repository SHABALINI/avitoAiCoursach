<?php

declare(strict_types=1);

namespace App\Enum;

enum UserRank: string
{
    case SALAGA = 'salaga';
    case TEMSCHIK = 'temschik';
    case MAMKIN_PEREKUP = 'mamkin_perekup';
    case BARYGA = 'baryga';
    case SPECULYANT = 'speculyant';
    case AKULA_RYNKA = 'akula_rynka';
    case BAZARNY_KOROL = 'bazarny_korol';

    public function label(): string
    {
        return match ($this) {
            self::SALAGA => 'Салага',
            self::TEMSCHIK => 'Темщик',
            self::MAMKIN_PEREKUP => 'Мамкин перекуп',
            self::BARYGA => 'Барыга',
            self::SPECULYANT => 'Спекулянт',
            self::AKULA_RYNKA => 'Акула рынка',
            self::BAZARNY_KOROL => 'Базарный король',
        };
    }

    public static function fromLevel(int $level): self
    {
        return match (true) {
            $level >= 36 => self::BAZARNY_KOROL,
            $level >= 26 => self::AKULA_RYNKA,
            $level >= 19 => self::SPECULYANT,
            $level >= 13 => self::BARYGA,
            $level >= 8  => self::MAMKIN_PEREKUP,
            $level >= 4  => self::TEMSCHIK,
            default      => self::SALAGA,
        };
    }

    public function emoji(): string
    {
        return match ($this) {
            self::SALAGA         => '🟢',
            self::TEMSCHIK       => '🔵',
            self::MAMKIN_PEREKUP => '🟣',
            self::BARYGA         => '🟠',
            self::SPECULYANT     => '🔴',
            self::AKULA_RYNKA    => '⚫',
            self::BAZARNY_KOROL  => '👑',
        };
    }

    public function cssClass(): string
    {
        return 'rank-' . $this->value;
    }
}
