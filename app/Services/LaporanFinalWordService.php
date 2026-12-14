<?php

namespace App\Services;

use App\Enums\NcStatus;
use App\Models\LaporanFinal;
use App\Models\ProyekFolder;
use App\Services\Concerns\BuildsWordTables;
use Illuminate\Support\Collection;
use PhpOffice\PhpWord\Element\Chart;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;

/**
 * Generate dokumen Word Laporan Final (per ProyekFolder):
 * Cover → Pengesahan → TOC → BAB 1 Pendahuluan → BAB 2 Hasil
 * Pengawasan (agregat seluruh kapal dalam folder) → BAB 3 Penutup.
 * Tabel & grafik dibangun via setComplexBlock; tidak ada lampiran
 * dokumen — dokumen sertifikat dicetak sebagai tabel saja.
 */
class LaporanFinalWordService
{
    use BuildsWordTables;

    private const TEMPLATE_PATH = 'templates/laporan-final/template-laporan-final.docx';

    /** @var Chart[] chart yang part-nya disuntik pasca-saveAs (urutan dokumen) */
    private array $charts = [];

    public function __construct(
        private LaporanFinalService $finalService,
    ) {}

    public function generate(LaporanFinal $laporan): string
    {
        Settings::setOutputEscapingEnabled(true);

        $laporan->loadMissing(['proyekFolder', 'user']);
        $folder = $laporan->proyekFolder;
        $kapals = $folder ? $this->finalService->dataKapals($folder) : collect();

        $processor = new TemplateProcessor($this->resolveTemplate());

        $this->setSingleValues($processor, $laporan, $folder, $kapals);
        $this->fillSpesifikasi($processor, $kapals);
        $this->fillDrawing($processor, $folder);
        $this->fillVendor($processor, $folder);
        $this->fillProgress($processor, $folder);
        $this->fillPengujian($processor, $folder);
        $this->fillNc($processor, $folder);
        $this->fillSertifikat($processor, $folder);

        $files = app(FilePathService::class);
        [$relativePath, $localPath] = $this->saveDocument($processor, $laporan);
        try {
            WordStyleService::hideCoverHeaderFooter($localPath);
            app(WordAttachmentService::class)->normalizePageBreaks($localPath);
            WordStyleService::injectChartParts($localPath, $this->charts);
            $files->commitLocalFile($localPath, $relativePath);
        } catch (\Throwable $e) {
            @unlink($localPath);
            throw $e;
        }

        return $relativePath;
    }

    // ──────────────────────────────────────────────────────────────────
    // TEMPLATE RESOLUTION
    // ──────────────────────────────────────────────────────────────────
    private function resolveTemplate(): string
    {
        $files = app(FilePathService::class);
        if (! $files->exists(self::TEMPLATE_PATH)) {
            throw new \RuntimeException(
                'Template Word laporan final tidak ditemukan di penyimpanan: '.self::TEMPLATE_PATH
                .' (bangun via php build_laporan_final_template.php)'
            );
        }

        return $files->localPath(self::TEMPLATE_PATH);
    }

