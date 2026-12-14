<?php

namespace App\Services;

use App\Models\DataKapal;
use App\Models\KurvaSAdendum;
use App\Models\LaporanBulanan;
use App\Models\LaporanMingguan;
use Carbon\Carbon;

/**
 * Single source of truth untuk penomoran periode laporan berdasarkan pelaksanaan
 * (tanggal mulai + waktu hari kalender) pada data_kapal.
 *
 * - Minggu = "minggu proyek": blok 7 hari dari tanggal mulai pelaksanaan.
 *   Sisa hari < 7 di akhir pelaksanaan digabung ke minggu terakhir
 *   (minggu terakhir maksimal 13 hari), bukan dijadikan minggu baru.
 * - Bulan  = bulan kalender tempat MAYORITAS hari suatu minggu berada.
 *   Minggu 3 hari Jan + 4 hari Feb → masuk Februari.
 *   Bulan tengah (bukan pertama & terakhir) minimal menampung 4 minggu:
 *   bila kurang, minggu terdepan bulan berikutnya ditarik mundur.
 *   Bulan pertama & terakhir bebas (boleh 1 minggu); bulan tanpa minggu
 *   sama sekali dilewati (tidak muncul di daftar).
 */
class KontrakPeriodeService
{
    /**
     * Simpan data pelaksanaan pada data kapal. Kedua field harus terisi bersama
     * atau sama-sama kosong (menghapus pelaksanaan). $mingguBulanMap = override
     * pemetaan minggu→bulan ({minggu_ke: bulan_ke}); null = ikut kalender.
     */
    public function savePelaksanaan(DataKapal $dataKapal, ?string $tanggalMulai, ?int $durasiHari, ?array $mingguBulanMap = null): void
    {
        $dataKapal->update([
            'tanggal_mulai_pelaksanaan' => $tanggalMulai ?: null,
            'waktu_pelaksanaan_hari' => $durasiHari ?: null,
            'minggu_bulan_map' => $mingguBulanMap ?: null,
        ]);
    }

    public function getTanggalSelesai(DataKapal $dataKapal): ?Carbon
    {
        return $dataKapal->tanggal_selesai_pelaksanaan;
    }

    /**
     * Tanggal selesai EFEKTIF proyek: akhir periode adendum terakhir bila
     * ada, selain itu akhir kontrak. Dipakai untuk batas "masih berjalan"
     * (sisa hari dashboard, batas tanggal laporan harian) — tanggal selesai
     * kontrak murni tetap getTanggalSelesai()/tanggal_selesai_pelaksanaan.
     */
    public function getTanggalSelesaiAkhir(DataKapal $dataKapal): ?Carbon
    {
        $list = $this->getAdendumList($dataKapal);

        return $list === []
            ? $dataKapal->tanggal_selesai_pelaksanaan?->copy()
            : $list[array_key_last($list)]['selesai']->copy();
    }

    /**
     * Nomor minggu TERAKHIR proyek = minggu_sampai adendum terakhir bila
     * ada, selain itu total minggu kontrak. Dipakai sebagai batas max
     * minggu_ke laporan — opsi dropdown sudah mencakup minggu adendum.
     */
    public function getTotalMingguAkhir(DataKapal $dataKapal): int
    {
        $list = $this->getAdendumList($dataKapal);

        return $list === []
            ? $this->getTotalMinggu($dataKapal)
            : $list[array_key_last($list)]['minggu_sampai'];
    }

    /**
     * Total minggu proyek = floor(durasi_hari / 7), minimal 1.
     * Sisa pembagian (< 7 hari) digabung ke minggu terakhir
     * sehingga minggu terakhir maksimal 13 hari. 0 jika kontrak belum diatur.
     */
    public function getTotalMinggu(DataKapal $dataKapal): int
    {
        if (! $dataKapal->hasPelaksanaan()) {
            return 0;
        }

        return max(1, intdiv($dataKapal->waktu_pelaksanaan_hari, 7));
    }

    /**
     * Total bulan kalender yang tersentuh rentang kontrak. 0 jika belum diatur.
     */
    public function getTotalBulan(DataKapal $dataKapal): int
    {
        return count($this->getBulanList($dataKapal));
    }

