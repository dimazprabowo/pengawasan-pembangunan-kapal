<?php

namespace App\Services;

use App\Enums\LaporanExternalKategori;
use App\Models\DataKapal;
use App\Models\LaporanBulanan;
use App\Models\LaporanExternal;
use App\Models\LaporanFinal;
use App\Models\LaporanHarian;
use App\Models\LaporanMingguan;
use App\Models\LaporanNc;
use App\Models\Pengujian;
use App\Models\ProjectVendor;
use App\Models\ProyekFolder;
use Illuminate\Support\Collection;

/**
 * Agregasi data seluruh DataKapal dalam satu ProyekFolder untuk
 * Laporan Final — semua sumber bersifat kumulatif (tanpa cutoff)
 * dan Kurva-S dirata-rata antar kapal per minggu konstruksi.
 */
class LaporanFinalService
{
    public function __construct(
        private DataProyekService $proyekService,
        private DrawingRegisterService $drawingService,
        private KurvaSService $kurvaSService,
    ) {}

    /**
     * Record LaporanFinal tunggal milik folder (satu per folder).
     */
    public function resolveFinal(ProyekFolder $folder): LaporanFinal
    {
        return LaporanFinal::firstOrCreate(['proyek_folder_id' => $folder->id]);
    }

    /**
     * Semua data kapal dalam folder (urut nama).
     *
     * @return Collection<int, DataKapal>
     */
    public function dataKapals(ProyekFolder $folder): Collection
    {
        return $folder->dataKapal()->with(['owner', 'galangan'])->orderBy('nama')->get();
    }

