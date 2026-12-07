<?php

namespace App\Services;

use App\Enums\DataKapalStatus;
use App\Exports\KurvaSTemplateExport;
use App\Imports\KurvaSRencanaImport;
use App\Imports\KurvaSTemplateImport;
use App\Models\DataKapal;
use App\Models\KurvaSRencana;
use App\Models\KurvaSWorkGroup;
use App\Traits\SortsQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Maatwebsite\Excel\Facades\Excel;

class DataKapalService
{
    use SortsQuery;

    /**
     * @param  int|null  $folderScope  Scope folder: int = di dalam folder tsb;
     *                                 null = global lintas folder (semua proyek
     *                                 wajib berada di dalam folder).
     */
    public function getFiltered(
        string $search = '',
        string $statusFilter = '',
        ?int $ownerFilter = null,
        ?int $galanganFilter = null,
        int $perPage = 15,
        ?string $sortField = null,
        string $sortDir = 'asc',
        ?int $folderScope = null
    ): LengthAwarePaginator {
        $query = DataKapal::with(['owner', 'galangan', 'createdBy:id,name', 'updatedBy:id,name',
            'kurvaSAdendums:id,data_kapal_id,nomor,tanggal_mulai,durasi_hari'])
            ->withCount(['laporanHarian', 'kurvaSAdendums'])
            ->when($folderScope !== null, fn ($q) => $q->where('proyek_folder_id', $folderScope));

        $this->applyFilters($query, $search, $statusFilter, $ownerFilter, $galanganFilter);

        $this->applySorting($query, [
            'nama' => 'data_kapal.nama',
            'laporan_harian_count' => 'laporan_harian_count',
            'kurva_s_adendums_count' => 'kurva_s_adendums_count',
            'status' => 'data_kapal.status',
            'updated_at' => 'data_kapal.updated_at',
        ], $sortField, $sortDir, 'nama', 'asc', 'data_kapal.id');

        return $query->paginate($perPage);
    }

    /**
     * Predicate search + filter halaman Data Proyek — dipakai getFiltered dan
     * penghitung "matched" pada strip folder (ProyekFolderService).
     */
    public function applyFilters($query, string $search = '', string $statusFilter = '', ?int $ownerFilter = null, ?int $galanganFilter = null): void
    {
        $query
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('nama', 'like', "%{$search}%")
                        ->orWhere('kode', 'like', "%{$search}%")
                        ->orWhere('deskripsi', 'like', "%{$search}%")
                        ->orWhereHas('owner', function ($q) use ($search) {
                            $q->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            })
            ->when($statusFilter !== null && $statusFilter !== '', function ($q) use ($statusFilter) {
                $q->where('status', $statusFilter);
            })
            ->when($ownerFilter, function ($q) use ($ownerFilter) {
                $q->where('owner_id', $ownerFilter);
            })
            ->when($galanganFilter, function ($q) use ($galanganFilter) {
                $q->where('galangan_id', $galanganFilter);
            });
    }

    public function create(array $data): DataKapal
    {
        $data['spesifikasi'] = $this->normalizeSpesifikasi($data['spesifikasi'] ?? null);

        return DataKapal::create($data);
    }

    public function update(DataKapal $dataKapal, array $data): bool
    {
        $data['spesifikasi'] = $this->normalizeSpesifikasi($data['spesifikasi'] ?? null);

        return $dataKapal->update($data);
    }

    /**
     * Normalisasi input spesifikasi dinamis:
     * buang baris kosong, trim nilai, hapus key internal (row_key), reindex.
     */
    private function normalizeSpesifikasi(?array $rows): ?array
    {
        if (empty($rows)) {
            return null;
        }

        $normalized = collect($rows)
            ->map(fn ($row) => [
                'item' => trim((string) ($row['item'] ?? '')),
                'keterangan' => trim((string) ($row['keterangan'] ?? '')),
            ])
            ->filter(fn ($row) => $row['item'] !== '' || $row['keterangan'] !== '')
            ->values()
            ->all();

        return $normalized === [] ? null : $normalized;
    }