    /**
     * Rentang tanggal satu minggu proyek (inklusif). Null jika di luar kontrak.
     *
     * @return array{mulai: Carbon, selesai: Carbon}|null
     */
    public function getMingguPeriode(DataKapal $dataKapal, int $mingguKe): ?array
    {
        $total = $this->getTotalMinggu($dataKapal);
        if ($mingguKe < 1) {
            return null;
        }

        if ($mingguKe > $total) {
            // Minggu di luar kontrak → cek rentang minggu adendum.
            $minggu = collect($this->getAdendumMingguList($dataKapal))
                ->firstWhere('minggu_ke', $mingguKe);

            return $minggu ? ['mulai' => $minggu['mulai'], 'selesai' => $minggu['selesai']] : null;
        }

        $mulai = $dataKapal->tanggal_mulai_pelaksanaan->copy()->addDays(($mingguKe - 1) * 7);
        // Minggu terakhir menyerap sisa hari (< 7) → berakhir tepat di akhir kontrak.
        $selesai = $mingguKe === $total
            ? $dataKapal->tanggal_selesai_pelaksanaan->copy()
            : $mulai->copy()->addDays(6);

        return ['mulai' => $mulai, 'selesai' => $selesai];
    }

    /**
     * Daftar periode setiap adendum — tanggal diturunkan berantai dari
     * akhir kontrak + adendum sebelumnya. `tanggal_mulai` tersimpan
     * menimpa lanjutan otomatis (mis. jeda sebelum adendum dimulai);
     * tanggal selesai selalu mulai + durasi − 1.
     *
     * @return array<int, array{adendum: KurvaSAdendum, mulai: Carbon, selesai: Carbon, minggu_dari: int, minggu_sampai: int, jumlah_minggu: int}>
     */
    public function getAdendumList(DataKapal $dataKapal): array
    {
        if (! $dataKapal->hasPelaksanaan()) {
            return [];
        }

        $cursor = $dataKapal->tanggal_selesai_pelaksanaan->copy();
        $mingguCursor = $this->getTotalMinggu($dataKapal);
        $list = [];

        foreach ($dataKapal->kurvaSAdendums as $adendum) {
            $mulai = $adendum->tanggal_mulai?->copy()->startOfDay() ?? $cursor->copy()->addDay();
            $selesai = $mulai->copy()->addDays($adendum->durasi_hari - 1);
            $jumlahMinggu = $adendum->jumlahMinggu();

            $list[] = [
                'adendum' => $adendum,
                'mulai' => $mulai,
                'selesai' => $selesai,
                'minggu_dari' => $mingguCursor + 1,
                'minggu_sampai' => $mingguCursor + $jumlahMinggu,
                'jumlah_minggu' => $jumlahMinggu,
            ];

            $mingguCursor += $jumlahMinggu;
            $cursor = $selesai;
        }

        return $list;
    }

    /**
     * Tanggal mulai default sebuah adendum (lanjutan otomatis dari akhir
     * kontrak/adendum sebelumnya) — batas bawah sah untuk `tanggal_mulai`
     * manual; dipakai juga sebagai nilai awal form.
     */
    public function getAdendumDefaultMulai(DataKapal $dataKapal, ?int $adendumId = null): ?Carbon
    {
        if (! $dataKapal->hasPelaksanaan()) {
            return null;
        }

        $periods = $this->getAdendumList($dataKapal);
        if ($adendumId === null) {
            $last = empty($periods) ? null : $periods[array_key_last($periods)];

            return ($last ? $last['selesai'] : $dataKapal->tanggal_selesai_pelaksanaan)->copy()->addDay();
        }

        $prev = null;
        foreach ($periods as $p) {
            if ($p['adendum']->id === $adendumId) {
                return ($prev ? $prev['selesai'] : $dataKapal->tanggal_selesai_pelaksanaan)->copy()->addDay();
            }
            $prev = $p;
        }

        return null;
    }