    // ──────────────────────────────────────────────────────────────────
    // SINGLE VALUES (cover, pengesahan, BAB 1 & narasi kesimpulan BAB 3)
    // Penandatangan & kontrak diambil dari data kapal pertama folder.
    // ──────────────────────────────────────────────────────────────────
    private function setSingleValues(TemplateProcessor $processor, LaporanFinal $laporan, ?ProyekFolder $folder, Collection $kapals): void
    {
        $dk = $kapals->first();
        $kesimpulan = $folder ? $this->finalService->kesimpulanData($folder) : [];

        $processor->setValues([
            'nama_pekerjaan' => $kesimpulan['nama_pekerjaan'] ?? '-',
            'owner' => $kesimpulan['owner'] ?? '-',
            'owner_alamat' => $kapals->map(fn ($k) => $k->owner?->address)->filter()->unique()->implode("\n"),
            'nama_folder' => $folder?->name ?? '-',
            'nomor_kontrak_pengawas' => $kapals->map(fn ($k) => $k->nomor_kontrak_pengawas)
                ->filter()->unique()->implode(', ') ?: '-',
            'jumlah_jenis_kapal' => $kesimpulan['jumlah_jenis_kapal'] ?? '-',
            'hull_no' => $kesimpulan['hull_no'] ?? '-',
            'galangan' => $kesimpulan['galangan'] ?? '-',
            'pihak_galangan' => $kapals->map(fn ($k) => $k->galangan?->nama)
                ->filter()->unique()->implode(' dan ') ?: '-',
            'ttd_kota' => $dk?->galangan?->kota ?? '-',
            'ttd_tanggal' => $this->tanggal(now()),
        ]);

        $ttd1 = $dk?->getPenandatangan(1) ?? [];
        $ttd2 = $dk?->getPenandatangan(2) ?? [];
        $processor->setValues([
            'ttd1_label' => ($ttd1['label'] ?? '') ?: 'Dipersiapkan',
            'ttd1_nama' => ($ttd1['nama'] ?? '') ?: ($laporan->user?->name ?? '-'),
            'ttd1_jabatan' => ($ttd1['jabatan'] ?? '') ?: '',
            'ttd1_instansi' => ($ttd1['instansi'] ?? '') ?: '',
            'ttd2_label' => ($ttd2['label'] ?? '') ?: 'Diketahui',
            'ttd2_nama' => ($ttd2['nama'] ?? '') ?: '-',
            'ttd2_jabatan' => ($ttd2['jabatan'] ?? '') ?: '',
            'ttd2_instansi' => ($ttd2['instansi'] ?? '') ?: '',
        ]);
    }

    // ──────────────────────────────────────────────────────────────────
    // sub-bab 2.1 — SHIP PARTICULAR (seluruh kapal, grup per kapal)
    // ──────────────────────────────────────────────────────────────────
    private function fillSpesifikasi(TemplateProcessor $processor, Collection $kapals): void
    {
        $kapals = $kapals->filter(fn ($dk) => ! empty($dk->spesifikasi));

        if ($kapals->isEmpty()) {
            $processor->setValue('tabel_spesifikasi', 'Spesifikasi kapal belum diisi pada master Data Proyek.');

            return;
        }

        $t = $this->newTable();
        $this->headerRow($t, [800, 3600, 4626], ['No', 'Item', 'Keterangan']);
        foreach ($kapals as $dk) {
            if ($kapals->count() > 1) {
                $this->groupTitleRow($t, 3, $dk->nama);
            }
            foreach (collect($dk->spesifikasi)->values() as $i => $row) {
                $t->addRow();
                $t->addCell(800, $this->bodyCell())->addText((string) ($i + 1), $this->smallFont(), $this->center());
                $t->addCell(3600, $this->bodyCell())->addText($row['item'] ?? '-', $this->smallFont());
                $t->addCell(4626, $this->bodyCell())->addText($row['keterangan'] ?? '-', $this->smallFont());
            }
        }

        WordStyleService::setComplexBlock($processor, 'tabel_spesifikasi', $t);
    }

    // ──────────────────────────────────────────────────────────────────
    // sub-bab 2.2 — STATUS DESIGN & APPROVAL DRAWING (Kategori | Jumlah)
    // ──────────────────────────────────────────────────────────────────
    private function fillDrawing(TemplateProcessor $processor, ?ProyekFolder $folder): void
    {
        $counts = $folder ? $this->finalService->drawingStatusCounts($folder) : collect();

        if ($counts->isEmpty()) {
            $processor->setValue('tabel_drawing', 'Belum ada riwayat gambar.');

            return;
        }

        $t = $this->newTable();
        $this->headerRow($t, [800, 6226, 2000], ['No', 'Kategori', 'Jumlah']);
        $no = 0;
        foreach ($counts->sortDesc() as $label => $count) {
            $t->addRow();
            $t->addCell(800, $this->bodyCell())->addText((string) (++$no), $this->smallFont(), $this->center());
            $t->addCell(6226, $this->bodyCell())->addText($label, $this->smallFont());
            $t->addCell(2000, $this->bodyCell())->addText((string) $count, $this->smallFont(), $this->center());
        }
        // Baris total
        $t->addRow();
        $t->addCell(7026, ['bgColor' => self::LIGHT, 'valign' => 'center', 'gridSpan' => 2])
            ->addText('TOTAL', ['bold' => true, 'size' => 9, 'color' => self::NAVY]);
        $t->addCell(2000, ['bgColor' => self::LIGHT, 'valign' => 'center'])
            ->addText((string) $counts->sum(), ['bold' => true, 'size' => 9, 'color' => self::NAVY], $this->center());

        WordStyleService::setComplexBlock($processor, 'tabel_drawing', $t);
    }

