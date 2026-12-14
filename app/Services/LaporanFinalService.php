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
     * Kurva-S folder: rata-rata antar kapal per minggu konstruksi, bersumber
     * dari KurvaSService::getChartData — data yang SAMA dengan grafik dashboard
     * & tab Kurva-S laporan mingguan (horizon kontrak + adendum penuh, bukan
     * hanya minggu yang sudah ada laporannya).
     *  - Rencana kontrak: rata-rata; nilai final dibawa setelah kontrak kapal
     *    selesai; seri berhenti setelah kontrak SEMUA kapal selesai.
     *  - Rencana adendum: berpangkal di AKHIR REALISASI pada minggu kontrak
     *    terakhir (pola per kapal: basis adendum = progress real sebelum
     *    adendum), lalu naik sebesar rata-rata kenaikan rencana tiap kapal
     *    (kapal tanpa adendum/kontrak selesai = 0). Titik awalnya selalu
     *    tepat di ujung garis realisasi folder.
     *  - Realisasi: hanya kapal yang sudah mulai melapor; setelah laporan
     *    terakhirnya dibawa nilai terakhir (kenaikan 0); null setelah laporan
     *    terakhir seluruh kapal (tidak diproyeksikan).
     * cumulative_plan = rencana yang berlaku (kontrak, lalu adendum) untuk
     * tabel & deviasi — selaras deviasi dashboard.
     *
     * @return Collection<int, array{minggu_ke: int, week_actual: ?float, cumulative_plan: float, cumulative_actual: ?float, cumulative_deviation: ?float, cumulative_plan_contract: ?float, cumulative_plan_adendum: ?float}>
     */
    public function weeklyProgress(ProyekFolder $folder): Collection
    {
        $kapals = [];
        foreach ($this->dataKapals($folder) as $dk) {
            $chart = $this->kurvaSService->getChartData($dk);
            if (empty($chart['minggu'])) {
                continue;
            }
            $weeks = [];
            foreach ($chart['minggu'] as $i => $week) {
                $weeks[$week] = [
                    'contract' => $chart['rencana'][$i],
                    'adendum' => $chart['rencana_adendum'][$i],
                    'actual' => $chart['aktual'][$i],
                ];
            }
            $actualWeeks = array_keys(array_filter($weeks, fn ($w) => $w['actual'] !== null));
            $kapals[] = [
                'weeks' => $weeks,
                'adendum_from' => $chart['adendum_from'],
                'contract_end' => max(array_keys(array_filter($weeks, fn ($w) => $w['contract'] !== null)) ?: [0]),
                'first_actual' => $actualWeeks ? min($actualWeeks) : null,
                'last_actual' => $actualWeeks ? max($actualWeeks) : null,
            ];
        }

        if ($kapals === []) {
            return collect();
        }

        $maxWeek = max(array_map(fn ($k) => max(array_keys($k['weeks'])), $kapals));
        $contractEnd = max(array_column($kapals, 'contract_end'));
        $lastActual = max(array_map(fn ($k) => $k['last_actual'] ?? 0, $kapals));
        $adendumFroms = array_filter(array_column($kapals, 'adendum_from'));
        $adendumStart = $adendumFroms ? min($adendumFroms) - 1 : null;

        $state = array_fill(0, count($kapals), ['contract' => 0.0, 'adendum' => null, 'actual' => null]);
        $adendumLevel = null;
        $rows = collect();
        for ($week = 1; $week <= $maxWeek; $week++) {
            $contract = $actual = $increment = $planIncrement = [];
            foreach ($kapals as $i => $k) {
                $w = $k['weeks'][$week] ?? null;
                $s = &$state[$i];
                $prevContract = $s['contract'];
                $prevAdendum = $s['adendum'];
                if ($w !== null) {
                    $s['contract'] = $w['contract'] ?? $s['contract'];
                    $s['adendum'] = $w['adendum'] ?? $s['adendum'];
                }
                $contract[] = $s['contract'];

                $started = $k['first_actual'] !== null && $week >= $k['first_actual'];
                if ($started) {
                    $prev = $s['actual'] ?? 0.0;
                    $s['actual'] = $w['actual'] ?? $s['actual'];
                    $actual[] = $s['actual'];
                    $increment[] = $s['actual'] - $prev;
                    // Kenaikan rencana yang berlaku minggu ini (adendum: dari
                    // pangkalnya; kontrak selesai/tanpa adendum: 0).
                    $planIncrement[] = ($k['adendum_from'] !== null && $week >= $k['adendum_from'])
                        ? $s['adendum'] - ($prevAdendum ?? $s['adendum'])
                        : $s['contract'] - $prevContract;
                }
                unset($s);
            }

            $hasActual = $actual !== [] && $week <= $lastActual;
            $act = $hasActual ? round(array_sum($actual) / count($actual), 2) : null;
            $planContract = round(array_sum($contract) / count($contract), 2);

            if ($adendumStart !== null && $week === $adendumStart) {
                // Pangkal adendum = ujung realisasi folder di minggu kontrak terakhir.
                $adendumLevel = $actual !== [] ? array_sum($actual) / count($actual) : 0.0;
            } elseif ($adendumLevel !== null && $planIncrement !== []) {
                $adendumLevel += array_sum($planIncrement) / count($planIncrement);
            }
            $planAdendum = $adendumLevel !== null ? round($adendumLevel, 2) : null;
            $plan = ($adendumStart !== null && $week > $adendumStart) ? $planAdendum : $planContract;

            $rows->push([
                'minggu_ke' => $week,
                'week_actual' => $hasActual ? round(array_sum($increment) / count($increment), 2) : null,
                'cumulative_plan' => $plan,
                'cumulative_actual' => $act,
                'cumulative_deviation' => $act !== null ? round($act - $plan, 2) : null,
                'cumulative_plan_contract' => $week <= $contractEnd ? $planContract : null,
                'cumulative_plan_adendum' => $planAdendum,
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