    /**
     * Daftar minggu adendum — melanjutkan nomor minggu kontrak. Aturan sama:
     * blok 7 hari dari tanggal mulai adendum, sisa hari < 7 digabung ke
     * minggu terakhir adendum.
     *
     * @return array<int, array{minggu_ke: int, mulai: Carbon, selesai: Carbon, total_hari: int, label: string, adendum_id: int, adendum_nomor: int}>
     */
    public function getAdendumMingguList(DataKapal $dataKapal): array
    {
        $list = [];

        foreach ($this->getAdendumList($dataKapal) as $a) {
            foreach ($this->buildAdendumWeeks($a['mulai'], $a['minggu_dari'], $a['jumlah_minggu'], $a['adendum']->durasi_hari) as $week) {
                $week['adendum_id'] = $a['adendum']->id;
                $week['adendum_nomor'] = $a['adendum']->nomor;
                $list[] = $week;
            }
        }

        return $list;
    }

    /**
     * Bangun daftar minggu sebuah periode adendum: blok 7 hari dari $mulai,
     * minggu terakhir menyerap sisa hari. minggu_ke = nomor absolut proyek,
     * minggu_lokal = 1..jumlah dalam adendum.
     */
    private function buildAdendumWeeks(Carbon $mulai, int $mingguDari, int $jumlahMinggu, int $durasiHari): array
    {
        $selesaiPeriode = $mulai->copy()->addDays($durasiHari - 1);
        $weeks = [];

        for ($i = 1; $i <= $jumlahMinggu; $i++) {
            $wMulai = $mulai->copy()->addDays(($i - 1) * 7);
            $wSelesai = $i === $jumlahMinggu ? $selesaiPeriode->copy() : $wMulai->copy()->addDays(6);

            $weeks[] = [
                'minggu_ke' => $mingguDari + $i - 1,
                'minggu_lokal' => $i,
                'mulai' => $wMulai,
                'selesai' => $wSelesai,
                'total_hari' => (int) $wMulai->diffInDays($wSelesai) + 1,
                'label' => $this->formatRange($wMulai, $wSelesai),
            ];
        }

        return $weeks;
    }

    /**
     * Daftar bulan sebuah adendum — minggu LOKAL (1..n) dikelompokkan ke
     * bulan kalender dengan aturan yang sama seperti kontrak, mengikuti
     * override `minggu_bulan_map` milik adendum ({minggu_lokal: bulan_ke}).
     * Setiap entri menyertakan cakupan minggu lokal & absolut.
     *
     * @return array<int, array{bulan_ke: int, mulai: Carbon, selesai: Carbon, minggu_dari: int, minggu_sampai: int, minggu_dari_abs: int, minggu_sampai_abs: int, total_minggu: int, total_hari: int, label: string}>
     */
    public function getAdendumBulanList(KurvaSAdendum $adendum): array
    {
        $dataKapal = $adendum->dataKapal;
        $periode = collect($this->getAdendumList($dataKapal))
            ->first(fn ($a) => $a['adendum']->id === $adendum->id);
        if (! $periode) {
            return [];
        }

        $weeks = collect($this->buildAdendumWeeks(
            $periode['mulai'], $periode['minggu_dari'], $periode['jumlah_minggu'], $adendum->durasi_hari
        ))->map(fn ($w) => [...$w, 'minggu_ke' => $w['minggu_lokal']])->all();

        $list = $this->buildBulanList(
            $weeks,
            is_array($adendum->minggu_bulan_map) ? $adendum->minggu_bulan_map : []
        );

        foreach ($list as &$b) {
            $b['minggu_dari_abs'] = $periode['minggu_dari'] + $b['minggu_dari'] - 1;
            $b['minggu_sampai_abs'] = $periode['minggu_dari'] + $b['minggu_sampai'] - 1;
        }

        return $list;
    }