    /**
     * Duplikat data kapal: semua kolom master ikut (kode regenerate unik,
     * user stamps diisi user saat ini), file template di-copy ke path baru
     * agar independen dari sumber, dan opsional rencana Kurva-S.
     *
     * Yang TIDAK ikut (riwayat/operasional per proyek): laporan harian/
     * mingguan/bulanan/NC, register proyek (drawing, vendor, material,
     * pengujian, rapat), progress aktual Kurva-S, dan mapping CCTV.
     */
    public function clone(DataKapal $source, array $options): DataKapal
    {
        return DB::transaction(function () use ($source, $options) {
            $clone = $source->replicate(['kode', 'created_by', 'updated_by']);
            $clone->nama = trim($options['nama']);
            $clone->proyek_folder_id = $options['proyek_folder_id'];

            // Template disimpan dulu kosong — file di-copy setelah id clone ada
            $templatePaths = [];
            foreach (array_keys(DataKapal::TEMPLATE_TIPES) as $tipe) {
                $column = 'template_path_'.$tipe;
                $templatePaths[$column] = $source->$column;
                $clone->$column = null;
            }
            $clone->save();

            foreach ($templatePaths as $column => $path) {
                $newPath = $this->cloneTemplateFile($path, $clone);
                if ($newPath) {
                    $clone->update([$column => $newPath]);
                }
            }

            if ($options['with_kurva_s'] ?? false) {
                $this->cloneKurvaS($source, $clone);
            }

            return $clone->fresh();
        });
    }