    // ──────────────────────────────────────────────────────────────────
    // sub-bab 2.3 — DAFTAR SUB-CONTRACTOR / VENDOR (kumulatif)
    // ──────────────────────────────────────────────────────────────────
    private function fillVendor(TemplateProcessor $processor, ?ProyekFolder $folder): void
    {
        $groups = $folder ? $this->finalService->vendorsGrouped($folder) : collect();

        if ($groups->isEmpty()) {
            $processor->setValue('tabel_vendor', 'Belum ada daftar sub-contractor / vendor.');

            return;
        }

        $t = $this->newTable();
        $this->headerRow($t, [800, 8226], ['No', 'Nama Vendor / Sub-Contractor']);

        $no = 0;
        foreach ($groups as $items) {
            $this->groupTitleRow($t, 2, $items->first()->lingkup?->nama ?? 'LAINNYA');

            foreach ($items as $v) {
                $no++;
                $t->addRow();
                $t->addCell(800, $this->bodyCell())->addText((string) $no, $this->smallFont(), $this->center());
                $t->addCell(8226, $this->bodyCell())->addText($v->nama, $this->smallFont());
            }
        }

        WordStyleService::setComplexBlock($processor, 'tabel_vendor', $t);
    }

    // ──────────────────────────────────────────────────────────────────
    // sub-bab 2.4 — REALISASI PROGRESS (kumulatif/minggu rata-rata + Kurva-S)
    // ──────────────────────────────────────────────────────────────────
    private function fillProgress(TemplateProcessor $processor, ?ProyekFolder $folder): void
    {
        $rows = $folder ? $this->finalService->weeklyProgress($folder) : collect();

        if ($rows->isEmpty()) {
            $processor->setValue('tabel_progress_mingguan', 'Belum ada progress mingguan.');
            $processor->setValue('kurva_s_chart', 'Grafik Kurva-S belum tersedia.');

            return;
        }

        $t = $this->newTable();
        $this->headerRow($t, [1426, 2100, 1800, 1900, 1800],
            ['Minggu', 'Progres Fisik Mingguan', 'Rencana (Akum.)', 'Realisasi (Akum.)', 'Deviasi (Akum.)']);
        // Tabel hanya minggu yang sudah ada realisasinya; grafik memakai
        // seluruh horizon (rencana kontrak + adendum) seperti dashboard.
        foreach ($rows->whereNotNull('cumulative_actual') as $e) {
            $t->addRow();
            $t->addCell(1426, $this->bodyCell())->addText('Minggu '.$e['minggu_ke'], $this->smallFont());
            $t->addCell(2100, $this->bodyCell())->addText($this->pct($e['week_actual']), $this->smallFont(), $this->center());
            $t->addCell(1800, $this->bodyCell())->addText($this->pct($e['cumulative_plan']), $this->smallFont(), $this->center());
            $t->addCell(1900, $this->bodyCell())->addText($this->pct($e['cumulative_actual']), $this->smallFont(), $this->center());
            $t->addCell(1800, $this->bodyCell())->addText($this->pct($e['cumulative_deviation'], true), $this->smallFont(), $this->center());
        }
        WordStyleService::setComplexBlock($processor, 'tabel_progress_mingguan', $t);

        // Grafik Kurva-S native Word (editable): Rencana vs Realisasi rata-rata.
        // Warna di-read sebagai warna SERIES oleh injectChartParts (bukan per-titik);
        // label data dimatikan agar 2xN label tidak saling menimpa.
        // null -> '' : writer mengeluarkan <c:v></c:v> (dibuang tidyChartXml
        // jadi gap); passing null memicu deprecation writeRaw() di vendor.
        $series = fn (string $key) => $rows->pluck($key)->map(fn ($v) => $v ?? '')->all();
        $categories = $rows->pluck('minggu_ke')->map(fn ($w) => 'M'.$w)->all();
        $chart = new Chart('line', $categories, $series('cumulative_plan_contract'), [
            'width' => 5731500, // ~ lebar konten A4 (9026 twip)
            'height' => 3600000, // 10 cm
            'colors' => ['3B82F6', 'F59E0B', '10B981'], // Rencana biru, Adendum amber, Realisasi hijau (selaras chart dashboard)
            'showLegend' => true,
            'legendPosition' => 'b',
            'showAxisLabels' => true,
            'gridY' => true,
            'valueAxisTitle' => 'Progress (%)',
            'dataLabelOptions' => [
                'showVal' => false, 'showCatName' => false, 'showLegendKey' => false,
                'showSerName' => false, 'showPercent' => false, 'showLeaderLines' => false,
                'showBubbleSize' => false,
            ],
        ], 'Rencana (%)');
        // Seri rencana adendum = segmen terpisah (berpangkal di minggu kontrak
        // terakhir) — tidak disambung ke garis rencana kontrak.
        if ($rows->pluck('cumulative_plan_adendum')->contains(fn ($v) => $v !== null)) {
            $chart->addSeries($categories, $series('cumulative_plan_adendum'), 'Rencana Adendum (%)');
        }
        $chart->addSeries($categories, $series('cumulative_actual'), 'Realisasi (%)');
        WordStyleService::setComplexBlock($processor, 'kurva_s_chart', $chart);
        $this->charts[] = $chart;
    }

