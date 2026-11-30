<?php

namespace App\Enums;

enum CctvCredentialStatus: string
{
    case Stored = 'stored';
    case Missing = 'missing';

    public function label(): string
    {
        return $this === self::Stored ? 'Sudah tersimpan' : 'Belum diisi';
    }

    public function badgeClass(): string
    {
        return $this === self::Stored
            ? 'text-center bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'
            : 'text-center bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300';
    }
}
