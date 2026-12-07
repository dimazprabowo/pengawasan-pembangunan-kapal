<?php

namespace App\Livewire\MasterData;

use App\Enums\DataKapalStatus;
use App\Livewire\Traits\HasNotification;
use App\Models\DataKapal;
use App\Models\Galangan;
use App\Models\Owner;
use App\Models\ProyekFolder;
use App\Services\DataKapalService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Data Proyek'])]
class DataKapalForm extends Component
{
    use AuthorizesRequests, HasNotification;

    public ?DataKapal $dataKapal = null;

    public bool $editMode = false;

    public $owner_id;

    public $galangan_id;

    public $proyek_folder_id;

    /** Folder asal (ciphertext dari query ?folder=) — untuk redirect kembali ke folder tsb. */
    public ?string $folderKey = null;

    public $nama;

    public $deskripsi;

    public $nama_pekerjaan;

    public $nomor_kontrak_galangan;

    public $nomor_kontrak_pengawas;

    public array $spesifikasi = [];

    public bool $showDeleteSpesifikasiModal = false;

    public ?int $deletingSpesifikasiIndex = null;

    public $status = 'active';

    // Preferensi autosave draft per user (persisten via cache)
    public bool $autoSave = true;

    public function mount(?DataKapal $dataKapal = null): void
    {
        $this->autoSave = Cache::get('dk_draft_autosave:'.auth()->id(), true);
        if ($dataKapal && $dataKapal->exists) {
            $this->authorize('update', $dataKapal);

            $this->dataKapal = $dataKapal;
            $this->editMode = true;
            $this->owner_id = $dataKapal->owner_id;
            $this->galangan_id = $dataKapal->galangan_id;
            $this->proyek_folder_id = $dataKapal->proyek_folder_id;
            $this->folderKey = $dataKapal->proyekFolder?->getRouteKey();
            $this->nama = $dataKapal->nama;
            $this->deskripsi = $dataKapal->deskripsi;
            $this->nama_pekerjaan = $dataKapal->nama_pekerjaan;
            $this->nomor_kontrak_galangan = $dataKapal->nomor_kontrak_galangan;
            $this->nomor_kontrak_pengawas = $dataKapal->nomor_kontrak_pengawas;
            $this->spesifikasi = collect($dataKapal->spesifikasi ?? [])
                ->map(fn ($row) => [
                    'row_key' => (string) Str::uuid(),
                    'item' => $row['item'] ?? '',
                    'keterangan' => $row['keterangan'] ?? '',
                ])->all();
            $this->status = $dataKapal->status->value;
        } else {
            $this->authorize('create', DataKapal::class);

            // Prefill folder dari query ?folder= (tombol Tambah saat di dalam folder)
            $this->folderKey = request()->query('folder');
            if ($folderId = $this->resolveFolderKey()) {
                $this->proyek_folder_id = $folderId;
            } else {
                $this->folderKey = null;
            }
        }
    }