    /**
     * Copy file template ke path baru milik clone — path sumber tidak dipakai
     * bersama agar hapus template di salah satu tidak merusak yang lain.
     */
    private function cloneTemplateFile(?string $path, DataKapal $clone): ?string
    {
        if (! $path || ! Storage::disk()->exists($path)) {
            return null;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $newPath = dirname($path).'/template-'.$clone->id.'-'.time().'.'.$extension;
        Storage::disk()->copy($path, $newPath);

        return $newPath;
    }

    /**
     * Clone rencana Kurva-S (work group + rencana bulanan & mingguan).
     * Progress aktual tidak ikut — melekat pada laporan sumber.
     */
    private function cloneKurvaS(DataKapal $source, DataKapal $clone): void
    {
        $source->loadMissing(['kurvaSWorkGroups.kurvaSRencana', 'kurvaSWorkGroups.kurvaSRencanaMingguan']);

        foreach ($source->kurvaSWorkGroups as $workGroup) {
            $newWorkGroup = $clone->kurvaSWorkGroups()->create(
                $workGroup->only(['nama', 'bobot', 'sort_order'])
            );

            foreach ($workGroup->kurvaSRencana as $rencana) {
                $newWorkGroup->kurvaSRencana()->create(
                    $rencana->only(['bulan_ke', 'pct_rencana', 'keterangan'])
                );
            }

            foreach ($workGroup->kurvaSRencanaMingguan as $rencanaMingguan) {
                $newWorkGroup->kurvaSRencanaMingguan()->create(
                    $rencanaMingguan->only(['minggu_ke', 'pct_rencana'])
                );
            }
        }
    }

    public function delete(DataKapal $dataKapal): bool
    {
        return $dataKapal->delete();
    }

    public function toggleStatus(DataKapal $dataKapal): bool
    {
        $newStatus = $dataKapal->status === DataKapalStatus::Active
            ? DataKapalStatus::Inactive
            : DataKapalStatus::Active;

        return $dataKapal->update(['status' => $newStatus]);
    }

    public function uploadTemplate(DataKapal $dataKapal, TemporaryUploadedFile $file, string $tipe = 'harian'): bool
    {
        $column = $this->templateColumn($tipe);

        // Delete old template if exists
        if ($dataKapal->$column && Storage::disk()->exists($dataKapal->$column)) {
            Storage::disk()->delete($dataKapal->$column);
        }

        // Store new template in specific folder based on tipe
        $folder = 'templates/laporan-'.$tipe;
        $filename = 'template-'.$dataKapal->id.'-'.time().'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs($folder, $filename);

        return $dataKapal->update([$column => $path]);
    }

    public function deleteTemplate(DataKapal $dataKapal, string $tipe): bool
    {
        $column = $this->templateColumn($tipe);
        if ($dataKapal->$column && Storage::disk()->exists($dataKapal->$column)) {
            Storage::disk()->delete($dataKapal->$column);
        }

        return $dataKapal->update([$column => null]);
    }

    /**
     * Kolom template_path_{tipe} — tipe wajib ada di DataKapal::TEMPLATE_TIPES
     * (nama kolom dibangun dari input, jangan biarkan bebas).
     */
    private function templateColumn(string $tipe): string
    {
        if (! array_key_exists($tipe, DataKapal::TEMPLATE_TIPES)) {
            throw new \InvalidArgumentException("Jenis template tidak dikenal: {$tipe}");
        }

        return 'template_path_'.$tipe;
    }

    public function downloadTemplate(DataKapal $dataKapal, string $tipe): ?string
    {
        if (! $dataKapal->hasTemplate($tipe)) {
            return null;
        }

        return $dataKapal->getTemplateFullPath($tipe);
    }

    public function downloadDefaultTemplate(string $tipe = 'harian'): ?string
    {
        $this->templateColumn($tipe);
        $templatePath = 'templates/laporan-'.$tipe.'/template-laporan-'.$tipe.'.docx';
        $files = app(FilePathService::class);

        if (! $files->exists($templatePath)) {
            return null;
        }

        return $files->localPath($templatePath);
    }

    public function exportKurvaSTemplate(DataKapal $dataKapal, bool $withData = true)
    {
        $prefix = $withData ? 'kurva-s-data' : 'kurva-s-template-kosong';
        $filename = $prefix.'-'.\Str::slug($dataKapal->nama).'-'.now()->format('Y-m-d-His').'.xlsx';

        return Excel::download(
            new KurvaSTemplateExport($dataKapal, $withData),
            $filename
        );
    }

    public function importKurvaSTemplate(DataKapal $dataKapal, TemporaryUploadedFile $file): array
    {
        DB::beginTransaction();

        try {
            $import = new KurvaSTemplateImport($dataKapal);
            Excel::import($import, $file->getRealPath());

            if ($import->hasErrors()) {
                DB::rollBack();

                return [
                    'success' => false,
                    'errors' => $import->getErrors(),
                ];
            }

            $rencanaImport = $import->sheets()['Rencana'];

            if (! ($rencanaImport instanceof KurvaSRencanaImport)) {
                DB::rollBack();

                return [
                    'success' => false,
                    'errors' => ['Format file tidak valid. Pastikan menggunakan template yang benar.'],
                ];
            }

            $workGroupsData = $import->getRencanaData();

            if (empty($workGroupsData)) {
                DB::rollBack();

                return [
                    'success' => false,
                    'errors' => ['Tidak ada data work group yang valid untuk diimport.'],
                ];
            }

            // Guard: rencana tidak boleh melebihi total bulan kontrak
            if ($dataKapal->hasPelaksanaan()) {
                $totalBulanKontrak = app(KontrakPeriodeService::class)->getTotalBulan($dataKapal);
                $maxBulanImport = 0;
                foreach ($workGroupsData as $wgData) {
                    foreach ($wgData['monthly_data'] ?? [] as $rencana) {
                        $maxBulanImport = max($maxBulanImport, (int) ($rencana['bulan_ke'] ?? 0));
                    }
                }
                if ($maxBulanImport > $totalBulanKontrak) {
                    DB::rollBack();

                    return [
                        'success' => false,
                        'errors' => ["Import ditolak: template berisi hingga bulan ke-{$maxBulanImport}, melebihi total {$totalBulanKontrak} bulan kontrak."],
                    ];
                }
            }

            KurvaSRencana::whereHas('workGroup', function ($q) use ($dataKapal) {
                $q->where('data_kapal_id', $dataKapal->id);
            })->delete();

            KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)->delete();

            $now = now();
            foreach ($workGroupsData as $wgName => $wgData) {
                $workGroup = KurvaSWorkGroup::create([
                    'data_kapal_id' => $dataKapal->id,
                    'nama' => $wgName,
                    'bobot' => $wgData['bobot'],
                    'sort_order' => $wgData['sort_order'],
                ]);

                if (isset($wgData['monthly_data'])) {
                    $rencanaInsert = [];
                    foreach ($wgData['monthly_data'] as $rencana) {
                        $rencanaInsert[] = [
                            'work_group_id' => $workGroup->id,
                            'bulan_ke' => $rencana['bulan_ke'],
                            'pct_rencana' => $rencana['pct_rencana'],
                            'keterangan' => $rencana['keterangan'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if (! empty($rencanaInsert)) {
                        KurvaSRencana::insert($rencanaInsert);
                    }
                }
            }

            DB::commit();

            return [
                'success' => true,
                'message' => 'Data Kurva S berhasil diimport! Total work groups: '.count($workGroupsData),
                'work_groups_count' => count($workGroupsData),
            ];

        } catch (\Exception $e) {
            DB::rollBack();

            return [
                'success' => false,
                'errors' => ['Terjadi kesalahan saat import: '.$e->getMessage()],
            ];
        }
    }
}