    /**
     * Preview daftar bulan adendum untuk form (buat baru / edit terakhir) —
     * durasi, tanggal mulai & override diambil dari draft, bukan data
     * tersimpan. $adendumId null = adendum baru setelah yang terakhir
     * (atau akhir kontrak). $tanggalMulai null = lanjutan otomatis.
     *
     * @return array{bulan: array, weeks: array<int, array>}
     */
    public function getAdendumBulanDraft(DataKapal $dataKapal, ?int $adendumId, int $durasiHari, ?array $overrides, ?Carbon $tanggalMulai = null): array
    {
        if (! $dataKapal->hasPelaksanaan() || $durasiHari < 1) {
            return ['bulan' => [], 'weeks' => []];
        }

        $periods = $this->getAdendumList($dataKapal);
        if ($adendumId !== null) {
            $periode = collect($periods)->first(fn ($a) => $a['adendum']->id === $adendumId);
            if (! $periode) {
                return ['bulan' => [], 'weeks' => []];
            }
            $mulai = $tanggalMulai?->copy()->startOfDay() ?? $periode['mulai'];
            $mingguDari = $periode['minggu_dari'];
        } else {
            $last = end($periods);
            $mulai = $tanggalMulai?->copy()->startOfDay()
                ?? ($last ? $last['selesai'] : $dataKapal->tanggal_selesai_pelaksanaan)->copy()->addDay();
            $mingguDari = ($last ? $last['minggu_sampai'] : $this->getTotalMinggu($dataKapal)) + 1;
        }

        $jumlahMinggu = max(1, intdiv($durasiHari, 7));
        $weeks = $this->buildAdendumWeeks($mulai, $mingguDari, $jumlahMinggu, $durasiHari);

        $bulan = $this->buildBulanList(
            collect($weeks)->map(fn ($w) => [...$w, 'minggu_ke' => $w['minggu_lokal']])->all(),
            $overrides ?: []
        );
        foreach ($bulan as &$b) {
            $b['minggu_dari_abs'] = $mingguDari + $b['minggu_dari'] - 1;
            $b['minggu_sampai_abs'] = $mingguDari + $b['minggu_sampai'] - 1;
        }

        return ['bulan' => $bulan, 'weeks' => $weeks];
    }

    /**
     * Nomor minggu pertama area adendum (untuk penanda/shading grafik).
     * Null bila tidak ada adendum.
     */
    public function getAdendumMingguDari(DataKapal $dataKapal): ?int
    {
        $adendums = $this->getAdendumList($dataKapal);

        return empty($adendums) ? null : $adendums[0]['minggu_dari'];
    }

    /**
     * Daftar semua minggu proyek beserta rentang tanggalnya.
     *
     * @return array<int, array{minggu_ke: int, mulai: Carbon, selesai: Carbon, total_hari: int, label: string}>
     */
    public function getMingguList(DataKapal $dataKapal): array
    {
        if (! $dataKapal->hasPelaksanaan()) {
            return [];
        }

        $list = [];
        foreach (range(1, $this->getTotalMinggu($dataKapal)) as $mingguKe) {
            $periode = $this->getMingguPeriode($dataKapal, $mingguKe);
            $list[] = $periode + [
                'minggu_ke' => $mingguKe,
                'total_hari' => (int) $periode['mulai']->diffInDays($periode['selesai']) + 1,
                'label' => $this->formatRange($periode['mulai'], $periode['selesai']),
            ];
        }

        return $list;
    }

    /**
     * Opsi minggu untuk dropdown laporan mingguan.
     * Minggu yang sudah memiliki laporan dikecualikan (kecuali $excludeMingguKe
     * untuk mode edit). Label menyertakan rentang tanggal.
     */
    public function getMingguOptions(DataKapal $dataKapal, ?int $excludeMingguKe = null): array
    {
        if (! $dataKapal->hasPelaksanaan()) {
            return [];
        }

        $usedWeeks = LaporanMingguan::where('data_kapal_id', $dataKapal->id)
            ->whereNotNull('minggu_ke')
            ->when($excludeMingguKe, fn ($q) => $q->where('minggu_ke', '!=', $excludeMingguKe))
            ->pluck('minggu_ke')
            ->toArray();

        return collect($this->getMingguList($dataKapal))
            ->merge($this->getAdendumMingguList($dataKapal))
            ->reject(fn ($m) => in_array($m['minggu_ke'], $usedWeeks))
            ->map(fn ($m) => [
                'value' => $m['minggu_ke'],
                'label' => 'Minggu ke-'.$m['minggu_ke'].' ('.$m['label'].')'
                    .(isset($m['adendum_nomor']) ? ' — Adendum '.$m['adendum_nomor'] : ''),
            ])
            ->values()
            ->toArray();
    }

