<?php

namespace App\Services;

use App\Enums\ProgressStatus;
use App\Jobs\ProcessKurvaSAdendumFile;
use App\Models\DataKapal;
use App\Models\KurvaSAdendum;
use App\Models\KurvaSAdendumFile;
use App\Models\KurvaSAdendumRencana;
use App\Models\KurvaSAdendumRencanaMingguan;
use App\Models\KurvaSRencana;
use App\Models\KurvaSRencanaMingguan;
use App\Models\KurvaSWorkGroup;
use App\Models\LaporanMingguan;
use App\Models\LaporanMingguanProgress;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class KurvaSService
{
    /**
     * Ambil semua work groups beserta rencana per bulan untuk satu data kapal.
     */
    public function getWorkGroups(DataKapal $dataKapal): Collection
    {
        return KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->with(['kurvaSRencana' => fn ($q) => $q->orderBy('bulan_ke')])
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Simpan semua work groups dan rencana per bulan (replace total).
     * pct_rencana dinyatakan dalam poin persen proyek (bukan % group):
     * total rencana per group tidak boleh melebihi bobot group tersebut.
     * Rencana per minggu: bila sebuah bulan membawa 'weeks' (override
     * mingguan), nilainya disimpan apa adanya; bulan tanpa 'weeks' nantinya
     * memakai bagi-rata bulanan (lihat getWeeklyPlanMap).
     * Format $workGroups:
     * [
     *   ['id' => null, 'nama' => 'Engineering', 'bobot' => '5.00',
     *    'months' => [['bulan_ke' => 1, 'pct_rencana' => '3.00', 'keterangan' => '',
     *                  'weeks' => [['minggu_ke' => 1, 'pct_rencana' => '0.750'], ...]], ...]],
     *   ...
     * ]
     */
    public function saveWorkGroups(DataKapal $dataKapal, array $workGroups): void
    {
        $existingIds = KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->pluck('id')
            ->toArray();

        $savedIds = [];
        $now = now();

        foreach ($workGroups as $sortOrder => $wgData) {
            $id = isset($wgData['id']) && $wgData['id'] ? (int) $wgData['id'] : null;
            $bobot = (float) ($wgData['bobot'] ?? 0);

            if ($id && in_array($id, $existingIds)) {
                $wg = KurvaSWorkGroup::find($id);
            } else {
                $wg = new KurvaSWorkGroup;
            }

            $wg->fill([
                'data_kapal_id' => $dataKapal->id,
                'nama' => trim($wgData['nama'] ?? ''),
                'bobot' => $bobot,
                'sort_order' => $sortOrder,
            ])->save();

            KurvaSRencana::where('work_group_id', $wg->id)->delete();
            KurvaSRencanaMingguan::where('work_group_id', $wg->id)->delete();

            $insert = [];
            $insertMingguan = [];
            foreach ((array) ($wgData['months'] ?? []) as $m) {
                $bulan = (int) ($m['bulan_ke'] ?? 0);
                if ($bulan <= 0) {
                    continue;
                }
                $insert[] = [
                    'work_group_id' => $wg->id,
                    'bulan_ke' => $bulan,
                    'pct_rencana' => max(0, min($bobot, (float) ($m['pct_rencana'] ?? 0))),
                    'keterangan' => $m['keterangan'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                foreach ((array) ($m['weeks'] ?? []) as $w) {
                    $mingguKe = (int) ($w['minggu_ke'] ?? 0);
                    if ($mingguKe <= 0) {
                        continue;
                    }
                    $insertMingguan[] = [
                        'work_group_id' => $wg->id,
                        'minggu_ke' => $mingguKe,
                        'pct_rencana' => max(0, min($bobot, (float) ($w['pct_rencana'] ?? 0))),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (! empty($insert)) {
                KurvaSRencana::insert($insert);
            }
            if (! empty($insertMingguan)) {
                KurvaSRencanaMingguan::insert($insertMingguan);
            }

            $savedIds[] = $wg->id;
        }

        KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->whereNotIn('id', $savedIds)
            ->delete();
    }

    /**
     * Simpan realisasi per work group untuk satu laporan mingguan.
     * pct_realisasi dinyatakan dalam poin persen proyek (kontribusi langsung),
     * di-clamp ke bobot group sebagai batas atas.
     * Format $progressData: [work_group_id => pct_realisasi, ...]
     */
    public function saveProgress(LaporanMingguan $laporan, array $progressData): void
    {
        $bobotMap = KurvaSWorkGroup::whereIn('id', array_keys($progressData))
            ->pluck('bobot', 'id');

        $now = now();
        foreach ($progressData as $workGroupId => $pct) {
            if (! $workGroupId) {
                continue;
            }
            $maxPct = (float) ($bobotMap[$workGroupId] ?? 100);
            LaporanMingguanProgress::updateOrCreate(
                [
                    'laporan_mingguan_id' => $laporan->id,
                    'work_group_id' => (int) $workGroupId,
                ],
                [
                    'pct_realisasi' => max(0, min($maxPct, (float) $pct)),
                    'updated_at' => $now,
                ]
            );
        }
    }

    /**
     * Cek apakah sebuah data kapal sudah memiliki work groups dengan rencana Kurva S.
     */
    public function hasRencana(DataKapal $dataKapal): bool
    {
        return KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)->exists();
    }

    /**
     * Ambil daftar minggu yang tersedia untuk dropdown di laporan mingguan.
     * Minggu diambil dari periode kontrak (label rentang tanggal);
     * tanpa kontrak tidak ada definisi minggu/bulan → daftar kosong.
     * Minggu yang sudah memiliki laporan mingguan akan dikecualikan.
     */
    public function getMingguOptions(DataKapal $dataKapal, ?int $excludeCurrentWeek = null): array
    {
        if (! $dataKapal->hasPelaksanaan()) {
            return [];
        }

        return app(KontrakPeriodeService::class)->getMingguOptions($dataKapal, $excludeCurrentWeek);
    }

    /**
     * Bagi rata sebuah pct bulan ke N minggu: tiap minggu di-TRUNCATE ke 3
     * desimal (bukan dibulatkan), sisa pembagian ditambahkan ke minggu
     * terakhir sehingga total = pct bulan persis.
     *
     * @return array<int, float> nilai per minggu (urut minggu_dari → sampai)
     */
    public function splitToWeeks(float $pct, int $totalMinggu): array
    {
        if ($totalMinggu <= 0) {
            return [];
        }

        $per = $this->truncate3($pct / $totalMinggu);
        $values = array_fill(0, $totalMinggu, $per);
        $values[$totalMinggu - 1] = round($pct - $per * ($totalMinggu - 1), 3);

        return $values;
    }

    /**
     * Potong (bukan bulatkan) angka ke maksimal 3 desimal.
     */
    private function truncate3(float $value): float
    {
        return $value >= 0
            ? floor($value * 1000) / 1000
            : ceil($value * 1000) / 1000;
    }

    /**
     * Rencana per minggu untuk setiap work group. "Mingguan menang":
     * bulan yang memiliki data di kurva_s_rencana_mingguan memakai nilai
     * tersimpan apa adanya; bulan tanpa data mingguan memakai bagi-rata
     * pct bulan (splitToWeeks). Mengikuti pengelompokan bulan
     * KontrakPeriodeService. Kosong bila kontrak belum diatur.
     *
     * @return array<int, array<int, float>> [work_group_id => [minggu_ke => pct]]
     */
    private function getWeeklyPlanMap(DataKapal $dataKapal, ?Collection $workGroups = null): array
    {
        $bulanList = collect(app(KontrakPeriodeService::class)->getBulanList($dataKapal))
            ->keyBy('bulan_ke');
        if ($bulanList->isEmpty()) {
            return [];
        }

        $workGroups ??= KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->get();
        $workGroups->loadMissing(['kurvaSRencana', 'kurvaSRencanaMingguan']);

        $map = [];
        foreach ($workGroups as $wg) {
            $rencanaByBulan = $wg->kurvaSRencana->pluck('pct_rencana', 'bulan_ke');
            $storedByMinggu = $wg->kurvaSRencanaMingguan->pluck('pct_rencana', 'minggu_ke');

            foreach ($bulanList as $bulanKe => $bulan) {
                $weeks = range($bulan['minggu_dari'], $bulan['minggu_sampai']);
                $hasStored = collect($weeks)->contains(fn ($m) => $storedByMinggu->has($m));

                if ($hasStored) {
                    foreach ($weeks as $m) {
                        $map[$wg->id][$m] = round(($map[$wg->id][$m] ?? 0) + (float) ($storedByMinggu[$m] ?? 0), 3);
                    }
                } else {
                    $pct = (float) ($rencanaByBulan[$bulanKe] ?? 0);
                    if ($pct <= 0) {
                        continue;
                    }
                    $split = $this->splitToWeeks($pct, count($weeks));
                    foreach (array_values($weeks) as $i => $m) {
                        $map[$wg->id][$m] = round(($map[$wg->id][$m] ?? 0) + $split[$i], 3);
                    }
                }
            }
        }

        // Rencana adendum: disimpan per BULAN lokal (seperti rencana utama)
        // plus override per MINGGU lokal ("mingguan menang") — bulan dengan
        // baris mingguan tersimpan memakai nilainya apa adanya, sisanya
        // bagi-rata bulanan; semuanya dipetakan ke nomor minggu absolut.
        $kontrakService = app(KontrakPeriodeService::class);
        $adendumMingguDari = collect($kontrakService->getAdendumList($dataKapal))
            ->mapWithKeys(fn ($a) => [$a['adendum']->id => $a['minggu_dari']]);
        foreach ($dataKapal->kurvaSAdendums()->with(['rencana', 'rencanaMingguan'])->get() as $adendum) {
            $dari = $adendumMingguDari[$adendum->id] ?? null;
            if ($dari === null) {
                continue;
            }

            $rencanaByBulan = $adendum->rencana->groupBy('work_group_id')
                ->map(fn ($rows) => $rows->pluck('pct_rencana', 'bulan_ke'));
            $storedByMinggu = $adendum->rencanaMingguan->groupBy('work_group_id')
                ->map(fn ($rows) => $rows->pluck('pct_rencana', 'minggu_ke'));

            foreach ($kontrakService->getAdendumBulanList($adendum) as $bulan) {
                $weeksLokal = range($bulan['minggu_dari'], $bulan['minggu_sampai']);
                $wgIds = $rencanaByBulan->keys()->merge($storedByMinggu->keys())->unique();
                foreach ($wgIds as $wgId) {
                    $byMinggu = $storedByMinggu[$wgId] ?? collect();
                    $hasStored = collect($weeksLokal)->contains(fn ($m) => $byMinggu->has($m));

                    if ($hasStored) {
                        foreach ($weeksLokal as $lokal) {
                            $abs = $dari + $lokal - 1;
                            $map[$wgId][$abs] = round(($map[$wgId][$abs] ?? 0) + (float) ($byMinggu[$lokal] ?? 0), 3);
                        }
                    } else {
                        $pct = (float) (($rencanaByBulan[$wgId] ?? collect())[$bulan['bulan_ke']] ?? 0);
                        if ($pct <= 0) {
                            continue;
                        }
                        $split = $this->splitToWeeks($pct, count($weeksLokal));
                        foreach (array_values($weeksLokal) as $i => $lokal) {
                            $abs = $dari + $lokal - 1;
                            $map[$wgId][$abs] = round(($map[$wgId][$abs] ?? 0) + $split[$i], 3);
                        }
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Ambil data work groups beserta pct_realisasi untuk sebuah laporan (untuk form input).
     * Returns: [['work_group_id' => 1, 'nama' => '...', 'bobot' => 5.0, 'pct_realisasi' => 0.0], ...]
     */
    public function getProgressInputData(LaporanMingguan $laporan): array
    {
        if (! $laporan->data_kapal_id) {
            return [];
        }

        $workGroups = KurvaSWorkGroup::where('data_kapal_id', $laporan->data_kapal_id)
            ->orderBy('sort_order')
            ->get();

        $existing = LaporanMingguanProgress::where('laporan_mingguan_id', $laporan->id)
            ->pluck('pct_realisasi', 'work_group_id');

        return $workGroups->map(fn ($wg) => [
            'work_group_id' => $wg->id,
            'nama' => $wg->nama,
            'bobot' => $wg->bobot,
            'pct_realisasi' => (float) ($existing[$wg->id] ?? 0),
        ])->toArray();
    }

    /**
     * Bangun data lengkap untuk Chart Kurva S.
     *
     * pct_rencana  = kontribusi rencana proyek per minggu (poin %, incremental)
     * pct_realisasi = kontribusi realisasi proyek pada laporan tsb (poin %, incremental)
     *
     * Returns array dengan keys:
     *   labels, rencana (kumulatif proyek), aktual (kumulatif proyek),
     *   has_rencana, has_aktual, total_minggu, total_bobot,
     *   progress_terkini, deviasi, work_groups (for detail table)
     *
     * @param  int|null  $previewMingguKe  Minggu ke- yang sedang di-input (belum tersimpan)
     * @param  array  $previewProgress  [work_group_id => pct_realisasi] dari form (belum tersimpan)
     * @param  int|null  $excludeLaporanId  Laporan yang dikecualikan dari DB (digunakan saat edit)
     */
    public function getChartData(
        DataKapal $dataKapal,
        ?int $previewMingguKe = null,
        array $previewProgress = [],
        ?int $excludeLaporanId = null
    ): array {
        $workGroups = KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->with(['kurvaSRencana' => fn ($q) => $q->orderBy('bulan_ke')])
            ->orderBy('sort_order')
            ->get();

        if ($workGroups->isEmpty()) {
            return [
                'labels' => [],
                'minggu' => [],
                'rencana' => [],
                'rencana_adendum' => [],
                'aktual' => [],
                'has_rencana' => false,
                'has_aktual' => false,
                'total_minggu' => 0,
                'total_bobot' => 0.0,
                'progress_terkini' => null,
                'deviasi' => null,
                'adendum_from' => null,
                'work_groups' => [],
            ];
        }

        $workGroupIds = $workGroups->pluck('id')->toArray();

        // Rencana per minggu diturunkan dari rencana bulanan (dibagi rata)
        $weeklyPlan = $this->getWeeklyPlanMap($dataKapal, $workGroups);

        // Map: minggu_ke -> [work_group_id -> pct_realisasi] (ambil laporan terbaru per minggu)
        $aktualByWeek = $this->getAktualByWeek($dataKapal, $workGroupIds, $excludeLaporanId);

        // Overlay preview data (unsaved form values) for the week being edited/created
        if ($previewMingguKe !== null && ! empty($previewProgress)) {
            $previewMap = [];
            foreach ($workGroupIds as $wgId) {
                if (array_key_exists($wgId, $previewProgress)) {
                    $previewMap[$wgId] = (float) $previewProgress[$wgId];
                }
            }
            if (! empty($previewMap)) {
                $aktualByWeek[$previewMingguKe] = $previewMap;
            }
        }

        // Minggu kurva = seluruh minggu kontrak ∪ minggu adendum ∪ minggu yang sudah ada laporannya
        $kontrak = app(KontrakPeriodeService::class);
        $totalMingguKontrak = $kontrak->getTotalMinggu($dataKapal);
        $adendumMingguDari = $kontrak->getAdendumMingguDari($dataKapal);
        $allWeeks = array_unique(array_merge(
            $totalMingguKontrak > 0 ? range(1, $totalMingguKontrak) : [],
            array_column($kontrak->getAdendumMingguList($dataKapal), 'minggu_ke'),
            array_keys($aktualByWeek)
        ));
        sort($allWeeks);

        if (empty($allWeeks)) {
            return [
                'labels' => [],
                'minggu' => [],
                'rencana' => [],
                'rencana_adendum' => [],
                'aktual' => [],
                'has_rencana' => false,
                'has_aktual' => false,
                'total_minggu' => 0,
                'total_bobot' => round($workGroups->sum('bobot'), 2),
                'progress_terkini' => null,
                'deviasi' => null,
                'adendum_from' => null,
                'work_groups' => $workGroups->map(fn ($wg) => ['id' => $wg->id, 'nama' => $wg->nama, 'bobot' => $wg->bobot])->toArray(),
            ];
        }

        // Plan adendum melanjutkan dari progress REAL di akhir kontrak
        // (adendum menampung sisa pekerjaan, bukan menumpuk di atas rencana
        // kontrak yang sudah 100%) — basis = kumulatif aktual sebelum adendum.
        $adendumBase = 0.0;
        if ($adendumMingguDari !== null) {
            foreach ($aktualByWeek as $week => $map) {
                if ($week < $adendumMingguDari) {
                    $adendumBase += array_sum($map);
                }
            }
        }

        // Build cumulative project plan and project actual per week.
        // Rencana kontrak dan rencana adendum = DUA seri terpisah: garis tidak
        // disambung — seri adendum berpangkal di minggu kontrak terakhir
        // (nilai = progress real sebelum adendum) lalu lanjut ke minggu
        // adendumnya, sehingga kurva tampak "langsung" tanpa garis turun.
        $labels = [];
        $rencanaKum = [];
        $rencanaAdendumKum = [];
        $aktualKum = [];
        $lastAktual = null;
        $cumPlan = 0.0;
        $adendumCum = 0.0;
        $cumAktual = 0.0;

        foreach ($allWeeks as $week) {
            $labels[] = 'Minggu '.$week;

            // Project plan for this week = Σ rencana mingguan (dari bagi rata bulanan)
            $weekPlan = 0.0;
            foreach ($workGroups as $wg) {
                $weekPlan += (float) ($weeklyPlan[$wg->id][$week] ?? 0);
            }

            if ($adendumMingguDari !== null && $week >= $adendumMingguDari) {
                $adendumCum += $weekPlan;
                $rencanaMingguIni = round($adendumBase + $adendumCum, 2);
                $rencanaKum[] = null;
                $rencanaAdendumKum[] = $rencanaMingguIni;
            } else {
                $cumPlan += $weekPlan;
                $rencanaMingguIni = round($cumPlan, 2);
                $rencanaKum[] = $rencanaMingguIni;
                // Pangkal seri adendum di minggu kontrak TERAKHIR — nilai basis
                // progress real, supaya segmen adendum mulai tepat di batasnya.
                $rencanaAdendumKum[] = ($adendumMingguDari !== null && $week === $adendumMingguDari - 1)
                    ? round($adendumBase, 2)
                    : null;
            }

            // Project actual for this week = Σ pct_realisasi[group] (sudah dalam poin % proyek)
            // Cumulative: add to running total
            if (isset($aktualByWeek[$week])) {
                $weekActual = 0.0;
                foreach ($workGroups as $wg) {
                    $pct = $aktualByWeek[$week][$wg->id] ?? null;
                    if ($pct !== null) {
                        $weekActual += (float) $pct;
                    }
                }
                $cumAktual += $weekActual;
                $aktualKum[] = round($cumAktual, 2);
                $lastAktual = ['minggu_ke' => $week, 'kumulatif' => round($cumAktual, 2), 'rencana' => $rencanaMingguIni];
            } else {
                $aktualKum[] = null;
            }
        }

        $deviasi = null;
        if ($lastAktual !== null) {
            $deviasi = round($lastAktual['kumulatif'] - $lastAktual['rencana'], 2);
        }

        return [
            'labels' => $labels,
            'minggu' => array_values($allWeeks),
            'rencana' => $rencanaKum,
            'rencana_adendum' => $rencanaAdendumKum,
            'aktual' => $aktualKum,
            'has_rencana' => true,
            'has_aktual' => ! empty($aktualByWeek),
            'total_minggu' => count($allWeeks),
            'total_bobot' => round($workGroups->sum('bobot'), 2),
            'progress_terkini' => $lastAktual ? $lastAktual['kumulatif'] : null,
            'deviasi' => $deviasi,
            'adendum_from' => $adendumMingguDari,
            'work_groups' => $workGroups->map(fn ($wg) => ['id' => $wg->id, 'nama' => $wg->nama, 'bobot' => $wg->bobot])->toArray(),
        ];
    }

    /**
     * Map minggu_ke → [work_group_id => pct_realisasi] dari laporan terbaru
     * per minggu (bila ada lebih dari satu laporan pada minggu yang sama,
     * yang dibuat belakangan menang — konsisten di seluruh Kurva S).
     *
     * @return array<int, array<int, float>>
     */
    private function getAktualByWeek(DataKapal $dataKapal, array $workGroupIds, ?int $excludeLaporanId = null): array
    {
        $laporanList = LaporanMingguan::where('data_kapal_id', $dataKapal->id)
            ->whereNotNull('minggu_ke')
            ->whereHas('laporanProgress')
            ->when($excludeLaporanId, fn ($q) => $q->where('id', '!=', $excludeLaporanId))
            ->with(['laporanProgress'])
            ->orderBy('minggu_ke')
            ->orderBy('created_at')
            ->get();

        $aktualByWeek = [];
        foreach ($laporanList as $laporan) {
            $week = $laporan->minggu_ke;
            $map = [];
            foreach ($laporan->laporanProgress as $prog) {
                if (in_array($prog->work_group_id, $workGroupIds)) {
                    $map[$prog->work_group_id] = (float) $prog->pct_realisasi;
                }
            }
            if (! empty($map)) {
                $aktualByWeek[$week] = $map;
            }
        }

        return $aktualByWeek;
    }

    /**
     * Data Kurva S periode BULANAN.
     * Rencana bulan diambil langsung dari kurva_s_rencana (pct_rencana memang
     * per bulan — TIDAK dibagi), realisasi bulan = jumlah pct_realisasi
     * minggu-minggu yang masuk bulan tersebut (aturan laporan terbaru per
     * minggu sama dengan getChartData).
     *
     * Return shape sama dengan getChartData (labels/rencana/aktual kumulatif,
     * has_*, total_bobot, progress_terkini, deviasi, work_groups) plus
     * 'unit_label' => 'Bulan' dan 'total_unit' => jumlah bulan kontrak.
     */
    public function getMonthlyChartData(DataKapal $dataKapal): array
    {
        $workGroups = KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->with(['kurvaSRencana' => fn ($q) => $q->orderBy('bulan_ke')])
            ->orderBy('sort_order')
            ->get();

        $empty = [
            'labels' => [],
            'rencana' => [],
            'rencana_adendum' => [],
            'aktual' => [],
            'has_rencana' => false,
            'has_aktual' => false,
            'total_unit' => 0,
            'unit_label' => 'Bulan',
            'total_bobot' => round($workGroups->sum('bobot'), 2),
            'progress_terkini' => null,
            'deviasi' => null,
            'adendum_from' => null,
            'work_groups' => $workGroups->map(fn ($wg) => ['id' => $wg->id, 'nama' => $wg->nama, 'bobot' => $wg->bobot])->toArray(),
        ];

        if ($workGroups->isEmpty()) {
            return $empty;
        }

        $workGroupIds = $workGroups->pluck('id')->toArray();

        $kontrak = app(KontrakPeriodeService::class);
        $bulanList = $kontrak->getGlobalBulanList($dataKapal);
        if (empty($bulanList)) {
            return $empty;
        }
        $mingguBulanMap = $kontrak->getGlobalMingguBulanMap($dataKapal);
        $adendumBulanDari = collect($bulanList)->first(fn ($b) => isset($b['adendum_nomor']))['bulan_ke'] ?? null;

        // Rencana per bulan langsung dari kurva_s_rencana + rencana adendum
        $planByBulan = $this->getMonthlyPlanMap($workGroups, $dataKapal);

        // Realisasi per bulan = Σ realisasi minggu-minggu di dalamnya
        $aktualByWeek = $this->getAktualByWeek($dataKapal, $workGroupIds);
        $aktualByBulan = [];
        foreach ($aktualByWeek as $week => $map) {
            $bulanKe = $mingguBulanMap[$week] ?? null;
            if ($bulanKe === null) {
                continue;
            }
            foreach ($map as $wgId => $pct) {
                $aktualByBulan[$bulanKe][$wgId] = round(($aktualByBulan[$bulanKe][$wgId] ?? 0) + $pct, 4);
            }
        }

        // Plan adendum melanjutkan dari progress REAL sebelum adendum (pola
        // getChartData mingguan): rencana kontrak & adendum = DUA seri
        // terpisah — adendum menampung sisa pekerjaan, bukan menumpuk di
        // atas rencana kontrak yang sudah 100%.
        $adendumBase = 0.0;
        $adendumMingguDari = $kontrak->getAdendumMingguDari($dataKapal);
        if ($adendumMingguDari !== null) {
            foreach ($aktualByWeek as $week => $map) {
                if ($week < $adendumMingguDari) {
                    $adendumBase += array_sum($map);
                }
            }
        }

        $labels = [];
        $rencanaKum = [];
        $rencanaAdendumKum = [];
        $aktualKum = [];
        $lastAktual = null;
        $cumPlan = 0.0;
        $adendumCum = 0.0;
        $cumAktual = 0.0;

        foreach ($bulanList as $bulan) {
            $bulanKe = $bulan['bulan_ke'];
            $labels[] = 'Bulan '.$bulanKe;

            $monthPlan = 0.0;
            foreach ($workGroups as $wg) {
                $monthPlan += (float) ($planByBulan[$bulanKe][$wg->id] ?? 0);
            }

            if (isset($bulan['adendum_nomor'])) {
                $adendumCum += $monthPlan;
                $rencanaBulanIni = round($adendumBase + $adendumCum, 2);
                $rencanaKum[] = null;
                $rencanaAdendumKum[] = $rencanaBulanIni;
            } else {
                $cumPlan += $monthPlan;
                $rencanaBulanIni = round($cumPlan, 2);
                $rencanaKum[] = $rencanaBulanIni;
                // Pangkal seri adendum di bulan kontrak TERAKHIR — nilai
                // basis progress real, supaya segmen adendum mulai tepat
                // di batasnya.
                $rencanaAdendumKum[] = ($adendumBulanDari !== null && $bulanKe === $adendumBulanDari - 1)
                    ? round($adendumBase, 2)
                    : null;
            }

            if (isset($aktualByBulan[$bulanKe])) {
                $monthActual = 0.0;
                foreach ($workGroups as $wg) {
                    $monthActual += (float) ($aktualByBulan[$bulanKe][$wg->id] ?? 0);
                }
                $cumAktual += $monthActual;
                $aktualKum[] = round($cumAktual, 2);
                $lastAktual = ['bulan_ke' => $bulanKe, 'kumulatif' => round($cumAktual, 2), 'rencana' => $rencanaBulanIni];
            } else {
                $aktualKum[] = null;
            }
        }

        $deviasi = $lastAktual !== null
            ? round($lastAktual['kumulatif'] - $lastAktual['rencana'], 2)
            : null;

        return [
            'labels' => $labels,
            'rencana' => $rencanaKum,
            'rencana_adendum' => $rencanaAdendumKum,
            'aktual' => $aktualKum,
            'has_rencana' => true,
            'has_aktual' => ! empty($aktualByBulan),
            'total_unit' => count($bulanList),
            'unit_label' => 'Bulan',
            'total_bobot' => round($workGroups->sum('bobot'), 2),
            'progress_terkini' => $lastAktual ? $lastAktual['kumulatif'] : null,
            'deviasi' => $deviasi,
            'adendum_from' => $adendumBulanDari,
            'work_groups' => $workGroups->map(fn ($wg) => ['id' => $wg->id, 'nama' => $wg->nama, 'bobot' => $wg->bobot])->toArray(),
        ];
    }

    /**
     * Map bulan_ke → [work_group_id => pct_rencana] langsung dari
     * kurva_s_rencana (nilai memang per bulan — tidak dibagi).
     *
     * @return array<int, array<int, float>>
     */
    private function getMonthlyPlanMap(Collection $workGroups, ?DataKapal $dataKapal = null): array
    {
        $map = [];
        foreach ($workGroups as $wg) {
            foreach ($wg->kurvaSRencana as $r) {
                $map[$r->bulan_ke][$wg->id] = round(($map[$r->bulan_ke][$wg->id] ?? 0) + (float) $r->pct_rencana, 4);
            }
        }

        if ($dataKapal !== null) {
            // Rencana adendum (bulan LOKAL) → digabung ke bulan_ke GLOBAL yang
            // melanjutkan nomor bulan kontrak (lihat getGlobalBulanList).
            $globalByLocal = collect(app(KontrakPeriodeService::class)->getGlobalBulanList($dataKapal))
                ->whereNotNull('adendum_id')
                ->mapWithKeys(fn ($b) => [$b['adendum_id'].'-'.$b['bulan_lokal'] => $b['bulan_ke']])
                ->all();
            if ($globalByLocal !== []) {
                foreach ($dataKapal->kurvaSAdendums->loadMissing('rencana') as $adendum) {
                    foreach ($adendum->rencana as $r) {
                        $bulanKe = $globalByLocal[$adendum->id.'-'.$r->bulan_ke] ?? null;
                        if ($bulanKe === null) {
                            continue;
                        }
                        $map[$bulanKe][$r->work_group_id] = round(($map[$bulanKe][$r->work_group_id] ?? 0) + (float) $r->pct_rencana, 4);
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Total rencana (Σ pct_rencana semua work group) per bulan_ke dari
     * kurva_s_rencana — untuk kolom "Rencana" tabel exec summary laporan
     * bulanan (termasuk bulan yang belum ada laporannya).
     *
     * @return array<int, float> map bulan_ke → total pct rencana
     */
    public function getMonthlyPlanTotals(DataKapal $dataKapal): array
    {
        $workGroups = KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->with('kurvaSRencana')
            ->get();

        return collect($this->getMonthlyPlanMap($workGroups, $dataKapal))
            ->map(fn ($byWg) => round(array_sum($byWg), 2))
            ->all();
    }

    /**
     * History progress per BULAN untuk seluruh bulan kontrak yang sudah
     * memiliki laporan mingguan berprogress. plans[] = rencana bulan,
     * progress[] = Σ realisasi minggu dalam bulan; kumulatif ditambahkan
     * oleh addCumulativeTotalsToHistory (shape sama dengan getProgressHistory).
     */
    public function getMonthlyProgressHistory(DataKapal $dataKapal): array
    {
        $kontrak = app(KontrakPeriodeService::class);
        $bulanList = collect($kontrak->getGlobalBulanList($dataKapal))->keyBy('bulan_ke');
        if ($bulanList->isEmpty()) {
            return [];
        }

        $workGroups = KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->with(['kurvaSRencana' => fn ($q) => $q->orderBy('bulan_ke')])
            ->orderBy('sort_order')
            ->get();
        $workGroupIds = $workGroups->pluck('id')->toArray();

        $mingguBulanMap = $kontrak->getGlobalMingguBulanMap($dataKapal);
        $planByBulan = $this->getMonthlyPlanMap($workGroups, $dataKapal);

        // Laporan terbaru per minggu → realisasi + referensi tanggal laporan
        $laporanList = LaporanMingguan::where('data_kapal_id', $dataKapal->id)
            ->whereNotNull('minggu_ke')
            ->whereHas('laporanProgress')
            ->with(['laporanProgress'])
            ->orderBy('minggu_ke')
            ->orderBy('created_at')
            ->get();

        $latestByWeek = [];
        foreach ($laporanList as $laporan) {
            $latestByWeek[$laporan->minggu_ke] = $laporan;
        }

        $aktualByBulan = [];
        $lastReportByBulan = [];
        foreach ($latestByWeek as $week => $laporan) {
            $bulanKe = $mingguBulanMap[$week] ?? null;
            if ($bulanKe === null) {
                continue;
            }

            $tanggal = $laporan->tanggal_laporan ?? $laporan->created_at;
            if (! isset($lastReportByBulan[$bulanKe]) || $tanggal->gt($lastReportByBulan[$bulanKe])) {
                $lastReportByBulan[$bulanKe] = $tanggal;
            }

            foreach ($laporan->laporanProgress as $prog) {
                if (! in_array($prog->work_group_id, $workGroupIds)) {
                    continue;
                }
                $aktualByBulan[$bulanKe][$prog->work_group_id] = round(($aktualByBulan[$bulanKe][$prog->work_group_id] ?? 0) + (float) $prog->pct_realisasi, 4);
            }
        }

        // Parity dengan getProgressHistory: hanya bulan yang sudah ada laporannya.
        $history = [];
        foreach ($bulanList as $bulanKe => $bulan) {
            if (! isset($aktualByBulan[$bulanKe])) {
                continue;
            }

            $plans = [];
            foreach ($workGroups as $wg) {
                $plans[$wg->id] = round((float) ($planByBulan[$bulanKe][$wg->id] ?? 0), 2);
            }

            $history[] = [
                'unit_ke' => $bulanKe,
                'bulan_ke' => $bulanKe,
                'adendum_nomor' => $bulan['adendum_nomor'] ?? null,
                'progress' => $aktualByBulan[$bulanKe],
                'plans' => $plans,
                'created_at' => $lastReportByBulan[$bulanKe]->format('d M Y'),
                'periode_mulai' => $bulan['mulai']->format('d M Y'),
                'periode_selesai' => $bulan['selesai']->format('d M Y'),
            ];
        }

        return $this->addCumulativeTotalsToHistory($history, $workGroups);
    }

    /**
     * Ambil history progress per work group untuk semua minggu yang sudah ada laporannya.
     * Returns: [['minggu_ke' => 1, 'progress' => [wg_id => pct_realisasi], 'plans' => [wg_id => pct_rencana], 'created_at' => '...'], ...]
     */
    public function getProgressHistory(DataKapal $dataKapal): array
    {
        $laporanList = LaporanMingguan::where('data_kapal_id', $dataKapal->id)
            ->whereNotNull('minggu_ke')
            ->whereHas('laporanProgress')
            ->with(['laporanProgress'])
            ->orderBy('minggu_ke')
            ->orderBy('created_at')
            ->get();

        // Get all work groups for this data kapal
        $workGroups = KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->with(['kurvaSRencana' => fn ($q) => $q->orderBy('bulan_ke')])
            ->orderBy('sort_order')
            ->get();

        // Plan per minggu diturunkan dari rencana bulanan (dibagi rata ke minggunya)
        $weeklyPlan = $this->getWeeklyPlanMap($dataKapal, $workGroups);

        // Marker adendum per nomor minggu absolut (untuk label "— Adendum N").
        $adendumWeekMap = collect(app(KontrakPeriodeService::class)->getAdendumMingguList($dataKapal))
            ->mapWithKeys(fn ($m) => [$m['minggu_ke'] => $m['adendum_nomor']])
            ->all();

        // Get all weeks from laporan to ensure we have plans for all reported weeks
        $allWeeks = $laporanList->pluck('minggu_ke')->unique()->sort()->values()->toArray();

        // Also get all weeks from rencana to include weeks that might not have laporan yet
        $allRencanaWeeks = collect($weeklyPlan)
            ->flatMap(fn ($weeks) => array_keys($weeks))
            ->unique()
            ->sort()
            ->values()
            ->toArray();

        // Merge weeks from both sources
        $allWeeks = array_unique(array_merge($allWeeks, $allRencanaWeeks));
        sort($allWeeks);

        $planMap = [];
        foreach ($workGroups as $wg) {
            foreach ($allWeeks as $week) {
                // Get plan for this specific week (not cumulative)
                $planMap[$week][$wg->id] = round((float) ($weeklyPlan[$wg->id][$week] ?? 0), 3);
            }
        }

        $history = [];
        foreach ($laporanList as $laporan) {
            $week = $laporan->minggu_ke;
            $progressMap = [];
            foreach ($laporan->laporanProgress as $prog) {
                $progressMap[$prog->work_group_id] = (float) $prog->pct_realisasi;
            }

            // Get plans for this week
            $weekPlans = $planMap[$week] ?? [];

            $history[] = [
                'minggu_ke' => $week,
                'adendum_nomor' => $adendumWeekMap[$week] ?? null,
                'progress' => $progressMap,
                'plans' => $weekPlans,
                'created_at' => $laporan->created_at->format('d M Y'),
                'periode_mulai' => $laporan->periode_mulai?->format('d M Y'),
                'periode_selesai' => $laporan->periode_selesai?->format('d M Y'),
            ];
        }

        // Calculate cumulative totals for each week
        $history = $this->addCumulativeTotalsToHistory(
            $history, $workGroups,
            app(KontrakPeriodeService::class)->getAdendumMingguDari($dataKapal)
        );

        return $history;
    }

    /**
     * Tambahkan total kumulatif ke setiap entry dalam progress history.
     * plans/progress sudah dalam poin persen proyek — dijumlahkan langsung.
     *
     * Rencana kontrak & adendum TIDAK dijumlah jadi satu: entry kontrak
     * menghitung kumulatif kontrak saja (→ bobot total), tiap segmen
     * adendum menghitung kumulatifnya sendiri dengan pangkal = progress
     * real tepat sebelum adendum itu (parity seri rencana_adendum di
     * chart — penjumlahan "mengikuti adendum terakhir"). cumulative_plan
     * memuat seri tampil ini (kontrak di kolom kontrak, adendum
     * berpangkal di kolom adendum) sehingga tidak pernah melewati ~100%;
     * cumulative_plan_contract/_adendum tetap ada untuk kebutuhan grafik.
     * Penanda adendum dibaca dari entry['adendum_nomor']; $adendumMingguDari
     * hanya fallback untuk entry tanpa marker (mis. minggu ter-inject form).
     */
    public function addCumulativeTotalsToHistory(array $history, $workGroups, ?int $adendumMingguDari = null): array
    {
        $workGroupIds = [];
        foreach ($workGroups as $wg) {
            $workGroupIds[] = $wg->id;
        }

        $contractCum = 0.0;
        $cumulativeActual = 0.0;
        $adendumCum = 0.0;
        $adendumBase = null;
        $adendumSegment = null;

        // Track per work group: aktual selalu akumulatif (1 rangkaian);
        // plan per segmen — basis segmen adendum = realisasi grup sebelum
        // segmen itu, sehingga total grup = realisasi pra-adendum
        // terakhir + plan adendum terakhir (≈ bobot).
        $actualCumPerWg = array_fill_keys($workGroupIds, 0.0);
        $planSegPerWg = array_fill_keys($workGroupIds, 0.0);
        $basePerWg = array_fill_keys($workGroupIds, 0.0);

        foreach ($history as $index => &$entry) {
            $isAdendum = ($entry['adendum_nomor'] ?? null) !== null
                || ($adendumMingguDari !== null && ($entry['minggu_ke'] ?? 0) >= $adendumMingguDari);
            $entry['is_adendum'] = $isAdendum;

            // Entry tanpa marker mewarisi segmen adendum yang sedang terbuka.
            $segKey = $isAdendum ? ($entry['adendum_nomor'] ?? $adendumSegment ?? 'x') : null;
            $newAdendumSegment = $isAdendum && $segKey !== $adendumSegment;

            $weekPlan = 0.0;
            $weekActual = 0.0;
            foreach ($workGroupIds as $wgId) {
                $kontribusiPlan = (float) ($entry['plans'][$wgId] ?? 0);
                $kontribusiActual = (float) ($entry['progress'][$wgId] ?? 0);

                $weekPlan += $kontribusiPlan;
                $weekActual += $kontribusiActual;

                if ($newAdendumSegment) {
                    $basePerWg[$wgId] = $actualCumPerWg[$wgId];
                    $planSegPerWg[$wgId] = 0.0;
                }
                $actualCumPerWg[$wgId] += $kontribusiActual;
                $planSegPerWg[$wgId] += $kontribusiPlan;
            }

            $cumulativeActual += $weekActual;

            if ($isAdendum) {
                if ($newAdendumSegment) {
                    $adendumSegment = $segKey;
                    $adendumCum = 0.0;
                    $adendumBase = round($cumulativeActual - $weekActual, 2);
                    // Titik pangkal di entry kontrak terakhir agar seri
                    // adendum grafik tersambung (parity pola lama).
                    if ($index > 0 && ! ($history[$index - 1]['is_adendum'] ?? false)) {
                        $history[$index - 1]['cumulative_plan_adendum'] = $adendumBase;
                    }
                }
                $adendumCum += $weekPlan;
                $entry['cumulative_plan_contract'] = null;
                $entry['cumulative_plan_adendum'] = round($adendumBase + $adendumCum, 2);
            } else {
                $contractCum += $weekPlan;
                $entry['cumulative_plan_contract'] = round($contractCum, 2);
                $entry['cumulative_plan_adendum'] = null;
            }

            $entry['cumulative_plan'] = $entry['cumulative_plan_contract'] ?? $entry['cumulative_plan_adendum'];
            $entry['cumulative_actual'] = round($cumulativeActual, 2);
            $entry['cumulative_deviation'] = round($cumulativeActual - $entry['cumulative_plan'], 2);

            // Also add weekly totals for consistency
            $entry['week_plan'] = round($weekPlan, 2);
            $entry['week_actual'] = round($weekActual, 2);
            $entry['week_deviation'] = round($weekActual - $weekPlan, 2);
        }
        unset($entry);

        // Add total per work group to the last entry (for footer display)
        if (! empty($history)) {
            $totalPerWorkGroupRounded = [];
            foreach ($workGroupIds as $wgId) {
                $plan = round($basePerWg[$wgId] + $planSegPerWg[$wgId], 2);
                $actual = round($actualCumPerWg[$wgId], 2);
                $totalPerWorkGroupRounded[$wgId] = [
                    'plan' => $plan,
                    'actual' => $actual,
                    'deviation' => round($actual - $plan, 2),
                ];
            }
            $history[count($history) - 1]['total_per_work_group'] = $totalPerWorkGroupRounded;
        }

        return $history;
    }

    /**
     * Ambil rencana (pct_rencana mingguan) per work group untuk satu minggu
     * tertentu — override mingguan tersimpan atau bagi-rata dari bulanan.
     * Returns: [work_group_id => pct_rencana, ...]
     */
    public function getWeekPlans(DataKapal $dataKapal, int $mingguKe): array
    {
        return collect($this->getWeeklyPlanMap($dataKapal))
            ->mapWithKeys(fn ($weeks, $workGroupId) => [
                $workGroupId => round((float) ($weeks[$mingguKe] ?? 0), 3),
            ])
            ->toArray();
    }

    /**
     * Isi `progress_aktual`, `progress_rencana`, `progress_deviasi` & `progress_status`
     * (ProgressStatus) pada tiap data kapal. Progress baru ada setelah laporan mingguan
     * dibuat — kapal harus memuat `laporan_mingguan_count` (withCount).
     *
     * @template T of iterable<DataKapal>
     *
     * @param  T  $dataKapals
     * @return T
     */
    public function attachProgress(iterable $dataKapals): iterable
    {
        foreach ($dataKapals as $dataKapal) {
            $totals = ($dataKapal->laporan_mingguan_count ?? 0) > 0
                ? $this->calculateTotalsFromHistory($this->getProgressHistory($dataKapal), [])
                : null;

            $dataKapal->progress_aktual = $totals['total_aktual'] ?? null;
            $dataKapal->progress_rencana = $totals['total_rencana'] ?? null;
            $dataKapal->progress_deviasi = $totals['total_deviasi'] ?? null;
            $dataKapal->progress_status = ProgressStatus::fromDeviasi($dataKapal->progress_deviasi);
        }

        return $dataKapals;
    }

    /**
     * Hitung total rencana dan aktual dari progress history.
     * Returns: ['total_rencana' => float, 'total_aktual' => float, 'total_deviasi' => float]
     */
    public function calculateTotalsFromHistory(array $progressHistory, $workGroups): array
    {
        if (empty($progressHistory)) {
            return [
                'total_rencana' => 0.0,
                'total_aktual' => 0.0,
                'total_deviasi' => 0.0,
            ];
        }

        // Get last entry which contains cumulative totals
        $lastEntry = end($progressHistory);

        return [
            'total_rencana' => $lastEntry['cumulative_plan'] ?? 0.0,
            'total_aktual' => $lastEntry['cumulative_actual'] ?? 0.0,
            'total_deviasi' => $lastEntry['cumulative_deviation'] ?? 0.0,
        ];
    }

    /**
     * Hitung kontribusi per work group untuk minggu tertentu.
     * pct_realisasi sudah dalam poin persen proyek — kontribusi = nilai itu sendiri.
     * Returns: [work_group_id => kontribusi_value]
     */
    public function calculateKontribusiPerGroup(array $progressPerGroup, $workGroups): array
    {
        $kontribusi = [];
        foreach ($workGroups as $wg) {
            $wgId = is_array($wg) ? $wg['work_group_id'] : $wg->id;
            $kontribusi[$wgId] = round((float) ($progressPerGroup[$wgId] ?? 0), 2);
        }

        return $kontribusi;
    }

    /**
     * Hitung total kontribusi history per work group (excluding current week).
     * Returns: [work_group_id => total_kontribusi]
     */
    public function calculateTotalKontribusiHistory(array $progressHistory, $workGroups, ?int $excludeMingguKe = null): array
    {
        $totalKontribusi = [];

        foreach ($workGroups as $wg) {
            $wgId = is_array($wg) ? $wg['work_group_id'] : $wg->id;
            $total = 0.0;

            foreach ($progressHistory as $hist) {
                if ($excludeMingguKe && $hist['minggu_ke'] == $excludeMingguKe) {
                    continue;
                }
                if (isset($hist['progress'][$wgId])) {
                    $total += (float) $hist['progress'][$wgId];
                }
            }

            $totalKontribusi[$wgId] = round($total, 2);
        }

        return $totalKontribusi;
    }

    // ------------------------------------------------------------------
    // Adendum — perpanjangan waktu kontrak (minggu lanjutan di luar kontrak)
    // ------------------------------------------------------------------

    /**
     * Semua adendum sebuah data kapal beserta file & rencananya.
     */
    public function getAdendums(DataKapal $dataKapal): Collection
    {
        return $dataKapal->kurvaSAdendums()
            ->with(['files', 'rencana', 'rencanaMingguan'])
            ->get();
    }

    /**
     * Data untuk form adendum: progress terkini & sisa bobot per work group,
     * plus tiap adendum dipetakan ke periode (minggu_dari..sampai, tanggal)
     * dan plan per grup per minggu LOKAL (1..jumlah_minggu).
     */
    public function getAdendumFormData(DataKapal $dataKapal): array
    {
        $kontrak = app(KontrakPeriodeService::class);
        $workGroups = KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)
            ->orderBy('sort_order')
            ->get();

        $periods = collect($kontrak->getAdendumList($dataKapal))->keyBy(fn ($a) => $a['adendum']->id);
        $lastNomor = $dataKapal->kurvaSAdendums()->max('nomor');

        // Realisasi kumulatif per grup → sisa bobot grup; total = progress terkini.
        $aktualByWeek = $this->getAktualByWeek($dataKapal, $workGroups->pluck('id')->all());
        $hasAktual = ! empty($aktualByWeek);
        $realisasiPerGroup = [];
        $progressTerkini = 0.0;
        foreach ($aktualByWeek as $map) {
            foreach ($map as $wgId => $pct) {
                $realisasiPerGroup[$wgId] = ($realisasiPerGroup[$wgId] ?? 0) + $pct;
                $progressTerkini += $pct;
            }
        }
        $progressTerkini = round($progressTerkini, 2);

        $sisaPerGroup = [];
        foreach ($workGroups as $wg) {
            $sisaPerGroup[$wg->id] = round(max(0, (float) $wg->bobot - ($realisasiPerGroup[$wg->id] ?? 0)), 3);
            $realisasiPerGroup[$wg->id] = round($realisasiPerGroup[$wg->id] ?? 0, 3);
        }

        $adendums = $this->getAdendums($dataKapal)->map(function ($ad) use ($kontrak, $periods, $lastNomor) {
            $periode = $periods->get($ad->id);
            $plan = [];
            $planMingguan = [];
            $keterangan = [];
            foreach ($ad->rencana as $r) {
                $plan[$r->work_group_id][$r->bulan_ke] = (float) $r->pct_rencana;
                if ($r->keterangan) {
                    $keterangan[$r->work_group_id][$r->bulan_ke] = $r->keterangan;
                }
            }
            foreach ($ad->rencanaMingguan as $r) {
                $planMingguan[$r->work_group_id][$r->minggu_ke] = (float) $r->pct_rencana;
            }

            // Meta kolom bulan adendum (nama bulan + cakupan minggu lokal/abs)
            // — grid input & tampilan plan mengikuti Kurva-S utama.
            $bulan = collect($kontrak->getAdendumBulanList($ad))
                ->map(fn ($b) => [
                    'bulan_ke' => $b['bulan_ke'],
                    'nama' => $b['label'],
                    'minggu_dari' => $b['minggu_dari'],
                    'minggu_sampai' => $b['minggu_sampai'],
                    'cakupan' => $b['minggu_dari'] === $b['minggu_sampai']
                        ? 'Mgg '.$b['minggu_dari']
                        : 'Mgg '.$b['minggu_dari'].'–'.$b['minggu_sampai'],
                    'cakupan_abs' => $b['minggu_dari_abs'] === $b['minggu_sampai_abs']
                        ? 'M'.$b['minggu_dari_abs']
                        : 'M'.$b['minggu_dari_abs'].'–'.$b['minggu_sampai_abs'],
                ])->all();

            return [
                'id' => $ad->id,
                'nomor' => $ad->nomor,
                'nama' => $ad->nama,
                'tanggal_mulai' => $ad->tanggal_mulai?->toDateString(),
                'durasi_hari' => $ad->durasi_hari,
                'jumlah_minggu' => $ad->jumlahMinggu(),
                'jumlah_bulan' => count($bulan),
                'bulan' => $bulan,
                'minggu_dari' => $periode['minggu_dari'] ?? null,
                'minggu_sampai' => $periode['minggu_sampai'] ?? null,
                'mulai' => $periode ? $periode['mulai']->format('d M Y') : null,
                'selesai' => $periode ? $periode['selesai']->format('d M Y') : null,
                'is_last' => $ad->nomor === $lastNomor,
                'files' => $ad->files,
                'plan' => $plan,
                'plan_mingguan' => $planMingguan,
                'keterangan' => $keterangan,
            ];
        })->values()->all();

        return [
            'work_groups' => $workGroups->map(fn ($wg) => [
                'id' => $wg->id, 'nama' => $wg->nama, 'bobot' => (float) $wg->bobot,
            ])->all(),
            'progress_terkini' => $hasAktual ? $progressTerkini : null,
            'total_bobot' => round((float) $workGroups->sum('bobot'), 2),
            'sisa' => round((float) $workGroups->sum('bobot') - $progressTerkini, 2),
            'sisa_per_group' => $sisaPerGroup,
            'realisasi_per_group' => $realisasiPerGroup,
            'next_nomor' => ($lastNomor ?? 0) + 1,
            'adendums' => $adendums,
        ];
    }

    /**
     * Simpan adendum (buat baru atau update). Nama adendum otomatis
     * "Adendum {nomor}" — tidak ada field judul. Durasi_hari, pemetaan
     * minggu→bulan & plan hanya untuk adendum TERAKHIR (mengubah durasi
     * adendum lama menggeser nomor minggu adendum sesudahnya).
     *
     * Format $data:
     *   ['id' => null|int, 'durasi_hari' => 30,
     *    'minggu_bulan_map' => [minggu_lokal => bulan_lokal]|null,
     *    'plan' => [work_group_id => [bulan_lokal(1..n) => pct]],
     *    'keterangan' => [work_group_id => [bulan_lokal => teks]]]
     */
    public function saveAdendum(DataKapal $dataKapal, array $data): KurvaSAdendum
    {
        $adendum = isset($data['id']) && $data['id']
            ? KurvaSAdendum::where('data_kapal_id', $dataKapal->id)->findOrFail((int) $data['id'])
            : null;

        if (! $dataKapal->hasPelaksanaan()) {
            throw ValidationException::withMessages([
                'adendum' => 'Isi tanggal mulai & waktu pelaksanaan terlebih dahulu — minggu adendum diturunkan dari periode kontrak.',
            ]);
        }

        $lastNomor = $dataKapal->kurvaSAdendums()->max('nomor') ?? 0;
        $isLast = ! $adendum || $adendum->nomor === $lastNomor;

        if (! $isLast && (isset($data['durasi_hari']) || isset($data['plan']))) {
            throw ValidationException::withMessages([
                'adendum' => 'Hanya adendum terakhir yang dapat mengubah durasi atau distribusi rencana.',
            ]);
        }

        validator($data, [
            'durasi_hari' => [$adendum ? 'nullable' : 'required', 'integer', 'min:1', 'max:3650'],
            'tanggal_mulai' => ['nullable', 'date'],
            'keterangan' => ['array'],
            'keterangan.*.*' => ['nullable', 'string', 'max:500'],
        ])->validate();

        // Tanggal mulai manual tidak boleh mendahului akhir periode sebelumnya
        // (tumpang tindih kalender); mundur dari lanjutan otomatis tetap sah.
        if (! empty($data['tanggal_mulai'])) {
            $defaultMulai = app(KontrakPeriodeService::class)
                ->getAdendumDefaultMulai($dataKapal, $adendum?->id);
            if ($defaultMulai && Carbon::parse($data['tanggal_mulai'])->lt($defaultMulai)) {
                throw ValidationException::withMessages([
                    'tanggal_mulai' => 'Tanggal mulai tidak boleh lebih awal dari '.$defaultMulai->translatedFormat('d M Y').' (sehari setelah periode sebelumnya berakhir).',
                ]);
            }
        }

        // Validasi: total plan per grup tidak boleh melebihi sisa bobot grup.
        // "Mingguan menang" seperti Kurva-S utama: bulan dengan override
        // mingguan dihitung dari Σ minggunya, bukan dari nilai bulanannya.
        if (isset($data['plan']) || isset($data['plan_mingguan'])) {
            $sisaPerGroup = $this->getAdendumFormData($dataKapal)['sisa_per_group'];

            // Cakupan minggu lokal per bulan — dari draft form (durasi/map
            // baru bila adendum terakhir, nilai tersimpan untuk sisanya).
            $kontrak = app(KontrakPeriodeService::class);
            $bulanDraft = ($adendum && ! $isLast)
                ? $kontrak->getAdendumBulanList($adendum)
                : $kontrak->getAdendumBulanDraft(
                    $dataKapal,
                    $adendum?->id,
                    (int) ($data['durasi_hari'] ?? $adendum?->durasi_hari ?? 0),
                    $data['minggu_bulan_map'] ?? ($adendum?->minggu_bulan_map ?? []),
                    ! empty($data['tanggal_mulai']) ? Carbon::parse($data['tanggal_mulai']) : null
                )['bulan'];
            $weeksByBulan = collect($bulanDraft)
                ->mapWithKeys(fn ($b) => [$b['bulan_ke'] => range($b['minggu_dari'], $b['minggu_sampai'])]);

            $plan = (array) ($data['plan'] ?? []);
            $planMingguan = (array) ($data['plan_mingguan'] ?? []);
            $wgIds = array_unique(array_merge(array_keys($plan), array_keys($planMingguan)));

            foreach ($wgIds as $wgId) {
                $total = 0.0;
                foreach ($weeksByBulan as $bulanKe => $weeksLokal) {
                    $stored = (array) ($planMingguan[$wgId] ?? []);
                    $hasWeekly = collect($weeksLokal)->contains(fn ($m) => isset($stored[$m]));
                    if ($hasWeekly) {
                        foreach ($weeksLokal as $m) {
                            $total += (float) ($stored[$m] ?? 0);
                        }
                    } else {
                        $total += (float) ($plan[$wgId][$bulanKe] ?? 0);
                    }
                }
                // Minggu override yang jatuh di luar cakupan bulan manapun
                // tetap dihitung — menolak input yang tidak konsisten.
                $covered = $weeksByBulan->flatten()->all();
                foreach ((array) ($planMingguan[$wgId] ?? []) as $m => $pct) {
                    if (! in_array((int) $m, $covered, true)) {
                        $total += (float) $pct;
                    }
                }

                $sisa = (float) ($sisaPerGroup[$wgId] ?? 0);
                if ($total - $sisa > 0.001) {
                    throw ValidationException::withMessages([
                        'adendum' => 'Total rencana grup ('.format_number_id($total, 3).'%) melebihi sisa bobot grup ('.format_number_id($sisa, 3).'%).',
                    ]);
                }
            }
        }

        return DB::transaction(function () use ($dataKapal, $data, $adendum, $isLast, $lastNomor) {
            if ($adendum) {
                if ($isLast) {
                    $update = [];
                    if (! empty($data['durasi_hari'])) {
                        $update['durasi_hari'] = (int) $data['durasi_hari'];
                    }
                    if (array_key_exists('tanggal_mulai', $data)) {
                        $update['tanggal_mulai'] = $data['tanggal_mulai'] ?: null;
                    }
                    if (array_key_exists('minggu_bulan_map', $data)) {
                        $update['minggu_bulan_map'] = $data['minggu_bulan_map'] ?: null;
                    }
                    if ($update !== []) {
                        $adendum->update($update);
                    }
                }
            } else {
                $adendum = $dataKapal->kurvaSAdendums()->create([
                    'nomor' => $lastNomor + 1,
                    'tanggal_mulai' => $data['tanggal_mulai'] ?? null,
                    'durasi_hari' => (int) $data['durasi_hari'],
                    'minggu_bulan_map' => $data['minggu_bulan_map'] ?? null,
                ]);
            }

            if ($isLast && (array_key_exists('plan', $data) || array_key_exists('plan_mingguan', $data))) {
                // Jumlah bulan & cakupan minggu sah diturunkan dari durasi + map
                // yang baru disimpan.
                $kontrak = app(KontrakPeriodeService::class);
                $bulanList = $kontrak->getAdendumBulanList($adendum->fresh());
                $jumlahBulan = count($bulanList);
                $jumlahMinggu = $adendum->jumlahMinggu();
                $weeksByBulan = collect($bulanList)
                    ->flatMap(fn ($b) => range($b['minggu_dari'], $b['minggu_sampai']))
                    ->flip();

                KurvaSAdendumRencana::where('adendum_id', $adendum->id)->delete();
                KurvaSAdendumRencanaMingguan::where('adendum_id', $adendum->id)->delete();

                $now = now();
                $insert = [];
                foreach ((array) ($data['plan'] ?? []) as $wgId => $bulans) {
                    foreach ((array) $bulans as $lokal => $pct) {
                        $lokal = (int) $lokal;
                        if ($lokal < 1 || $lokal > $jumlahBulan) {
                            continue;
                        }
                        $insert[] = [
                            'adendum_id' => $adendum->id,
                            'work_group_id' => (int) $wgId,
                            'bulan_ke' => $lokal,
                            'pct_rencana' => max(0, (float) $pct),
                            'keterangan' => trim((string) (($data['keterangan'][$wgId][$lokal] ?? '') ?: '')) ?: null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                if (! empty($insert)) {
                    KurvaSAdendumRencana::insert($insert);
                }

                $insertMingguan = [];
                foreach ((array) ($data['plan_mingguan'] ?? []) as $wgId => $minggus) {
                    foreach ((array) $minggus as $minggu => $pct) {
                        $minggu = (int) $minggu;
                        if ($minggu < 1 || $minggu > $jumlahMinggu || ! isset($weeksByBulan[$minggu])) {
                            continue;
                        }
                        $insertMingguan[] = [
                            'adendum_id' => $adendum->id,
                            'work_group_id' => (int) $wgId,
                            'minggu_ke' => $minggu,
                            'pct_rencana' => max(0, (float) $pct),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                if (! empty($insertMingguan)) {
                    KurvaSAdendumRencanaMingguan::insert($insertMingguan);
                }
            }

            return $adendum;
        });
    }

    /**
     * Hapus adendum — hanya adendum TERAKHIR (menghapus di tengah menggeser
     * nomor minggu adendum sesudahnya). Ditolak bila ada laporan mingguan
     * yang tercatat pada rentang minggunya. File fisik lampiran ikut dihapus.
     */
    public function deleteAdendum(KurvaSAdendum $adendum): void
    {
        $dataKapal = $adendum->dataKapal;
        $lastNomor = $dataKapal->kurvaSAdendums()->max('nomor');
        if ($adendum->nomor !== $lastNomor) {
            throw ValidationException::withMessages([
                'adendum' => 'Hanya adendum terakhir yang dapat dihapus.',
            ]);
        }

        $periode = collect(app(KontrakPeriodeService::class)->getAdendumList($dataKapal))
            ->first(fn ($a) => $a['adendum']->id === $adendum->id);

        if ($periode && LaporanMingguan::where('data_kapal_id', $dataKapal->id)
            ->whereBetween('minggu_ke', [$periode['minggu_dari'], $periode['minggu_sampai']])
            ->exists()) {
            throw ValidationException::withMessages([
                'adendum' => 'Adendum tidak dapat dihapus — sudah ada laporan mingguan pada rentang minggunya.',
            ]);
        }

        $adendum->loadMissing('files');
        foreach ($adendum->files as $file) {
            $this->deleteAdendumFile($file);
        }
        $adendum->delete();
    }

    /**
     * Simpan file lampiran adendum (gambar/PDF) — record pending lalu
     * diproses async oleh ProcessKurvaSAdendumFile. Pola sama dengan
     * lampiran rapat/pengujian. Setiap entri wajib punya 'judul' (judul
     * dokumen) dan 'file'; 'cropData' opsional.
     */
    public function addAdendumFiles(KurvaSAdendum $adendum, array $entries): void
    {
        $files = app(FileStorageService::class);
        $jobs = DB::transaction(function () use ($adendum, $entries, $files) {
            return collect($entries)->map(function ($entry) use ($adendum, $files) {
                $file = $entry['file'];
                validator(
                    ['file' => $file, 'judul' => $entry['judul'] ?? null],
                    [
                        'file' => file_upload_validation_rule('kurva_s_adendum_file', true),
                        'judul' => ['required', 'string', 'max:255'],
                    ]
                )->validate();
                $tempPath = $files->storeTemp($file, 'kurva-s-adendum');
                $record = $adendum->files()->create([
                    'judul' => trim((string) $entry['judul']),
                    'file_name' => basename($file->getClientOriginalName()),
                    'file_size' => $file->getSize(),
                    'file_status' => 'pending',
                    'uploaded_by' => auth()->id(),
                ]);

                return [$record, $tempPath, $entry['cropData'] ?? null];
            })->all();
        });

        foreach ($jobs as [$record, $tempPath, $cropData]) {
            ProcessKurvaSAdendumFile::dispatch($record, $tempPath, $cropData)->afterCommit();
        }
    }

    public function deleteAdendumFile(KurvaSAdendumFile $file): void
    {
        if ($file->file_path && Storage::disk()->exists($file->file_path)) {
            Storage::disk()->delete($file->file_path);
        }
        $file->delete();
    }
}
