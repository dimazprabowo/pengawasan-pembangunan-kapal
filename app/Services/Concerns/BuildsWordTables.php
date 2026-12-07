<?php

namespace App\Services\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\JcTable;
use PhpOffice\PhpWord\SimpleType\TblWidth;

/**
 * Helper tabel runtime untuk dokumen Word laporan (bulanan & final):
 * tabel fixed-layout lebar penuh, header navy, font kecil.
 */
trait BuildsWordTables
{
    private const NAVY = '1F3864';

    private const LIGHT = 'D9E2F3';

    private const BORDER = '8EAADB';

    private const CONTENT_WIDTH = 9026;

    private function newTable(bool $bordered = true): Table
    {
        return new Table([
            'borderSize' => $bordered ? 4 : 0,
            'borderColor' => self::BORDER,
            'cellMarginLeft' => 80,
            'cellMarginRight' => 80,
            'cellMarginTop' => 40,
            'cellMarginBottom' => 40,
            'alignment' => JcTable::CENTER,
            'layout' => 'fixed',
            'unit' => TblWidth::TWIP,
            'width' => self::CONTENT_WIDTH,
        ]);
    }

    /** @param  int[]  $widths  @param  string[]  $labels */
    private function headerRow(Table $table, array $widths, array $labels): void
    {
        $table->addRow(null, ['tblHeader' => true]);
        foreach ($widths as $i => $w) {
            $table->addCell($w, ['bgColor' => self::NAVY, 'valign' => 'center'])
                ->addText($labels[$i], $this->headFont(), $this->center());
        }
    }

    /**
     * Baris judul grup yang span seluruh kolom (pola lingkup/kategori
     * pada tabel vendor & material bulanan).
     */
    private function groupTitleRow(Table $table, int $span, string $title): void
    {
        $table->addRow();
        $table->addCell(self::CONTENT_WIDTH, ['bgColor' => self::LIGHT, 'valign' => 'center', 'gridSpan' => $span])
            ->addText(strtoupper($title), ['bold' => true, 'size' => 8, 'color' => self::NAVY]);
    }

    private function headFont(): array
    {
        return ['bold' => true, 'color' => 'FFFFFF', 'size' => 9];
    }

    private function smallFont(): array
    {
        return ['size' => 9];
    }

    private function bodyCell(): array
    {
        return ['valign' => 'center'];
    }

    private function center(): array
    {
        return ['alignment' => Jc::CENTER];
    }

    /**
     * Format "Label (n), Label (n)" dari grouping koleksi per label.
     *
     * @param  callable(mixed): string  $labelOf
     */
    private function countByLabel(Collection $items, callable $labelOf): string
    {
        return $items
            ->groupBy(fn ($item) => $labelOf($item))
            ->map(fn ($group, $label) => $label.' ('.$group->count().')')
            ->implode(', ');
    }

    private function pct(float $value, bool $signed = false): string
    {
        $formatted = format_number_id($value, 2).' %';

        return $signed && $value > 0 ? '+'.$formatted : $formatted;
    }

    private function tanggal(?CarbonInterface $date, string $format = 'd F Y'): string
    {
        return $date ? $date->translatedFormat($format) : '-';
    }
}
