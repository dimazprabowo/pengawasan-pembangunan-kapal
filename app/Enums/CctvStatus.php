<?php

namespace App\Enums;

enum CctvStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Unconfigured = 'unconfigured';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Inactive => 'Nonaktif',
            self::Unconfigured => 'Belum dikonfigurasi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'text-center bg-emerald-100 text-emerald-700 ring-1 ring-emerald-600/20 dark:bg-emerald-900/30 dark:text-emerald-300 dark:ring-emerald-400/20',
            self::Inactive => 'text-center bg-amber-100 text-amber-700 ring-1 ring-amber-600/20 dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-400/20',
            self::Unconfigured => 'text-center bg-gray-100 text-gray-600 ring-1 ring-gray-500/20 dark:bg-gray-700 dark:text-gray-300 dark:ring-gray-400/20',
        };
    }

    public function dotClass(): string
    {
        return match ($this) {
            self::Active => 'bg-emerald-500',
            self::Inactive => 'bg-amber-500',
            self::Unconfigured => 'bg-gray-400',
        };
    }
}
