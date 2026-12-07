<?php

namespace App\Livewire\MasterData;

use App\Enums\DataKapalStatus;
use App\Exports\DataKapalExport;
use App\Livewire\Traits\HasNotification;
use App\Livewire\Traits\HasTableSorting;
use App\Models\DataKapal;
use App\Models\DrawingRegister;
use App\Models\Galangan;
use App\Models\Owner;
use App\Models\ProyekFolder;
use App\Services\DataKapalService;
use App\Services\ProyekFolderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class DataKapalManagement extends Component
{
    use AuthorizesRequests, HasNotification, WithFileUploads, WithPagination;
    use HasTableSorting;

    protected $paginationTheme = 'tailwind';

    public $search = '';

    public $statusFilter = '';

    public $ownerFilter = '';

    public $galanganFilter = '';

    public int $perPage = 10;

    public $showDeleteModal = false;

    public $deletingDataKapalId;

    public $deletingDataKapalNama;

    // Template upload modal states
    public $showTemplateUploadModal = false;

    public $uploadingDataKapalId;

    public $uploadingTemplateTipe;

    public $template_file;

    // Template download modal state
    public $showDownloadTemplateModal = false;

    // Template delete modal states
    public $showDeleteTemplateModal = false;

    public $deletingTemplateDataKapalId;

    public $deletingTemplateTipe;

    // Kurva S import/export modal states
    public $showKurvaSImportModal = false;

    public $kurvaSDataKapalId;

    public $kurvaS_file;

    /** Folder aktif — null berarti root (grid kartu folder). */
    public ?int $folderId = null;

    /** Folder aktif di query string sebagai ciphertext (persist saat refresh). */
    #[Url(as: 'folder')]
    public ?string $folderKey = null;

    // State modal tambah/ubah folder
    public $showFolderModal = false;

    public ?int $editingFolderId = null;

    public string $folderName = '';

    // State modal hapus folder
    public $showDeleteFolderModal = false;

    public ?int $deletingFolderId = null;

    public string $deletingFolderName = '';

    // State modal pindah proyek ke folder (folder tujuan wajib)
    public $showMoveModal = false;

    public ?int $movingDataKapalId = null;

    public string $movingDataKapalNama = '';

    public string $moveFolderId = '';

    // State modal duplikat proyek (clone)
    public $showCloneModal = false;

    public ?int $cloningDataKapalId = null;

    public string $cloningDataKapalNama = '';

    public string $cloneNama = '';

    public string $cloneFolderId = '';

    public bool $cloneKurvaS = false;

    public int $cloningKurvaSCount = 0;

    public function mount()
    {
        $this->authorize('viewAny', DataKapal::class);
        $this->folderId = $this->resolveFolderKey();
        if ($this->folderKey && ! $this->folderId) {
            $this->folderKey = null; // ciphertext invalid/folder sudah dihapus
        }
    }

    /**
     * Resolve folderId dari ciphertext pada query string.
     * Tampered/expired -> null (fallback ke root).
     */
    private function resolveFolderKey(): ?int
    {
        if (! $this->folderKey) {
            return null;
        }

        try {
            $id = (int) Crypt::decryptString($this->folderKey);
        } catch (\Throwable $e) {
            return null;
        }

        return ProyekFolder::whereKey($id)->exists() ? $id : null;
    }

    /**
     * Ada kriteria pencarian/filter aktif — di root, tabel proyek tetap
     * ditampilkan sebagai hasil lintas folder.
     */
    protected function hasCriteria(): bool
    {
        return $this->search !== '' || $this->statusFilter !== ''
            || $this->ownerFilter !== '' || $this->galanganFilter !== '';
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    public function updatingOwnerFilter()
    {
        $this->resetPage();
    }

    public function updatingGalanganFilter()
    {
        $this->resetPage();
    }

    public function updatingPerPage()
    {
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->reset(['search', 'ownerFilter', 'galanganFilter', 'statusFilter', 'perPage']);
        $this->resetPage();
    }

    public function create()
    {
        $this->authorize('create', DataKapal::class);

        // Di dalam folder: proyek baru otomatis masuk folder ini (prefill form).
        $params = $this->folderKey ? ['folder' => $this->folderKey] : [];

        return $this->redirect(route('master-data.data-kapal.create', $params), navigate: true);
    }

    public function edit($id)
    {
        $dataKapal = DataKapal::findOrFail($id);
        $this->authorize('update', $dataKapal);

        return $this->redirect(route('master-data.data-kapal.edit', $dataKapal), navigate: true);
    }

    public function proyek($id)
    {
        $dataKapal = DataKapal::findOrFail($id);
        $this->authorize('viewAny', DrawingRegister::class);

        return $this->redirect(route('master-data.data-kapal.proyek', $dataKapal), navigate: true);
    }

    // -----------------------------------------------------------------
    //  Folder Proyek
    // -----------------------------------------------------------------

    public function openFolder($id)
    {
        $folder = ProyekFolder::findOrFail($id);
        $this->authorize('view', $folder);
        $this->folderId = $folder->id;
        $this->folderKey = $folder->getRouteKey();
        $this->resetPage();
    }

    public function backToRoot()
    {
        $this->folderId = null;
        $this->folderKey = null;
        $this->resetPage();
    }

    public function createFolder()
    {
        $this->authorize('create', ProyekFolder::class);
        $this->editingFolderId = null;
        $this->folderName = '';
        $this->resetValidation('folderName');
        $this->showFolderModal = true;
    }

    public function editFolder($id)
    {
        $folder = ProyekFolder::findOrFail($id);
        $this->authorize('update', $folder);
        $this->editingFolderId = $folder->id;
        $this->folderName = $folder->name;
        $this->resetValidation('folderName');
        $this->showFolderModal = true;
    }

    public function saveFolder(ProyekFolderService $service)
    {
        try {
            $this->validate([
                'folderName' => [
                    'required', 'string', 'max:255',
                    'unique:proyek_folders,name'.($this->editingFolderId ? ','.$this->editingFolderId : ''),
                ],
            ], [], ['folderName' => 'nama folder']);
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);

            throw $e;
        }

        try {
            if ($this->editingFolderId) {
                $folder = ProyekFolder::findOrFail($this->editingFolderId);
                $this->authorize('update', $folder);
                $service->update($folder, ['name' => $this->folderName]);
                $this->notifySuccess('Folder berhasil diubah!');
            } else {
                $this->authorize('create', ProyekFolder::class);
                $service->create(['name' => $this->folderName]);
                $this->notifySuccess('Folder berhasil dibuat!');
            }
            $this->closeFolderModal();
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk mengelola folder.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    public function closeFolderModal()
    {
        $this->showFolderModal = false;
        $this->editingFolderId = null;
        $this->folderName = '';
        $this->resetValidation('folderName');
    }

    public function confirmDeleteFolder($id)
    {
        $folder = ProyekFolder::findOrFail($id);
        $this->authorize('delete', $folder);

        // Folder berisi proyek tidak bisa dihapus — warning langsung,
        // tidak perlu buka modal konfirmasi yang pasti gagal.
        if ($folder->dataKapal()->exists()) {
            $count = $folder->dataKapal()->count();
            $this->notifyWarning("Folder {$folder->name} tidak dapat dihapus karena masih berisi {$count} proyek. Pindahkan proyek ke folder lain terlebih dahulu.");

            return;
        }

        $this->deletingFolderId = $folder->id;
        $this->deletingFolderName = $folder->name;
        $this->showDeleteFolderModal = true;
    }

    public function deleteFolder(ProyekFolderService $service)
    {
        try {
            $folder = ProyekFolder::findOrFail($this->deletingFolderId);
            $this->authorize('delete', $folder);
            $service->delete($folder);
            $this->notifySuccess('Folder berhasil dihapus!');
            $this->showDeleteFolderModal = false;
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak dapat menghapus folder ini.');
        } catch (\RuntimeException $e) {
            $this->notifyWarning($e->getMessage());
            $this->showDeleteFolderModal = false;
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    public function openMoveModal($id)
    {
        $dataKapal = DataKapal::findOrFail($id);
        $this->authorize('update', $dataKapal);
        $this->movingDataKapalId = $dataKapal->id;
        $this->movingDataKapalNama = $dataKapal->nama;
        $this->moveFolderId = (string) $dataKapal->proyek_folder_id;
        $this->showMoveModal = true;
    }

    public function saveMove(ProyekFolderService $service)
    {
        try {
            $this->validate([
                'moveFolderId' => 'required|exists:proyek_folders,id',
            ], [], ['moveFolderId' => 'folder tujuan']);
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);

            throw $e;
        }

        try {
            $folder = ProyekFolder::findOrFail((int) $this->moveFolderId);

            $dataKapal = DataKapal::findOrFail($this->movingDataKapalId);
            $this->authorize('update', $dataKapal);

            $service->moveProyek($dataKapal, $folder);
            $this->showMoveModal = false;
            $this->notifySuccess("Proyek {$dataKapal->nama} dipindahkan ke folder {$folder->name}.");
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak dapat memindahkan proyek ini.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    public function closeMoveModal()
    {
        $this->showMoveModal = false;
        $this->movingDataKapalId = null;
        $this->movingDataKapalNama = '';
        $this->moveFolderId = '';
    }

    // -----------------------------------------------------------------
    //  Duplikat proyek (clone)
    // -----------------------------------------------------------------

    public function openCloneModal($id)
    {
        $dataKapal = DataKapal::findOrFail($id);
        $this->authorize('create', DataKapal::class);
        $this->cloningDataKapalId = $dataKapal->id;
        $this->cloningDataKapalNama = $dataKapal->nama;
        $this->cloneNama = $dataKapal->nama.' (Salinan)';
        $this->cloneFolderId = (string) $dataKapal->proyek_folder_id;
        $this->cloneKurvaS = false;
        $this->cloningKurvaSCount = $dataKapal->kurvaSWorkGroups()->count();
        $this->showCloneModal = true;
    }

    public function closeCloneModal()
    {
        $this->showCloneModal = false;
        $this->cloningDataKapalId = null;
        $this->cloningDataKapalNama = '';
        $this->cloneNama = '';
        $this->cloneFolderId = '';
        $this->cloneKurvaS = false;
        $this->cloningKurvaSCount = 0;
    }

    public function saveClone(DataKapalService $service)
    {
        try {
            $this->validate([
                'cloneNama' => 'required|string|max:255',
                'cloneFolderId' => 'required|exists:proyek_folders,id',
            ], [], [
                'cloneNama' => 'nama kapal baru',
                'cloneFolderId' => 'folder tujuan',
            ]);
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);

            throw $e;
        }

        try {
            $source = DataKapal::findOrFail($this->cloningDataKapalId);
            $this->authorize('create', DataKapal::class);

            $clone = $service->clone($source, [
                'nama' => $this->cloneNama,
                'proyek_folder_id' => (int) $this->cloneFolderId,
                'with_kurva_s' => $this->cloneKurvaS,
            ]);

            $this->closeCloneModal();
            $this->notifySuccess("Proyek {$source->nama} diduplikasi menjadi {$clone->nama} ({$clone->kode}).");
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak dapat menduplikasi proyek.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    /**
     * Opsi folder untuk modal pindah/duplikat proyek.
     */
    public function getFolderOptionsProperty(): array
    {
        return ProyekFolder::orderBy('name')->get()->map(fn ($f) => [
            'value' => (string) $f->id,
            'label' => $f->name,
        ])->toArray();
    }

    public function confirmDelete($id)
    {
        $dataKapal = DataKapal::findOrFail($id);
        $this->deletingDataKapalId = $dataKapal->id;
        $this->deletingDataKapalNama = $dataKapal->nama;
        $this->showDeleteModal = true;
    }

    public function delete(DataKapalService $service)
    {
        try {
            $dataKapal = DataKapal::findOrFail($this->deletingDataKapalId);
            $this->authorize('delete', $dataKapal);

            $service->delete($dataKapal);
            $this->notifySuccess('Kapal berhasil dihapus! Laporan terkait akan di-set null.');
            $this->showDeleteModal = false;
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak dapat menghapus proyek ini.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan: '.$e->getMessage());
        }
    }

    public function toggleStatus($id, DataKapalService $service)
    {
        try {
            $dataKapal = DataKapal::findOrFail($id);
            $this->authorize('toggleStatus', $dataKapal);

            $service->toggleStatus($dataKapal);

            $status = $dataKapal->fresh()->status->label();
            $this->notifySuccess("Status proyek berhasil diubah menjadi {$status}!");
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk mengubah status proyek.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan: '.$e->getMessage());
        }
    }

    public function exportExcel()
    {
        $this->authorize('exportExcel', DataKapal::class);

        return Excel::download(
            new DataKapalExport($this->search, $this->statusFilter, $this->ownerFilter, $this->folderId),
            'data-kapal-'.now()->format('Y-m-d-His').'.xlsx'
        );
    }

    public function exportPdf(DataKapalService $service)
    {
        $this->authorize('exportPdf', DataKapal::class);

        $dataKapalList = DataKapal::with('owner')
            ->withCount('laporanHarian')
            ->when($this->folderId !== null, fn ($q) => $q->where('proyek_folder_id', $this->folderId))
            ->when($this->search, function ($q) {
                $q->where(function ($q) {
                    $q->where('nama', 'like', "%{$this->search}%")
                        ->orWhere('kode', 'like', "%{$this->search}%")
                        ->orWhere('deskripsi', 'like', "%{$this->search}%")
                        ->orWhereHas('owner', function ($q) {
                            $q->where('name', 'like', "%{$this->search}%")
                                ->orWhere('code', 'like', "%{$this->search}%");
                        });
                });
            })
            ->when($this->statusFilter !== null && $this->statusFilter !== '', function ($q) {
                $q->where('status', $this->statusFilter);
            })
            ->when($this->ownerFilter, function ($q) {
                $q->where('owner_id', $this->ownerFilter);
            })
            ->orderBy('nama')
            ->get();

        $pdf = Pdf::loadView('exports.data-kapal-pdf', ['dataKapalList' => $dataKapalList]);
        $pdf->setPaper('a4', 'landscape');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'data-kapal-'.now()->format('Y-m-d-His').'.pdf'
        );
    }

    public function openDownloadTemplateModal()
    {
        $this->authorize('downloadTemplate', DataKapal::class);
        $this->showDownloadTemplateModal = true;
    }

    public function closeDownloadTemplateModal()
    {
        $this->showDownloadTemplateModal = false;
    }

    public function downloadDefaultTemplate(string $tipe, DataKapalService $service)
    {
        $this->authorize('downloadTemplate', DataKapal::class);

        abort_unless(array_key_exists($tipe, DataKapal::TEMPLATE_TIPES), 404);
        $templatePath = $service->downloadDefaultTemplate($tipe);

        if (! $templatePath) {
            $this->notifyError('Template laporan '.$tipe.' tidak ditemukan.');

            return;
        }

        return response()->download($templatePath, 'template-laporan-'.$tipe.'.docx');
    }

    public function openTemplateUploadModal($id, string $tipe)
    {
        $dataKapal = DataKapal::findOrFail($id);
        $this->authorize('uploadTemplate', $dataKapal);
        abort_unless(array_key_exists($tipe, DataKapal::TEMPLATE_TIPES), 404);

        $this->uploadingDataKapalId = $dataKapal->id;
        $this->uploadingTemplateTipe = $tipe;
        $this->showTemplateUploadModal = true;
    }

    public function closeTemplateUploadModal()
    {
        $this->showTemplateUploadModal = false;
        $this->reset(['uploadingDataKapalId', 'uploadingTemplateTipe', 'template_file']);
        $this->resetValidation();
    }

    public function uploadTemplate(DataKapalService $service)
    {
        try {
            $this->validate([
                'template_file' => file_upload_validation_rule('template_laporan_data_kapal'),
            ], [
                'template_file' => 'template laporan '.$this->uploadingTemplateTipe,
            ]);
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);
            throw $e;
        }

        try {
            $dataKapal = DataKapal::findOrFail($this->uploadingDataKapalId);
            $this->authorize('uploadTemplate', $dataKapal);

            if ($this->template_file) {
                $service->uploadTemplate($dataKapal, $this->template_file, $this->uploadingTemplateTipe);
                $this->notifySuccess('Template laporan '.$this->uploadingTemplateTipe.' berhasil diupload!');
            }

            $this->closeTemplateUploadModal();
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk upload template.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan: '.$e->getMessage());
        }
    }

    public function confirmDeleteTemplate($id, string $tipe)
    {
        $dataKapal = DataKapal::findOrFail($id);
        $this->authorize('uploadTemplate', $dataKapal);

        if (! $dataKapal->hasTemplate($tipe)) {
            $this->notifyWarning('Tidak ada template '.$tipe.' untuk dihapus.');

            return;
        }

        $this->deletingTemplateDataKapalId = $dataKapal->id;
        $this->deletingTemplateTipe = $tipe;
        $this->showDeleteTemplateModal = true;
    }

    public function deleteTemplate(DataKapalService $service)
    {
        try {
            $dataKapal = DataKapal::findOrFail($this->deletingTemplateDataKapalId);
            $this->authorize('uploadTemplate', $dataKapal);

            $service->deleteTemplate($dataKapal, $this->deletingTemplateTipe);
            $this->notifySuccess('Template laporan '.$this->deletingTemplateTipe.' berhasil dihapus!');
            $this->showDeleteTemplateModal = false;
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk menghapus template.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan: '.$e->getMessage());
        }
    }

    public function downloadTemplate($id, string $tipe, DataKapalService $service)
    {
        try {
            $dataKapal = DataKapal::findOrFail($id);
            $this->authorize('downloadTemplate', $dataKapal);

            $templatePath = $service->downloadTemplate($dataKapal, $tipe);

            if (! $templatePath || ! file_exists($templatePath)) {
                $this->notifyError('Template tidak ditemukan.');

                return;
            }

            $filename = 'template-'.$tipe.'-'.\Str::slug($dataKapal->nama).'.docx';

            return response()->download($templatePath, $filename);
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk mengunduh template.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan: '.$e->getMessage());
        }
    }

    public function exportKurvaSTemplate($id, bool $withData, DataKapalService $service)
    {
        try {
            $dataKapal = DataKapal::findOrFail($id);
            $this->authorize('exportKurvaSTemplate', $dataKapal);

            return $service->exportKurvaSTemplate($dataKapal, $withData);
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk export template Kurva S.');
        } catch (\Exception $e) {
            \Log::error('Export Kurva S gagal', ['data_kapal_id' => $id, 'error' => $e->getMessage()]);
            $this->notifyError('Terjadi kesalahan sistem saat export. Silakan coba lagi.');
        }
    }

    public function openKurvaSImportModal($id)
    {
        try {
            $dataKapal = DataKapal::findOrFail($id);
            $this->authorize('importKurvaSTemplate', $dataKapal);

            $this->kurvaSDataKapalId = $dataKapal->id;
            $this->showKurvaSImportModal = true;
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk import template Kurva S.');
        }
    }

    public function closeKurvaSImportModal()
    {
        $this->showKurvaSImportModal = false;
        $this->reset(['kurvaSDataKapalId', 'kurvaS_file']);
        $this->resetValidation();
    }

    public function importKurvaSTemplate(DataKapalService $service)
    {
        try {
            $this->validate([
                'kurvaS_file' => 'required|file|mimes:xlsx,xls|max:5120',
            ], [
                'kurvaS_file.required' => 'File template wajib diupload',
                'kurvaS_file.file' => 'File tidak valid',
                'kurvaS_file.mimes' => 'File harus berformat Excel (.xlsx atau .xls)',
                'kurvaS_file.max' => 'Ukuran file maksimal 5MB',
            ], [
                'kurvaS_file' => 'file template',
            ]);
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);
            throw $e;
        }

        try {
            $dataKapal = DataKapal::findOrFail($this->kurvaSDataKapalId);
            $this->authorize('importKurvaSTemplate', $dataKapal);

            $result = $service->importKurvaSTemplate($dataKapal, $this->kurvaS_file);

            if ($result['success']) {
                $this->notifySuccess($result['message'].' Total work groups: '.$result['work_groups_count']);
                $this->closeKurvaSImportModal();
                $this->dispatch('kurvas-imported');
            } else {
                $errorMessage = 'Import gagal:';
                foreach ($result['errors'] as $error) {
                    $errorMessage .= "\n• ".$error;
                }
                $this->notifyError($errorMessage);
            }
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk import template Kurva S.');
        } catch (\Exception $e) {
            \Log::error('Import Kurva S gagal', ['data_kapal_id' => $this->kurvaSDataKapalId, 'error' => $e->getMessage()]);
            $this->notifyError('Terjadi kesalahan sistem saat import. Silakan coba lagi.');
        }
    }

    public function render(DataKapalService $service, ProyekFolderService $folderService)
    {
        // Folder aktif bisa saja sudah dihapus user lain — fallback ke root.
        $currentFolder = $this->folderId ? ProyekFolder::find($this->folderId) : null;
        if ($this->folderId && ! $currentFolder) {
            $this->folderId = null;
            $this->folderKey = null;
        }

        $hasCriteria = $this->hasCriteria();

        // Grid folder hanya di root — folder tidak bertingkat (1 level).
        $folders = collect();
        if ($this->folderId === null) {
            $match = $hasCriteria
                ? fn ($q) => $service->applyFilters(
                    $q,
                    $this->search,
                    $this->statusFilter,
                    $this->ownerFilter ? (int) $this->ownerFilter : null,
                    $this->galanganFilter ? (int) $this->galanganFilter : null
                )
                : null;
            $folders = $folderService->getFolders(null, $match, $this->search);
        }

        // Tabel proyek hanya dirender di dalam folder, atau di root saat ada
        // kriteria pencarian/filter (hasil global lintas folder).
        $showTable = $this->folderId !== null || $hasCriteria;
        $dataKapalList = $showTable
            ? $service->getFiltered(
                $this->search,
                $this->statusFilter,
                $this->ownerFilter ? (int) $this->ownerFilter : null,
                $this->galanganFilter ? (int) $this->galanganFilter : null,
                $this->perPage,
                $this->sortField,
                $this->sortDir,
                $this->folderId
            )
            : null;

        return view('livewire.master-data.data-kapal-management', [
            'dataKapalList' => $dataKapalList,
            'statuses' => DataKapalStatus::cases(),
            'owners' => Owner::active()->orderBy('name')->get(),
            'galangans' => Galangan::active()->orderBy('nama')->get(),
            'folders' => $folders,
            'currentFolder' => $currentFolder,
        ]);
    }
}