    // ──────────────────────────────────────────────────────────────────
    // sub-bab 2.5 — PENGUJIAN (kumulatif seluruh kapal)
    // ──────────────────────────────────────────────────────────────────
    private function fillPengujian(TemplateProcessor $processor, ?ProyekFolder $folder): void
    {
        $rows = $folder ? $this->finalService->pengujians($folder) : collect();

        if ($rows->isEmpty()) {
            $processor->setValue('tabel_pengujian', 'Belum ada pengujian.');

            return;
        }

        $multi = $rows->pluck('data_kapal_id')->unique()->count() > 1;
        $widths = $multi ? [600, 1500, 2526, 1400, 1600, 1400] : [700, 3326, 1600, 1800, 1600];
        $headers = $multi ? ['No', 'Kapal', 'Nama Pengujian', 'Tanggal', 'Status', 'Hasil'] : ['No', 'Nama Pengujian', 'Tanggal', 'Status', 'Hasil'];

        $t = $this->newTable();
        $this->headerRow($t, $widths, $headers);
        foreach ($rows->values() as $i => $u) {
            $t->addRow();
            $c = 0;
            $t->addCell($widths[$c++], $this->bodyCell())->addText((string) ($i + 1), $this->smallFont(), $this->center());
            if ($multi) {
                $t->addCell($widths[$c++], $this->bodyCell())->addText($u->dataKapal?->nama ?? '-', $this->smallFont());
            }
            $t->addCell($widths[$c++], $this->bodyCell())->addText($u->nama_pengujian, $this->smallFont());
            $t->addCell($widths[$c++], $this->bodyCell())->addText($u->tanggal?->translatedFormat('d M Y') ?? '-', $this->smallFont(), $this->center());
            $t->addCell($widths[$c++], $this->bodyCell())->addText($u->status->label(), $this->smallFont(), $this->center());
            $t->addCell($widths[$c], $this->bodyCell())->addText($u->hasil ?? '-', $this->smallFont(), $this->center());
        }

        WordStyleService::setComplexBlock($processor, 'tabel_pengujian', $t);
    }

