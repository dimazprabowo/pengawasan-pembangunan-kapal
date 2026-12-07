<?php

namespace App\Livewire\MasterData;

use App\Livewire\Traits\HasNotification;
use App\Models\DataKapal;
use App\Models\KurvaSAdendum;
use App\Models\KurvaSAdendumFile;
use App\Services\KontrakPeriodeService;
use App\Services\KurvaSService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Panel Adendum (perpanjangan waktu kontrak) di dalam modal Kurva-S.
 * Kurva-S utama adalah rencana kontrak awal — tidak dapat dihapus dari
 * sini; adendum menambah minggu proyek lanjutan dengan plan per work group
 * yang membagi sisa progress. File lampiran wajib (dokumen adendum resmi).
 */
class KurvaSAdendumManagement extends Component
{
    use AuthorizesRequests, HasNotification, WithFileUploads;

    #[Locked]
    public ?int $dataKapalId = null;

    /** Panel adendum yang sedang dibuka — expand = form edit langsung (pola Kurva-S utama). */
    public ?int $expandedAdendumId = null;

    /** Panel "Tambah Adendum" yang sedang dibuka (collapse tersendiri di bawah adendum terakhir). */
    public bool $creating = false;

    /** Work group form yang sedang di-expand (pola expandedGroupIdx Kurva-S utama). */
    public ?int $expandedGroupId = null;

    /** Adendum di balik form saat ini (null = mode create). */
    public ?int $editingId = null;

    /** Tanggal mulai adendum (Y-m-d) — default lanjutan otomatis, bisa diubah (tidak lebih awal). */
    public ?string $formTanggalMulai = null;

    public ?int $formDurasiHari = null;

    /** Plan form: [work_group_id => [bulan_lokal(1..n) => pct]] — seperti Kurva-S utama (input per bulan). */
    public array $formPlan = [];

    /**
     * Override plan per minggu lokal: [work_group_id => [minggu_lokal => pct]].
     * "Mingguan menang" seperti Kurva-S utama — bulan yang punya nilai
     * mingguan memakai Σ minggunya, sisanya bagi-rata bulanan.
     */
    public array $formPlanMingguan = [];

    /** Panel pembagian mingguan yang sedang dibuka: '{work_group_id}-{bulan_lokal}'. */
    public ?string $expandedFormWeeksKey = null;

    /** Keterangan per baris bulan: [work_group_id => [bulan_lokal => teks]]. */
    public array $formKeterangan = [];

    /**
     * Baris dokumen dinamis — tiap baris = 1 judul dokumen + 1 file
     * (TemporaryUploadedFile). Minimal 1 baris terisi saat create; saat edit
     * baris baru menambah dokumen ke adendum.
     */
    public array $formDocs = [];

    /** Draft override pemetaan minggu lokal → bulan lokal (pola data_kapal.minggu_bulan_map). */
    public array $formMingguBulanMap = [];

    /** Adendum yang diedit adalah yang terakhir (durasi/plan hanya untuk yang terakhir). */
    public bool $formIsLast = true;

    /** Konfirmasi hapus adendum (hanya yang terakhir). */
    public ?int $confirmDeleteId = null;

    /** Toggle modal konfirmasi hapus (entangle x-delete-confirmation-modal). */
    public bool $showDeleteAdendum = false;

    /** Konfirmasi hapus baris dokumen form (index formDocs). */
    public ?int $deletingDocIndex = null;

    public bool $showDeleteDocRow = false;

    /** Konfirmasi hapus file lampiran tersimpan. */
    public ?int $deletingFileId = null;

    public bool $showDeleteFile = false;

    /** Konfirmasi "Bagi Rata ke Mingguan" — {wg_id}-{bulan_lokal}. */
    public ?string $confirmBagiRataKey = null;

    /** Konfirmasi "Hapus Pembagian Mingguan" — {wg_id}-{bulan_lokal}. */
    public ?string $confirmClearWeeksKey = null;

    /**
     * Buka/tutup collapse sebuah adendum — membuka langsung memuat data
     * adendum ke form (edit di tempat, tanpa tombol Edit terpisah).
     */
    public function toggleAdendum(int $id): void
    {
        if ($this->expandedAdendumId === $id) {
            $this->expandedAdendumId = null;
            $this->resetForm();

            return;
        }

        $this->expandedAdendumId = $id;
        $this->creating = false;
        $this->loadAdendumForm($id);
    }

