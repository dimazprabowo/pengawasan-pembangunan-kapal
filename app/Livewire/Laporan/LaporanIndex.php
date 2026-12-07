<?php

namespace App\Livewire\Laporan;

use App\Exports\RekapDataKapalExport;
use App\Livewire\Traits\HasDataKapalFilter;
use App\Models\LaporanHarian;
use App\Models\ProyekFolder;
use App\Services\KurvaSService;
use App\Services\ProyekFolderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Manajemen Laporan'])]
class LaporanIndex extends Component
{
    use AuthorizesRequests, HasDataKapalFilter, WithPagination;

    protected $paginationTheme = 'tailwind';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'owner')]
    public ?int $ownerFilter = null;

    #[Url(as: 'galangan')]
    public ?int $galanganFilter = null;

    public int $perPage = 10;

    /** Folder aktif — null berarti root (grid kartu folder). */
    public ?int $folderId = null;

    /** Folder aktif di query string sebagai ciphertext (persist saat refresh). */
    #[Url(as: 'folder')]
    public ?string $folderKey = null;

    public function mount()
    {
        $this->authorize('viewAny', LaporanHarian::class);
        $this->folderId = $this->resolveFolderKey();
        if ($this->folderKey && ! $this->folderId) {
            $this->folderKey = null; // ciphertext invalid/folder sudah dihapus
        }

        $accessible = $this->getDataKapalList();

        // Single accessible ship: skip picker entirely
        if ($accessible->count() === 1) {
            return redirect()->route('laporan-harian.index', $accessible->first());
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

    /**
     * Ada kriteria pencarian/filter aktif — di root, tabel proyek tetap
     * ditampilkan sebagai hasil lintas folder.
     */
    protected function hasCriteria(): bool
    {
        return $this->search !== '' || $this->ownerFilter || $this->galanganFilter;
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingOwnerFilter(): void
    {
        $this->resetPage();
    }

    public function updatingGalanganFilter(): void
    {
        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'ownerFilter', 'galanganFilter', 'perPage']);
        $this->resetPage();
    }

    public function openLaporan(int $dataKapalId)
    {
        $dataKapal = $this->getDataKapalList()->firstWhere('id', $dataKapalId);
        abort_unless($dataKapal, 403);

        return $this->redirect(route('laporan-harian.index', $dataKapal), navigate: true);
    }

    public function exportExcel()
    {
        $this->authorize('exportExcel', LaporanHarian::class);

        $items = $this->withProgress($this->filteredQuery()->get());

        return (new RekapDataKapalExport($items))
            ->download('rekap-data-kapal-'.now()->format('Y-m-d-His').'.xlsx');
    }

    public function exportPdf()
    {
        $this->authorize('exportPdf', LaporanHarian::class);

        $items = $this->withProgress($this->filteredQuery()->get());

        $pdf = Pdf::loadView('exports.rekap-data-kapal-pdf', [
            'dataKapalList' => $items,
        ]);
        $pdf->setPaper('a4', 'landscape');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'rekap-data-kapal-'.now()->format('Y-m-d-His').'.pdf'
        );
    }

    /**
     * Base query for the picker table: accessible data kapal + search/filters + summary aggregates.
     */
    private function filteredQuery(): Builder
    {
        $query = $this->getDataKapalQuery()
            ->withCount(['laporanHarian', 'laporanMingguan', 'laporanBulanan'])
            ->withMax('laporanHarian', 'tanggal_laporan')
            ->when($this->folderId !== null, fn ($q) => $q->where('proyek_folder_id', $this->folderId));

        $this->applySearchCriteria($query);

        return $query;
    }

    /**
     * Predicate search + filter halaman — dipakai filteredQuery dan penghitung
     * "matched" pada strip folder (ProyekFolderService).
     */
    private function applySearchCriteria(Builder $q): void
    {
        $q->when($this->search, function ($q) {
            $q->where(function ($q) {
                $q->where('nama', 'like', "%{$this->search}%")
                    ->orWhereHas('owner', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
                    ->orWhereHas('galangan', fn ($q) => $q->where('nama', 'like', "%{$this->search}%"));
            });
        })
            ->when($this->ownerFilter, fn ($q) => $q->where('owner_id', $this->ownerFilter))
            ->when($this->galanganFilter, fn ($q) => $q->where('galangan_id', $this->galanganFilter));
    }

    /**
     * Predicate scope akses data kapal (active + owner scope) — dipakai strip
     * folder agar kartu hanya menghitung proyek yang bisa diakses user.
     */
    private function accessibleScope(): \Closure
    {
        return function ($q) {
            $q->active();
            if (! $this->canViewAllDataKapal()) {
                $q->whereHas('owner', fn ($q) => $q->where('id', auth()->user()->owner_id));
            }
        };
    }

    /**
     * Enrich data kapal dengan progress Kurva-S (KurvaSService::attachProgress).
     */
    private function withProgress(Collection|LengthAwarePaginator $items): Collection|LengthAwarePaginator
    {
        return app(KurvaSService::class)->attachProgress($items);
    }

    public function render(ProyekFolderService $folderService)
    {
        // Folder aktif bisa saja sudah dihapus user lain — fallback ke root.
        $currentFolder = $this->folderId ? ProyekFolder::find($this->folderId) : null;
        if ($this->folderId && ! $currentFolder) {
            $this->folderId = null;
            $this->folderKey = null;
        }

        $hasCriteria = $this->hasCriteria();

        // Grid folder read-only hanya di root — folder tidak bertingkat.
        $folders = collect();
        if ($this->folderId === null) {
            $scope = $this->accessibleScope();
            $match = $hasCriteria
                ? function ($q) use ($scope) {
                    $scope($q);
                    $this->applySearchCriteria($q);
                }
            : null;
            $folders = $folderService->getFolders($scope, $match, $this->search);
        }

        // Filter options: only owners/galangans that own accessible data kapal
        $accessible = $this->getDataKapalList();
        $owners = $accessible->pluck('owner')->filter()->unique('id')->sortBy('name')->values();
        $galangans = $accessible->pluck('galangan')->filter()->unique('id')->sortBy('nama')->values();

        // Tabel proyek hanya dirender di dalam folder, atau di root saat ada
        // kriteria pencarian/filter (hasil global lintas folder).
        $showTable = $this->folderId !== null || $hasCriteria;
        $dataKapalList = $showTable
            ? $this->withProgress($this->filteredQuery()->paginate($this->perPage))
            : null;

        return view('livewire.laporan.laporan-index', [
            'dataKapalList' => $dataKapalList,
            'owners' => $owners,
            'galangans' => $galangans,
            'folders' => $folders,
            'currentFolder' => $currentFolder,
        ]);
    }
}
