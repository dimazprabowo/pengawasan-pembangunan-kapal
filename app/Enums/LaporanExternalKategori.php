<?php

namespace App\Enums;

enum LaporanExternalKategori: string
{
    case Galangan = 'galangan';
    case Sertifikat = 'sertifikat';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Galangan => 'Dokumen Galangan',
            self::Sertifikat => 'Sertifikat dan Dokumen Kapal',
            self::Lainnya => 'Lainnya',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Galangan => 'Meliputi RFI/TQ, mill certificate konstruksi dan peralatan kapal, laporan pengujian',
            self::Sertifikat => 'Sertifikat class dan statutory',
            self::Lainnya => 'Dokumen pendukung lain di luar kategori galangan dan sertifikat kapal',
        };
    }

    public function isSertifikat(): bool
    {
        return $this === self::Sertifikat;
    }

    public function badgeClass(): string
    {
        return 'text-center '.match ($this) {
            self::Galangan => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-400',
            self::Sertifikat => 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-400',
            self::Lainnya => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
        };
    }

    public function sortIndex(): int
    {
        return array_search($this, self::cases(), true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(fn (self $case) => [
            'value' => $case->value,
            'label' => $case->label(),
            'sublabel' => $case->hint(),
        ], self::cases());
    }
}