    /**
     * Opsi bulan untuk dropdown laporan bulanan.
     * Bulan yang sudah memiliki laporan dikecualikan (kecuali $excludeBulanKe
     * untuk mode edit). Label menyertakan nama bulan kalender & rentang tanggal.
     */
    public function getBulanOptions(DataKapal $dataKapal, ?int $excludeBulanKe = null): array
    {
        if (! $dataKapal->hasPelaksanaan()) {
            return [];
        }

        $usedMonths = LaporanBulanan::where('data_kapal_id', $dataKapal->id)
            ->whereNotNull('bulan_ke')
            ->when($excludeBulanKe, fn ($q) => $q->where('bulan_ke', '!=', $excludeBulanKe))
            ->pluck('bulan_ke')
            ->toArray();

        return collect($this->getGlobalBulanList($dataKapal))
            ->reject(fn ($b) => in_array($b['bulan_ke'], $usedMonths))
            ->map(fn ($b) => [
                'value' => $b['bulan_ke'],
                'label' => 'Bulan ke-'.$b['bulan_ke'].' ('.$b['label'].', '.$this->formatRange($b['mulai'], $b['selesai']).')'
                    .(isset($b['adendum_nomor']) ? ' — Adendum '.$b['adendum_nomor'] : ''),
            ])
            ->values()
            ->toArray();
    }

    /**
     * Satu entri periode bulan berdasarkan nomor bulan GLOBAL (kontrak 1..N
     * dilanjut adendum N+1..). Null jika di luar seluruh periode proyek.
     *
     * @return array{bulan_ke: int, mulai: Carbon, selesai: Carbon, minggu_dari: int, minggu_sampai: int, total_minggu: int, total_hari: int, label: string, bulan_lokal?: int, adendum_id?: int, adendum_nomor?: int}|null
     */
    public function getBulanPeriode(DataKapal $dataKapal, int $bulanKe): ?array
    {
        return collect($this->getGlobalBulanList($dataKapal))->firstWhere('bulan_ke', $bulanKe);
    }

    /**
     * Daftar periode bulan — setiap minggu masuk ke bulan kalender yang
     * memuat MAYORITAS harinya (mis. minggu 3 hari Jan + 4 hari Feb → Feb).
     * Bulan tanpa minggu dilewati. Bulan TENGAH (bukan pertama & terakhir)
     * minimal menampung 4 minggu: bila kurang, minggu terdepan bulan
     * berikutnya ditarik mundur hingga cukup (berantai ke bulan selanjutnya).
     * Bulan pertama & terakhir bebas berapapun jumlah minggunya.
     *
     * @return array<int, array{bulan_ke: int, mulai: Carbon, selesai: Carbon, minggu_dari: int, minggu_sampai: int, total_minggu: int, total_hari: int, label: string}>
     */
    public function getBulanList(DataKapal $dataKapal): array
    {
        $mingguList = $this->getMingguList($dataKapal);
        if (empty($mingguList)) {
            return [];
        }

        return $this->buildBulanList(
            $mingguList,
            is_array($dataKapal->minggu_bulan_map) ? $dataKapal->minggu_bulan_map : []
        );
    }