    // ──────────────────────────────────────────────────────────────────
    // sub-bab 2.6 — CATATAN & REKOMENDASI (NC kumulatif seluruh kapal)
    // ──────────────────────────────────────────────────────────────────
    private function fillNc(TemplateProcessor $processor, ?ProyekFolder $folder): void
    {
        $ncs = $folder ? $this->finalService->ncs($folder) : collect();

        if ($ncs->isEmpty()) {
            $processor->setValue('tabel_nc', 'Tidak ada problem / NC.');

            return;
        }

        $t = $this->newTable();
        $this->headerRow($t, [500, 1100, 1000, 1200, 1726, 1500, 900, 1100],
            ['No', 'Kapal', 'Nomor', 'Tanggal', 'Catatan', 'Rekomendasi', 'PIC', 'Status']);
        foreach ($ncs->values() as $i => $nc) {
            $t->addRow();
            $t->addCell(500, $this->bodyCell())->addText((string) ($i + 1), $this->smallFont(), $this->center());
            $t->addCell(1100, $this->bodyCell())->addText($nc->dataKapal?->nama ?? '-', $this->smallFont());
            $t->addCell(1000, $this->bodyCell())->addText($nc->nomor ?? '-', $this->smallFont(), $this->center());
            $t->addCell(1200, $this->bodyCell())->addText($nc->laporanHarian?->tanggal_laporan?->translatedFormat('d M Y') ?? '-', $this->smallFont(), $this->center());
            $t->addCell(1726, $this->bodyCell())->addText($nc->kendala ?? '-', $this->smallFont());
            $t->addCell(1500, $this->bodyCell())->addText($nc->tindakan ?? '-', $this->smallFont());
            $t->addCell(900, $this->bodyCell())->addText($nc->pic ?? '-', $this->smallFont(), $this->center());
            $statusCell = $t->addCell(1100, $this->bodyCell());
            $statusCell->addText($nc->status->label(), $this->smallFont(), $this->center());
            if ($nc->status === NcStatus::Closed && $nc->closed_at) {
                $statusCell->addText(
                    $nc->closed_at->translatedFormat('d M Y').($nc->closedBy ? ' · '.$nc->closedBy->name : ''),
                    ['size' => 7],
                    $this->center()
                );
            }
        }

        WordStyleService::setComplexBlock($processor, 'tabel_nc', $t);
    }

    // ──────────────────────────────────────────────────────────────────
    // sub-bab 2.7 — SERTIFIKAT & DOKUMEN (kategori sertifikat, kumulatif)
    // ──────────────────────────────────────────────────────────────────
    private function fillSertifikat(TemplateProcessor $processor, ?ProyekFolder $folder): void
    {
        $docs = $folder ? $this->finalService->sertifikatDocs($folder) : collect();

        if ($docs->isEmpty()) {
            $processor->setValue('tabel_sertifikat', 'Tidak ada sertifikat / dokumen kapal.');

            return;
        }

        $t = $this->newTable();
        $this->headerRow($t, [500, 1400, 2126, 1600, 1200, 1200, 1200],
            ['No', 'Kapal', 'Dokumen', 'Nomor Dokumen', 'Tempat', 'Terbit', 'Berlaku s.d.']);
        foreach ($docs->values() as $i => $e) {
            $t->addRow();
            $t->addCell(500, $this->bodyCell())->addText((string) ($i + 1), $this->smallFont(), $this->center());
            $t->addCell(1400, $this->bodyCell())->addText($this->finalService->externalKapalName($e), $this->smallFont());
            $t->addCell(2126, $this->bodyCell())->addText($e->judul ?? '-', $this->smallFont());
            $t->addCell(1600, $this->bodyCell())->addText($e->nomor_dokumen ?? '-', $this->smallFont(), $this->center());
            $t->addCell(1200, $this->bodyCell())->addText($e->tempat ?? '-', $this->smallFont(), $this->center());
            $t->addCell(1200, $this->bodyCell())->addText($this->tanggal($e->tanggal_terbit, 'd M Y'), $this->smallFont(), $this->center());
            $t->addCell(1200, $this->bodyCell())->addText(
                $e->tanggal_kadaluarsa ? $this->tanggal($e->tanggal_kadaluarsa, 'd M Y') : 'Seumur hidup',
                $this->smallFont(), $this->center());
        }

        WordStyleService::setComplexBlock($processor, 'tabel_sertifikat', $t);
    }

    // ──────────────────────────────────────────────────────────────────
    // SAVE DOCUMENT
    // ──────────────────────────────────────────────────────────────────
    /**
     * @return array{0: string, 1: string} [path relatif di disk, path lokal]
     */
    private function saveDocument(TemplateProcessor $processor, LaporanFinal $laporan): array
    {
        $filename = sprintf(
            'laporan-final-%d-%s.docx',
            $laporan->id,
            now()->format('YmdHis')
        );

        $local = app(FilePathService::class)->tempPath('docx');
        $processor->saveAs($local);

        return ['laporan/word/'.$filename, $local];
    }
}