    /**
     * Resolve folderId dari ciphertext ?folder= — tampered/invalid -> null.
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

    protected function rules(): array
    {
        return [
            'owner_id' => 'nullable|exists:owners,id',
            'galangan_id' => 'nullable|exists:galangan,id',
            'proyek_folder_id' => 'required|exists:proyek_folders,id',
            'nama' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'nama_pekerjaan' => 'nullable|string|max:255',
            'nomor_kontrak_galangan' => 'nullable|string|max:150',
            'nomor_kontrak_pengawas' => 'nullable|string|max:150',
            'spesifikasi' => 'array',
            'spesifikasi.*.item' => 'required|string|max:100|distinct',
            'spesifikasi.*.keterangan' => 'required|string|max:255',
            'status' => ['required', 'string', 'in:'.implode(',', DataKapalStatus::values())],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'owner_id' => 'owner',
            'galangan_id' => 'galangan',
            'proyek_folder_id' => 'folder',
            'nama' => 'nama kapal',
            'deskripsi' => 'deskripsi',
            'nama_pekerjaan' => 'nama pekerjaan',
            'nomor_kontrak_galangan' => 'nomor kontrak galangan',
            'nomor_kontrak_pengawas' => 'nomor kontrak pengawas',
            'spesifikasi.*.item' => 'item spesifikasi',
            'spesifikasi.*.keterangan' => 'keterangan spesifikasi',
            'status' => 'status',
        ];
    }

    public function addSpesifikasi(): void
    {
        $this->spesifikasi[] = [
            'row_key' => (string) Str::uuid(),
            'item' => '',
            'keterangan' => '',
        ];
    }

    public function confirmRemoveSpesifikasi(int $index): void
    {
        $this->deletingSpesifikasiIndex = $index;
        $this->showDeleteSpesifikasiModal = true;
    }

    public function removeSpesifikasiConfirmed(): void
    {
        if ($this->deletingSpesifikasiIndex !== null) {
            $this->removeSpesifikasi($this->deletingSpesifikasiIndex);
        }
        $this->showDeleteSpesifikasiModal = false;
        $this->deletingSpesifikasiIndex = null;
        $this->notifySuccess('Item spesifikasi berhasil dihapus');
    }

    public function removeSpesifikasi(int $index): void
    {
        if (isset($this->spesifikasi[$index])) {
            unset($this->spesifikasi[$index]);
            $this->spesifikasi = array_values($this->spesifikasi);
        }
    }

    public function save(DataKapalService $service)
    {
        // Buang baris spesifikasi yang masih kosong total sebelum validasi
        $this->spesifikasi = collect($this->spesifikasi)
            ->filter(fn ($row) => trim((string) ($row['item'] ?? '')) !== ''
                || trim((string) ($row['keterangan'] ?? '')) !== '')
            ->values()
            ->all();

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);
            throw $e;
        }

        try {
            $data = [
                'owner_id' => $this->owner_id ?: null,
                'galangan_id' => $this->galangan_id ?: null,
                'proyek_folder_id' => $this->proyek_folder_id ?: null,
                'nama' => $this->nama,
                'deskripsi' => $this->deskripsi,
                'nama_pekerjaan' => $this->nama_pekerjaan,
                'nomor_kontrak_galangan' => $this->nomor_kontrak_galangan,
                'nomor_kontrak_pengawas' => $this->nomor_kontrak_pengawas,
                'spesifikasi' => $this->spesifikasi,
                'status' => $this->status,
            ];

            if ($this->editMode) {
                $this->authorize('update', $this->dataKapal);
                $service->update($this->dataKapal, $data);
                $saved = $this->dataKapal->refresh();
                $message = 'Kapal berhasil diupdate!';
            } else {
                $this->authorize('create', DataKapal::class);
                $saved = $service->create($data);
                $message = 'Kapal berhasil ditambahkan!';
            }

            $this->notifySuccess($message);

            // Kembali ke folder tempat proyek berada setelah disimpan
            $params = $saved->proyekFolder?->getRouteKey()
                ? ['folder' => $saved->proyekFolder->getRouteKey()]
                : [];

            return $this->redirect(route('master-data.data-kapal', $params), navigate: true);
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk melakukan aksi ini.');
        } catch (\Exception $e) {
            \Log::error('Simpan data proyek gagal', ['error' => $e->getMessage()]);
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    public function toggleAutoSave(): void
    {
        $this->autoSave = ! $this->autoSave;
        Cache::forever('dk_draft_autosave:'.auth()->id(), $this->autoSave);
    }

    public function cancel()
    {
        // Buang draft lokal sebelum navigate kembali ke index
        $this->dispatch('dk-clear-draft');

        $params = $this->folderKey ? ['folder' => $this->folderKey] : [];

        return $this->redirect(route('master-data.data-kapal', $params), navigate: true);
    }

    public function render()
    {
        return view('livewire.master-data.data-kapal-form', [
            'statuses' => DataKapalStatus::cases(),
            'owners' => Owner::active()->orderBy('name')->get(),
            'galangans' => Galangan::active()->orderBy('nama')->get(),
            'folders' => ProyekFolder::orderBy('name')->get(),
        ]);
    }
}