    public function toggleFormGroup(int $workGroupId): void
    {
        $this->expandedGroupId = $this->expandedGroupId === $workGroupId ? null : $workGroupId;
    }

    /** Buka/tutup collapse "Tambah Adendum" di bawah adendum terakhir. */
    public function toggleCreate(): void
    {
        if ($this->creating) {
            $this->creating = false;
            $this->resetForm();

            return;
        }

        $this->creating = true;
        $this->expandedAdendumId = null;
        $this->resetForm();
    }

    /**
     * Muat data sebuah adendum ke state form — dipanggil saat panelnya dibuka.
     */
    private function loadAdendumForm(int $id): void
    {
        $dataKapal = DataKapal::findOrFail($this->dataKapalId);
        $adendum = KurvaSAdendum::where('data_kapal_id', $dataKapal->id)->findOrFail($id);

        $formData = app(KurvaSService::class)->getAdendumFormData($dataKapal);
        $entry = collect($formData['adendums'])->firstWhere('id', $id);

        $this->editingId = $id;
        $this->formIsLast = (bool) $entry['is_last'];
        $this->formTanggalMulai = ($adendum->tanggal_mulai
            ?? app(KontrakPeriodeService::class)->getAdendumDefaultMulai($dataKapal, $id)
        )?->toDateString();
        $this->formDurasiHari = $adendum->durasi_hari;
        $this->formMingguBulanMap = [];
        $this->formPlan = [];
        $this->formPlanMingguan = [];
        $this->formKeterangan = [];
        $this->formDocs = [$this->emptyDocRow()];
        $this->expandedFormWeeksKey = null;

        // Plan/map/keterangan selalu dimuat — adendum non-terakhir menampilkannya
        // read-only (input disabled); penyimpanan hanya mengirim untuk yang terakhir.
        $this->formMingguBulanMap = collect($adendum->minggu_bulan_map ?? [])
            ->mapWithKeys(fn ($b, $w) => [(int) $w => (int) $b])->all();
        foreach ($entry['plan'] as $wgId => $bulans) {
            foreach ($bulans as $local => $pct) {
                $this->formPlan[$wgId][$local] = number_format($pct, 3, ',', '');
            }
        }
        foreach ($entry['plan_mingguan'] ?? [] as $wgId => $minggus) {
            foreach ($minggus as $lokal => $pct) {
                $this->formPlanMingguan[$wgId][$lokal] = number_format($pct, 3, ',', '');
            }
        }
        foreach ($entry['keterangan'] ?? [] as $wgId => $bulans) {
            foreach ($bulans as $local => $ket) {
                $this->formKeterangan[$wgId][$local] = $ket;
            }
        }
    }

