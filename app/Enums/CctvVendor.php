<?php

namespace App\Enums;

enum CctvVendor: string
{
    case Ezviz = 'ezviz';
    case Hikvision = 'hikvision';

    public function label(): string
    {
        return match ($this) {
            self::Ezviz => 'EZVIZ',
            self::Hikvision => 'Hikvision',
        };
    }

    public function usesCloudAccount(): bool
    {
        return $this === self::Ezviz;
    }
}