    /**
     * NC kumulatif seluruh kapal dalam folder (open di atas, lalu closed).
     *
     * @return Collection<int, LaporanNc>
     */
    public function ncs(ProyekFolder $folder): Collection
    {
        return LaporanNc::with(['laporanHarian:id,tanggal_laporan', 'closedBy:id,name'])
            ->whereIn('data_kapal_id', $this->kapalIds($folder))
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Pengujian kumulatif seluruh kapal (urut tanggal).
     *
     * @return Collection<int, Pengujian>
     */
    public function pengujians(ProyekFolder $folder): Collection
    {
        return $this->dataKapals($folder)
            ->flatMap(fn (DataKapal $dk) => $this->proyekService->getPengujiansUpTo($dk)
                ->each(fn ($u) => $u->setRelation('dataKapal', $dk)))
            ->sortBy(fn ($u) => [$u->tanggal?->format('Y-m-d') ?? '9999', $u->nama_pengujian])
            ->values();
    }

    /**
     * Vendor/sub-contractor kumulatif seluruh kapal, digrouping per
     * lingkup pekerjaan dan dedupe per (lingkup, nama).
     *
     * @return Collection<int, Collection<int, ProjectVendor>>
     */
    public function vendorsGrouped(ProyekFolder $folder): Collection
    {
        return $this->dataKapals($folder)
            ->flatMap(fn (DataKapal $dk) => $this->proyekService->getVendorsUpToBulanGrouped($dk, null)->flatten(1))
            ->unique(fn ($v) => $v->lingkup_id.'|'.strtolower(trim((string) $v->nama)))
            ->groupBy('lingkup_id')
            ->sortKeys();
    }

    /**
     * Status design & approval drawing per kategori — status terkini
     * (revisi terakhir) tiap gambar, diagregasi seluruh kapal.
     *
     * @return Collection<string, int> label status => jumlah gambar
     */
    public function drawingStatusCounts(ProyekFolder $folder): Collection
    {
        return $this->dataKapals($folder)
            ->flatMap(fn (DataKapal $dk) => $this->drawingService->historyUpTo($dk, now())
                ->groupBy('drawing_register_id')->map->last())
            ->groupBy(fn ($revision) => $revision->status->label())
            ->map->count();
    }

    /**
     * Dokumen pendukung ber-kategori Sertifikat di seluruh laporan
     * (harian, mingguan, bulanan) milik kapal-kapal dalam folder.
     *
     * @return Collection<int, LaporanExternal>
     */
    public function sertifikatDocs(ProyekFolder $folder): Collection
    {
        $ids = $this->kapalIds($folder);

        return LaporanExternal::with([
            'laporanHarian.dataKapal:id,nama',
            'laporanMingguan.dataKapal:id,nama',
            'laporanBulanan.dataKapal:id,nama',
        ])
            ->where('kategori', LaporanExternalKategori::Sertifikat)
            ->where(function ($q) use ($ids) {
                $q->whereIn('laporan_harian_id', LaporanHarian::whereIn('data_kapal_id', $ids)->select('id'))
                    ->orWhereIn('laporan_mingguan_id', LaporanMingguan::whereIn('data_kapal_id', $ids)->select('id'))
                    ->orWhereIn('laporan_bulanan_id', LaporanBulanan::whereIn('data_kapal_id', $ids)->select('id'));
            })
            ->orderBy('tanggal_terbit')
            ->orderBy('judul')
            ->get();
    }

    /**
     * Nama kapal pemilik dokumen eksternal (lewat laporan induknya).
     */
    public function externalKapalName(LaporanExternal $external): string
    {
        return $external->laporanHarian?->dataKapal?->nama
            ?? $external->laporanMingguan?->dataKapal?->nama
            ?? $external->laporanBulanan?->dataKapal?->nama
            ?? '-';
    }

    /**
     * Progress kumulatif per minggu konstruksi, dirata-rata antar kapal.
     * Kapal yang minggunya sudah lewat horizon datanya ikut membawa
     * nilai kumulatif terakhir (forward-fill) agar rata-rata folder
     * tetap mewakili posisi akhir kapal tersebut; minggu sebelum
     * data pertamanya tidak dihitung.
     *
     * @return Collection<int, array{minggu_ke: int, week_actual: float, cumulative_plan: float, cumulative_actual: float, cumulative_deviation: float}>
     */
    public function weeklyProgress(ProyekFolder $folder): Collection
    {
        $histories = [];
        $maxWeek = 0;
        foreach ($this->dataKapals($folder) as $dk) {
            $entries = collect($this->kurvaSService->getProgressHistory($dk))
                ->sortBy('minggu_ke')->keyBy('minggu_ke');
            if ($entries->isNotEmpty()) {
                $histories[] = $entries;
                $maxWeek = max($maxWeek, (int) $entries->keys()->max());
            }
        }

        $rows = collect();
        for ($week = 1; $week <= $maxWeek; $week++) {
            $samples = collect();
            foreach ($histories as $entries) {
                $entry = $entries->get($week);
                if (! $entry && $entries->keys()->max() < $week) {
                    // Forward-fill: kapal ini sudah melewati horizon datanya.
                    $entry = $entries->last() + ['week_actual' => 0];
                }
                if ($entry && $week >= $entries->keys()->min()) {
                    $samples->push($entry);
                }
            }
            if ($samples->isEmpty()) {
                continue;
            }
            $plan = round($samples->avg('cumulative_plan'), 2);
            $actual = round($samples->avg('cumulative_actual'), 2);
            // Kolom split kontrak vs adendum (seri terpisah di grafik Word —
            // tidak disambung); null bila tidak ada sampel minggu itu.
            $planContract = $samples->pluck('cumulative_plan_contract')->filter(fn ($v) => $v !== null);
            $planAdendum = $samples->pluck('cumulative_plan_adendum')->filter(fn ($v) => $v !== null);
            $rows->push([
                'minggu_ke' => $week,
                'week_actual' => round($samples->avg('week_actual'), 2),
                'cumulative_plan' => $plan,
                'cumulative_actual' => $actual,
                'cumulative_deviation' => round($actual - $plan, 2),
                'cumulative_plan_contract' => $planContract->isNotEmpty() ? round($planContract->avg(), 2) : null,
                'cumulative_plan_adendum' => $planAdendum->isNotEmpty() ? round($planAdendum->avg(), 2) : null,
            ]);
        }

        return $rows;
    }

    /**
     * Data placeholder narasi kesimpulan BAB 3 (derive dari seluruh kapal).
     *
     * @return array<string, string>
     */
    public function kesimpulanData(ProyekFolder $folder): array
    {
        $kapals = $this->dataKapals($folder);

        $hullNos = $kapals
            ->flatMap(fn (DataKapal $dk) => collect($dk->spesifikasi ?? [])
                ->filter(fn ($row) => preg_match('/hull|lambung/i', (string) ($row['item'] ?? '')))
                ->map(fn ($row) => trim((string) ($row['keterangan'] ?? ''))))
            ->filter()->unique()->values();

        $galangans = $kapals->map(fn (DataKapal $dk) => $dk->galangan)
            ->filter()->unique('id')
            ->map(fn ($g) => trim($g->nama.($g->kota ? ', '.$g->kota : '')));

        return [
            'nama_pekerjaan' => $kapals->map(fn (DataKapal $dk) => $dk->nama_pekerjaan ?: $dk->nama)
                ->filter()->unique()->implode(', ') ?: '-',
            'owner' => $kapals->map(fn (DataKapal $dk) => $dk->owner?->name)
                ->filter()->unique()->implode(', ') ?: '-',
            'jumlah_jenis_kapal' => $kapals->isEmpty()
                ? '-'
                : $kapals->count().' Unit '.$kapals->pluck('nama')->implode(', '),
            'hull_no' => $hullNos->implode(', ') ?: '-',
            'galangan' => $galangans->implode(' dan ') ?: '-',
        ];
    }

    /**
     * @return array<int>
     */
    private function kapalIds(ProyekFolder $folder): array
    {
        return $folder->dataKapal()->pluck('id')->all();
    }
}