    /**
     * Daftar bulan GLOBAL proyek — bulan kontrak (1..N) dilanjutkan bulan
     * setiap adendum berurutan (N+1, N+2, ...), konsisten dengan penomoran
     * minggu adendum yang melanjutkan minggu kontrak. Entri adendum membawa
     * marker `bulan_lokal`, `adendum_id` & `adendum_nomor`; minggu_dari/
     * minggu_sampai memakai nomor minggu ABSOLUT proyek.
     *
     * @return array<int, array{bulan_ke: int, mulai: Carbon, selesai: Carbon, minggu_dari: int, minggu_sampai: int, total_minggu: int, total_hari: int, label: string, bulan_lokal?: int, adendum_id?: int, adendum_nomor?: int}>
     */
    public function getGlobalBulanList(DataKapal $dataKapal): array
    {
        $list = $this->getBulanList($dataKapal);
        $offset = count($list);

        foreach ($this->getAdendumList($dataKapal) as $periode) {
            $adendumBulans = $this->getAdendumBulanList($periode['adendum']);
            foreach ($adendumBulans as $b) {
                $list[] = [
                    'bulan_ke' => $offset + $b['bulan_ke'],
                    'bulan_lokal' => $b['bulan_ke'],
                    'adendum_id' => $periode['adendum']->id,
                    'adendum_nomor' => $periode['adendum']->nomor,
                    'mulai' => $b['mulai'],
                    'selesai' => $b['selesai'],
                    'minggu_dari' => $b['minggu_dari_abs'],
                    'minggu_sampai' => $b['minggu_sampai_abs'],
                    'total_minggu' => $b['total_minggu'],
                    'total_hari' => $b['total_hari'],
                    'label' => $b['label'],
                ];
            }
            $offset += count($adendumBulans);
        }

        return $list;
    }

    /**
     * Map minggu ABSOLUT → bulan_ke GLOBAL (kontrak + adendum).
     *
     * @return array<int, int>
     */
    public function getGlobalMingguBulanMap(DataKapal $dataKapal): array
    {
        $map = [];
        foreach ($this->getGlobalBulanList($dataKapal) as $b) {
            for ($m = $b['minggu_dari']; $m <= $b['minggu_sampai']; $m++) {
                $map[$m] = $b['bulan_ke'];
            }
        }

        return $map;
    }

    /**
     * Kelompokkan daftar minggu ke bulan kalender (algoritma bersama untuk
     * kontrak & adendum). $mingguList berurutan dengan key minggu_ke lokal
     * ruang lingkupnya (kontrak = absolut, adendum = lokal 1..n).
     * $overrides = {minggu_ke: bulan_ke} deviasi dari pengelompokan default.
     */
    private function buildBulanList(array $mingguList, array $overrides = []): array
    {
        // Pass 1 — kelompokkan minggu berurutan ke bulan mayoritasnya.
        $groups = [];
        foreach ($mingguList as $week) {
            $key = $this->getBulanMayoritasKey($week['mulai'], $week['selesai']);
            if (empty($groups) || $groups[array_key_last($groups)]['key'] !== $key) {
                $groups[] = ['key' => $key, 'weeks' => []];
            }
            $groups[array_key_last($groups)]['weeks'][] = $week;
        }

        // Pass 2 — bulan tengah wajib ≥ 4 minggu: tarik minggu terdepan dari
        // bulan berikutnya; bulan yang kehabisan minggu dihapus (dilewati).
        for ($i = 1; $i < count($groups) - 1; $i++) {
            while (count($groups[$i]['weeks']) < 4 && isset($groups[$i + 1])) {
                $groups[$i]['weeks'][] = array_shift($groups[$i + 1]['weeks']);
                if (empty($groups[$i + 1]['weeks'])) {
                    array_splice($groups, $i + 1, 1);
                }
            }
        }

        $list = [];
        foreach ($groups as $bulanKe => $group) {
            $first = $group['weeks'][0];
            $last = $group['weeks'][count($group['weeks']) - 1];

            $list[] = [
                'bulan_ke' => $bulanKe + 1,
                'mulai' => $first['mulai'],
                'selesai' => $last['selesai'],
                'minggu_dari' => $first['minggu_ke'],
                'minggu_sampai' => $last['minggu_ke'],
                'total_minggu' => count($group['weeks']),
                'total_hari' => (int) $first['mulai']->diffInDays($last['selesai']) + 1,
                'label' => Carbon::parse($group['key'].'-01')->translatedFormat('F Y'),
            ];
        }

        // Override pemetaan minggu→bulan (mis. minggu irisan Feb–Mar dipilih
        // masuk Maret, bukan default mayoritas).
        if ($overrides !== []) {
            $list = $this->applyMingguBulanOverrides($list, $mingguList, $overrides);
        }

        return $list;
    }