    /** Tutup panel yang sedang terbuka (edit maupun create). */
    public function cancelForm(): void
    {
        $this->expandedAdendumId = null;
        $this->creating = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'formTanggalMulai', 'formDurasiHari', 'formPlan', 'formPlanMingguan', 'formKeterangan', 'formDocs', 'formMingguBulanMap', 'formIsLast', 'expandedGroupId', 'expandedFormWeeksKey']);
        $this->formDocs = [$this->emptyDocRow()];
        $dataKapal = DataKapal::find($this->dataKapalId);
        if ($dataKapal) {
            $this->formTanggalMulai = app(KontrakPeriodeService::class)
                ->getAdendumDefaultMulai($dataKapal)?->toDateString();
        }
        $this->resetValidation();
    }

    /**
     * Satu baris dokumen kosong — judul + file sementara Livewire.
     */
    private function emptyDocRow(): array
    {
        return ['judul' => '', 'file' => null];
    }

    public function addDocRow(): void
    {
        $this->formDocs[] = $this->emptyDocRow();
    }

    /**
     * Minta konfirmasi hapus baris dokumen — plek pola remove*Confirmed
     * pada form laporan (x-delete-modal + index tersimpan di state).
     */
    public function requestRemoveDocRow(int $index): void
    {
        $this->deletingDocIndex = $index;
        $this->showDeleteDocRow = true;
    }

    public function removeDocRowConfirmed(): void
    {
        if ($this->deletingDocIndex !== null) {
            unset($this->formDocs[$this->deletingDocIndex]);
            $this->formDocs = array_values($this->formDocs);
        }
        $this->deletingDocIndex = null;
        $this->showDeleteDocRow = false;
    }

    /**
     * Minta konfirmasi hapus file lampiran tersimpan — file fisik ikut
     * dihapus permanen sehingga perlu persetujuan eksplisit user.
     */
    public function requestDeleteFile(int $fileId): void
    {
        $this->deletingFileId = $fileId;
        $this->showDeleteFile = true;
    }

    // ─── Pembagian Mingguan (plek Kurva-S utama) ────────────────────────────

    /**
     * Buka/tutup panel pembagian mingguan sebuah bulan work group. Saat
     * pertama dibuka dan belum ada nilai mingguan, diisi bagi-rata bulanan
     * sebagai titik awal — sama seperti toggleWeeks form utama.
     */
    public function toggleFormWeeks(int $wgId, int $bulanKe): void
    {
        $key = $wgId.'-'.$bulanKe;
        if ($this->expandedFormWeeksKey === $key) {
            $this->expandedFormWeeksKey = null;

            return;
        }

        if (! $this->formHasWeekly($wgId, $bulanKe)) {
            $this->fillFormWeeksFromMonthly($wgId, $bulanKe);
        }

        $this->expandedFormWeeksKey = $key;
    }

    public function requestBagiRataForm(int $wgId, int $bulanKe): void
    {
        $this->confirmBagiRataKey = $wgId.'-'.$bulanKe;
    }

    public function cancelBagiRataForm(): void
    {
        $this->confirmBagiRataKey = null;
    }

    public function confirmBagiRataForm(): void
    {
        if ($this->confirmBagiRataKey !== null) {
            [$wgId, $bulanKe] = array_map('intval', explode('-', $this->confirmBagiRataKey));
            $this->fillFormWeeksFromMonthly($wgId, $bulanKe, true);
        }
        $this->confirmBagiRataKey = null;
    }

    public function requestClearFormWeeks(int $wgId, int $bulanKe): void
    {
        $this->confirmClearWeeksKey = $wgId.'-'.$bulanKe;
    }

    public function cancelClearFormWeeks(): void
    {
        $this->confirmClearWeeksKey = null;
    }

    public function confirmClearFormWeeks(): void
    {
        if ($this->confirmClearWeeksKey !== null) {
            [$wgId, $bulanKe] = array_map('intval', explode('-', $this->confirmClearWeeksKey));
            $this->clearFormWeeks($wgId, $bulanKe);
        }
        $this->confirmClearWeeksKey = null;
    }

    /** Apakah bulan ini punya nilai override mingguan untuk grup tsb. */
    private function formHasWeekly(int $wgId, int $bulanKe): bool
    {
        $bulan = collect($this->formBulanDraft['bulan'])->firstWhere('bulan_ke', $bulanKe);
        if (! $bulan) {
            return false;
        }

        return collect(range($bulan['minggu_dari'], $bulan['minggu_sampai']))
            ->contains(fn ($m) => isset($this->formPlanMingguan[$wgId][$m]));
    }

    /**
     * Isi nilai mingguan sebuah bulan dari pct bulanan dibagi rata
     * (truncate 3 desimal, sisa ke minggu terakhir — aturan Kurva-S utama).
     */
    private function fillFormWeeksFromMonthly(int $wgId, int $bulanKe, bool $force = false): void
    {
        $bulan = collect($this->formBulanDraft['bulan'])->firstWhere('bulan_ke', $bulanKe);
        if (! $bulan) {
            $this->notifyWarning('Minggu untuk bulan ini tidak tersedia — pastikan periode adendum terisi.');

            return;
        }

        if (! $force && $this->formHasWeekly($wgId, $bulanKe)) {
            return;
        }

        $weeks = range($bulan['minggu_dari'], $bulan['minggu_sampai']);
        $pct = (float) str_replace(',', '.', (string) ($this->formPlan[$wgId][$bulanKe] ?? 0));
        $split = app(KurvaSService::class)->splitToWeeks($pct, count($weeks));

        foreach ($weeks as $i => $minggu) {
            $this->formPlanMingguan[$wgId][$minggu] = number_format($split[$i] ?? 0, 3, ',', '');
        }

        if ($force) {
            $this->expandedFormWeeksKey = $wgId.'-'.$bulanKe;
            $this->notifyInfo('Rencana bulan ke-'.$bulanKe.' dibagi rata ke '.count($weeks).' minggu.');
        }
    }

    /** Hapus override mingguan sebuah bulan — kembali ke bagi-rata otomatis. */
    private function clearFormWeeks(int $wgId, int $bulanKe): void
    {
        $bulan = collect($this->formBulanDraft['bulan'])->firstWhere('bulan_ke', $bulanKe);
        if ($bulan) {
            foreach (range($bulan['minggu_dari'], $bulan['minggu_sampai']) as $m) {
                unset($this->formPlanMingguan[$wgId][$m]);
            }
        }
        if ($this->expandedFormWeeksKey === $wgId.'-'.$bulanKe) {
            $this->expandedFormWeeksKey = null;
        }
        $this->notifyInfo('Pembagian mingguan bulan ini dihapus — kembali ke bagi rata otomatis.');
    }

    protected function rules(): array
    {
        return [
            'formTanggalMulai' => ($this->formIsLast ? 'required' : 'nullable').'|date',
            'formDurasiHari' => ($this->formIsLast ? 'required' : 'nullable').'|integer|min:1|max:3650',
            'formPlan' => 'array',
            'formPlan.*.*' => 'nullable|numeric|min:0|max:100',
            'formPlanMingguan' => 'array',
            'formPlanMingguan.*.*' => 'nullable|numeric|min:0|max:100',
            'formKeterangan' => 'array',
            'formKeterangan.*.*' => 'nullable|string|max:500',
            'formMingguBulanMap' => 'array',
            'formDocs' => 'array',
            'formDocs.*.judul' => 'required|string|max:255',
            'formDocs.*.file' => file_upload_validation_rule('kurva_s_adendum_file', true),
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'formTanggalMulai' => 'tanggal mulai',
            'formDurasiHari' => 'tambahan waktu (hari)',
            'formPlan.*.*' => 'rencana per bulan',
            'formPlanMingguan.*.*' => 'rencana per minggu',
            'formKeterangan.*.*' => 'keterangan',
            'formDocs.*.judul' => 'judul dokumen',
            'formDocs.*.file' => 'file dokumen',
        ];
    }

    /**
     * Preview bulan & minggu adendum dari draft form (durasi + override map).
     * Kolom grid plan mengikuti Kurva-S utama: input per bulan.
     *
     * @return array{bulan: array, weeks: array}
     */
    public function getFormBulanDraftProperty(): array
    {
        $dataKapal = DataKapal::find($this->dataKapalId);
        if (! $dataKapal || ! $this->formDurasiHari) {
            return ['bulan' => [], 'weeks' => []];
        }

        return app(KontrakPeriodeService::class)->getAdendumBulanDraft(
            $dataKapal,
            $this->editingId,
            (int) $this->formDurasiHari,
            $this->formMingguBulanMap,
            $this->formTanggalMulai ? Carbon::parse($this->formTanggalMulai) : null
        );
    }

    /**
     * Pindahkan minggu batas sebuah bulan adendum ke bulan tetangganya —
     * aturan sama seperti moveWeek Kurva-S utama (hanya minggu irisan dua
     * bulan kalender, di batas bulan, sumber menyisakan ≥1 minggu).
     */
    public function moveAdendumWeek(int $mingguLokal, string $direction): void
    {
        $draft = $this->formBulanDraft;
        $weeks = collect($draft['weeks'])->keyBy('minggu_lokal');
        $week = $weeks[$mingguLokal] ?? null;

        // Hanya minggu yang beririsan dua bulan kalender yang punya alternatif.
        if (! $week || $week['mulai']->format('Y-m') === $week['selesai']->format('Y-m')) {
            return;
        }

        $bulanList = collect($draft['bulan']);
        $src = $bulanList->first(fn ($b) => $mingguLokal >= $b['minggu_dari'] && $mingguLokal <= $b['minggu_sampai']);
        if (! $src) {
            return;
        }

        $targetKe = $direction === 'prev' ? $src['bulan_ke'] - 1 : $src['bulan_ke'] + 1;
        $isBoundary = $direction === 'prev' ? $mingguLokal === $src['minggu_dari'] : $mingguLokal === $src['minggu_sampai'];
        if (! $isBoundary || $src['total_minggu'] <= 1 || ! $bulanList->firstWhere('bulan_ke', $targetKe)) {
            return;
        }

        $this->formMingguBulanMap[$mingguLokal] = $targetKe;
        $this->normalizeFormMingguBulanMap();
        // Nilai mingguan mengikuti nomor minggunya (key = minggu_lokal) —
        // hanya panel pembagian yang ditutup agar tampil di bulan barunya.
        $this->expandedFormWeeksKey = null;
    }

    /**
     * Kembalikan pemetaan minggu→bulan adendum ke pengelompokan otomatis.
     */
    public function resetAdendumMingguMap(): void
    {
        $this->formMingguBulanMap = [];
        $this->expandedFormWeeksKey = null;
        $this->notifyInfo('Pemetaan minggu→bulan dikembalikan ke pengelompokan otomatis.');
    }

    /**
     * Buang entri map yang setara pengelompokan default — tersimpan hanya deviasi nyata.
     */
    private function normalizeFormMingguBulanMap(): void
    {
        $dataKapal = DataKapal::find($this->dataKapalId);
        if (! $dataKapal) {
            return;
        }

        $default = app(KontrakPeriodeService::class)->getAdendumBulanDraft(
            $dataKapal, $this->editingId, (int) $this->formDurasiHari, null,
            $this->formTanggalMulai ? Carbon::parse($this->formTanggalMulai) : null
        )['bulan'];

        $defaultAssign = [];
        foreach ($default as $b) {
            for ($w = $b['minggu_dari']; $w <= $b['minggu_sampai']; $w++) {
                $defaultAssign[$w] = $b['bulan_ke'];
            }
        }

        $this->formMingguBulanMap = collect($this->formMingguBulanMap)
            ->mapWithKeys(fn ($b, $w) => [(int) $w => (int) $b])
            ->filter(fn ($target, $w) => isset($defaultAssign[$w]) && $defaultAssign[$w] !== $target)
            ->all();
    }

    public function saveAdendum(KurvaSService $service): void
    {
        $dataKapal = DataKapal::findOrFail($this->dataKapalId);
        $this->authorize('managekurvaSRencana', $dataKapal);

        $this->pruneEmptyDocRows();
        $this->normalizeNumericInputs();
        $this->pruneOutOfRangeWeeks();

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);
            throw $e;
        }

        if ($this->editingId === null && $this->filledDocRows() === []) {
            $e = ValidationException::withMessages([
                'formDocs' => 'Wajib melampirkan minimal 1 dokumen adendum (judul + file).',
            ]);
            $this->notifyValidationError($e);
            throw $e;
        }

        try {
            // Periode/pemetaan/plan hanya dikirim untuk adendum terakhir —
            // adendum lama menyimpan dokumennya saja (guard server-side sama).
            $payload = ['id' => $this->editingId];
            if ($this->formIsLast) {
                $payload += [
                    'tanggal_mulai' => $this->formTanggalMulai,
                    'durasi_hari' => $this->formDurasiHari,
                    'minggu_bulan_map' => $this->formMingguBulanMap,
                    'plan' => $this->formPlan,
                    'plan_mingguan' => $this->formPlanMingguan,
                    'keterangan' => $this->formKeterangan,
                ];
            }

            $adendum = $service->saveAdendum($dataKapal, $payload);

            $docs = $this->filledDocRows();
            if ($docs !== []) {
                $service->addAdendumFiles($adendum, $docs);
            }

            $this->expandedAdendumId = $adendum->id;
            $this->creating = false;
            $this->loadAdendumForm($adendum->id);
            $this->notifySuccess('Adendum berhasil disimpan.');
        } catch (AuthorizationException) {
            $this->notifyError('Anda tidak memiliki izin untuk mengatur Kurva S.');
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);
        } catch (\Exception $e) {
            \Log::error('Simpan adendum gagal', ['data_kapal_id' => $this->dataKapalId, 'error' => $e->getMessage()]);
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    /**
     * Input desimal ditulis dengan koma (format Indonesia) — normalisasi ke
     * titik sebelum validasi/penyimpanan agar aturan `numeric` tetap berlaku.
     */
    private function normalizeNumericInputs(): void
    {
        foreach (['formPlan', 'formPlanMingguan'] as $prop) {
            foreach ($this->{$prop} as $wgId => $vals) {
                foreach ((array) $vals as $k => $v) {
                    if (is_string($v)) {
                        $this->{$prop}[$wgId][$k] = str_replace(',', '.', $v);
                    }
                }
            }
        }
    }

    /**
     * Buang override mingguan yang jatuh di luar cakupan minggu draft saat
     * ini (mis. durasi diperkecil) — key-nya nomor minggu lokal.
     */
    private function pruneOutOfRangeWeeks(): void
    {
        $maxMinggu = collect($this->formBulanDraft['weeks'])->max('minggu_lokal') ?? 0;
        foreach ($this->formPlanMingguan as $wgId => $minggus) {
            foreach (array_keys((array) $minggus) as $m) {
                if ((int) $m < 1 || (int) $m > $maxMinggu) {
                    unset($this->formPlanMingguan[$wgId][$m]);
                }
            }
        }
    }

    /**
     * Buang baris dokumen yang benar-benar kosong (tanpa judul & file)
     * sebelum validasi — baris sisa "Tambah Dokumen" tidak ikut divalidasi.
     */
    private function pruneEmptyDocRows(): void
    {
        $this->formDocs = array_values(array_filter(
            $this->formDocs,
            fn ($d) => $d['file'] !== null || trim((string) ($d['judul'] ?? '')) !== ''
        ));
    }

    /**
     * Baris dokumen siap simpan dalam bentuk entri addAdendumFiles.
     *
     * @return array<int,array{judul:string,file:mixed}>
     */
    private function filledDocRows(): array
    {
        return array_values(array_filter(
            $this->formDocs,
            fn ($d) => $d['file'] !== null
        ));
    }

    public function requestDeleteAdendum(int $id): void
    {
        $this->confirmDeleteId = $id;
        $this->showDeleteAdendum = true;
    }

    public function deleteAdendum(KurvaSService $service): void
    {
        $dataKapal = DataKapal::findOrFail($this->dataKapalId);
        $this->authorize('managekurvaSRencana', $dataKapal);
        $adendum = KurvaSAdendum::where('data_kapal_id', $dataKapal->id)
            ->findOrFail($this->confirmDeleteId);

        try {
            $service->deleteAdendum($adendum);
            if ($this->expandedAdendumId === $adendum->id) {
                $this->expandedAdendumId = null;
            }
            $this->notifySuccess('Adendum berhasil dihapus.');
        } catch (ValidationException $e) {
            $this->notifyWarning($e->getMessage());
        } catch (\Exception $e) {
            \Log::error('Hapus adendum gagal', ['adendum_id' => $adendum->id, 'error' => $e->getMessage()]);
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        } finally {
            $this->confirmDeleteId = null;
            $this->showDeleteAdendum = false;
        }
    }

    public function deleteFileConfirmed(): void
    {
        $this->showDeleteFile = false;
        $fileId = $this->deletingFileId;
        $this->deletingFileId = null;
        if (! $fileId) {
            return;
        }

        $dataKapal = DataKapal::findOrFail($this->dataKapalId);
        $this->authorize('managekurvaSRencana', $dataKapal);

        $file = KurvaSAdendumFile::whereHas('adendum', fn ($q) => $q->where('data_kapal_id', $dataKapal->id))
            ->findOrFail($fileId);

        try {
            app(KurvaSService::class)->deleteAdendumFile($file);
            $this->notifySuccess('File adendum dihapus.');
        } catch (\Exception $e) {
            \Log::error('Hapus file adendum gagal', ['file_id' => $fileId, 'error' => $e->getMessage()]);
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    public function render()
    {
        $dataKapal = $this->dataKapalId ? DataKapal::find($this->dataKapalId) : null;

        return view('livewire.master-data.kurva-s-adendum-management', [
            'formData' => $dataKapal ? app(KurvaSService::class)->getAdendumFormData($dataKapal) : null,
        ]);
    }
}
