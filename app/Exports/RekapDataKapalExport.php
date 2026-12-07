<?php

namespace App\Exports;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RekapDataKapalExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    public function __construct(protected Collection $items) {}

    public function collection(): Collection
    {
        return $this->items;
    }

    public function headings(): array
    {
        return [
            'No',
            'Data Proyek',
            'Owner',
            'Galangan',
            'Laporan Harian',
            'Laporan Mingguan',
            'Progress (%)',
            'Laporan Terakhir',
        ];
    }

    public function map($dataKapal): array
    {
        static $no = 0;
        $no++;

        return [
            $no,
            $dataKapal->nama,
            $dataKapal->owner->name ?? '-',
            $dataKapal->galangan->nama ?? '-',
            $dataKapal->laporan_harian_count,
            $dataKapal->laporan_mingguan_count,
            $dataKapal->progress_aktual !== null ? format_number_id($dataKapal->progress_aktual, 1, true).'%' : '-',
            $dataKapal->laporan_harian_max_tanggal_laporan
                ? Carbon::parse($dataKapal->laporan_harian_max_tanggal_laporan)->format('d/m/Y')
                : 'Belum ada',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '2563EB'],
                ],
            ],
        ];
    }
}