    /**
     * Terapkan override pemetaan minggu→bulan ({minggu_ke: bulan_ke}) ke hasil
     * getBulanList default. Syarat override diterima (dievaluasi berurutan):
     * - minggu adalah minggu terdepan/terakhir bulan asalnya (kekontinuan terjaga)
     * - target adalah bulan tetangga (bulan_ke ± 1)
     * - bulan asal masih menyisakan minimal 1 minggu (bulan_ke tidak berubah)
     * Entri yang tidak valid diabaikan.
     */
    private function applyMingguBulanOverrides(array $list, array $mingguList, array $overrides): array
    {
        // Penugasan minggu→bulan & keanggotaan awal dari default.
        $assign = [];
        $members = [];
        foreach ($list as $b) {
            $members[$b['bulan_ke']] = range($b['minggu_dari'], $b['minggu_sampai']);
            foreach ($members[$b['bulan_ke']] as $w) {
                $assign[$w] = $b['bulan_ke'];
            }
        }
        $mingguByKe = collect($mingguList)->keyBy('minggu_ke');

        foreach ($overrides as $w => $target) {
            $w = (int) $w;
            $target = (int) $target;
            $src = $assign[$w] ?? null;
            $week = $mingguByKe[$w] ?? null;
            if ($src === null || $week === null || $target === $src || abs($target - $src) !== 1 || ! isset($members[$target])) {
                continue;
            }

            // Hanya minggu yang tanggalnya beririsan dua bulan kalender —
            // minggu murni satu bulan tidak masuk akal dipindah ke bulan lain.
            if ($week['mulai']->format('Y-m') === $week['selesai']->format('Y-m')) {
                continue;
            }

            $srcWeeks = $members[$src];
            $isBoundary = $target === $src + 1 ? $w === max($srcWeeks) : $w === min($srcWeeks);
            if (! $isBoundary || count($srcWeeks) <= 1) {
                continue;
            }

            $assign[$w] = $target;
            $members[$src] = array_values(array_diff($srcWeeks, [$w]));
            $members[$target][] = $w;
            sort($members[$target]);
        }

        // Bangun ulang entri bulan dari keanggotaan akhir.
        foreach ($list as &$b) {
            $weeks = $members[$b['bulan_ke']];
            $first = $mingguByKe[$weeks[0]];
            $last = $mingguByKe[$weeks[count($weeks) - 1]];
            $b['minggu_dari'] = $weeks[0];
            $b['minggu_sampai'] = $weeks[count($weeks) - 1];
            $b['total_minggu'] = count($weeks);
            $b['mulai'] = $first['mulai'];
            $b['selesai'] = $last['selesai'];
            $b['total_hari'] = (int) $first['mulai']->diffInDays($last['selesai']) + 1;
        }

        return $list;
    }

    /**
     * Key bulan ('Y-m') yang memuat mayoritas hari sebuah minggu.
     * Minggu maksimal 13 hari sehingga selalu menjangkau ≤ 2 bulan kalender.
     */
    private function getBulanMayoritasKey(Carbon $mulai, Carbon $selesai): string
    {
        $totalHari = (int) $mulai->diffInDays($selesai) + 1;
        $hariDiBulanMulai = min($mulai->daysInMonth - $mulai->day + 1, $totalHari);
        $hariDiBulanBerikut = $totalHari - $hariDiBulanMulai;

        return $hariDiBulanMulai >= $hariDiBulanBerikut
            ? $mulai->format('Y-m')
            : $selesai->format('Y-m');
    }

    /**
     * Map minggu_ke → bulan_ke mengikuti aturan pengelompokan bulan.
     * Dipakai untuk membagi rencana bulanan ke minggu-minggunya.
     *
     * @return array<int, int>
     */
    public function getMingguBulanMap(DataKapal $dataKapal): array
    {
        $map = [];
        foreach ($this->getBulanList($dataKapal) as $b) {
            for ($m = $b['minggu_dari']; $m <= $b['minggu_sampai']; $m++) {
                $map[$m] = $b['bulan_ke'];
            }
        }

        return $map;
    }

    /**
     * Cari nomor minggu proyek yang memuat sebuah tanggal. Null jika di luar kontrak.
     */
    public function getMingguKeFromDate(DataKapal $dataKapal, Carbon $tanggal): ?int
    {
        if (! $dataKapal->hasPelaksanaan()) {
            return null;
        }

        if ($tanggal->lt($dataKapal->tanggal_mulai_pelaksanaan)) {
            return null;
        }

        if ($tanggal->gt($dataKapal->tanggal_selesai_pelaksanaan)) {
            // Tanggal di luar kontrak → cari di rentang minggu adendum.
            return collect($this->getAdendumMingguList($dataKapal))
                ->first(fn ($m) => $tanggal->between($m['mulai'], $m['selesai']))['minggu_ke'] ?? null;
        }

        // Tanggal pada "ekor" minggu terakhir (gabungan sisa hari) memetakan
        // melewati total minggu — clamp ke minggu terakhir.
        return min(
            intdiv((int) $dataKapal->tanggal_mulai_pelaksanaan->diffInDays($tanggal), 7) + 1,
            $this->getTotalMinggu($dataKapal)
        );
    }

    /**
     * Hari keberapa sebuah tanggal jatuh dalam periode proyek (kontrak atau
     * rentang adendum). Nomor hari tetap lanjutan hari kalender sejak mulai
     * pelaksanaan — tanggal adendum melanjutkan hitungan kontrak. Null jika
     * di luar seluruh periode (termasuk celah sebelum adendum manual).
     */
    public function getHariKeFromDate(DataKapal $dataKapal, Carbon $tanggal): ?int
    {
        if (! $dataKapal->hasPelaksanaan()
            || $tanggal->lt($dataKapal->tanggal_mulai_pelaksanaan)) {
            return null;
        }

        if ($tanggal->gt($dataKapal->tanggal_selesai_pelaksanaan)) {
            $diAdendum = collect($this->getAdendumList($dataKapal))
                ->contains(fn ($a) => $tanggal->between($a['mulai'], $a['selesai']));
            if (! $diAdendum) {
                return null;
            }
        }

        return (int) $dataKapal->tanggal_mulai_pelaksanaan->diffInDays($tanggal) + 1;
    }

    /**
     * Terapkan filter minggu_ke/bulan_ke (multi) ke query berkolom tanggal.
     * Dipakai index laporan harian & mingguan.
     */
    public function applyPeriodeFilter($query, ?DataKapal $dataKapal, array $mingguFilter = [], array $bulanFilter = [], string $dateColumn = 'tanggal_laporan'): void
    {
        $mingguFilter = array_filter($mingguFilter, fn ($v) => $v !== null && $v !== '');
        $bulanFilter = array_filter($bulanFilter, fn ($v) => $v !== null && $v !== '');

        if (! $dataKapal || (! $mingguFilter && ! $bulanFilter)) {
            return;
        }

        $ranges = [];
        foreach ($mingguFilter as $mingguKe) {
            $periode = $this->getMingguPeriode($dataKapal, (int) $mingguKe);
            if ($periode) {
                $ranges[] = [$periode['mulai'], $periode['selesai']];
            }
        }
        foreach ($bulanFilter as $bulanKe) {
            $periode = $this->getBulanPeriode($dataKapal, (int) $bulanKe);
            if ($periode) {
                $ranges[] = [$periode['mulai'], $periode['selesai']];
            }
        }

        $query->where(function ($q) use ($ranges, $dateColumn) {
            if (empty($ranges)) {
                $q->whereRaw('1 = 0');

                return;
            }
            foreach ($ranges as [$mulai, $selesai]) {
                $q->orWhereBetween($dateColumn, [$mulai->toDateString(), $selesai->toDateString()]);
            }
        });
    }

    /**
     * Label rentang tanggal ringkas ("01 - 07 Mar 2025", "28 Feb - 06 Mar 2025").
     */
    public function formatRange(Carbon $mulai, Carbon $selesai): string
    {
        if ($mulai->isSameMonth($selesai)) {
            return $mulai->format('d').' - '.$selesai->translatedFormat('d M Y');
        }

        if ($mulai->isSameYear($selesai)) {
            return $mulai->translatedFormat('d M').' - '.$selesai->translatedFormat('d M Y');
        }

        return $mulai->translatedFormat('d M Y').' - '.$selesai->translatedFormat('d M Y');
    }
}
