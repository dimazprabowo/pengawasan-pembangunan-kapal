<?php

namespace App\Livewire\LaporanMingguan;

use App\Exports\LaporanMingguanExport;
use App\Livewire\Traits\HasDataKapalFilter;
use App\Livewire\Traits\HasNotification;
use App\Livewire\Traits\HasTableSorting;
use App\Models\DataKapal;
use App\Models\KurvaSWorkGroup;
use App\Models\LaporanMingguan;
use App\Services\FilePathService;
use App\Services\KontrakPeriodeService;
use App\Services\KurvaSService;
use App\Services\LaporanMingguanService;
use App\Services\QueueStatusService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Manajemen Laporan Mingguan'])]
class LaporanMingguanIndex extends Component
{
    use AuthorizesRequests, HasDataKapalFilter, HasNotification, WithPagination;
    use HasTableSorting;

    protected $paginationTheme = 'tailwind';

    #[Url(as: 'q')]
    public string $search = '';

    public DataKapal $dataKapal;

    public ?int $dataKapalId = null;

    public int $perPage = 10;

    public array $bulanFilter = [];

    // Sub-tab: laporan | kurva-s
    #[Url(as: 'tab')]
    public string $tab = 'laporan';

    // Delete Modal
    public bool $showDeleteModal = false;

    public ?int $deletingLaporanId = null;

    public ?string $deletingLaporanJudul = null;

    public function mount(DataKapal $dataKapal): void
    {
        $this->authorize('viewAny', LaporanMingguan::class);
        $this->authorizeDataKapalAccess($dataKapal);

        $this->dataKapal = $dataKapal;
        $this->dataKapalId = $dataKapal->id;

        if (session()->has('notify')) {
            $notify = session('notify');
            $this->dispatch('notify', type: $notify['type'], message: $notify['message']);
        }
    }

    public function gantiKapal()
    {
        return $this->redirect(route('laporan.index'), navigate: true);
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['laporan', 'kurva-s']) ? $tab : 'laporan';
        $this->resetPage();

        if ($this->tab === 'kurva-s' && $this->dataKapalId) {
            $this->dispatchRealtimeUpdates();
        }
    }

    private function dispatchRealtimeUpdates(): void
    {
        $chartData = app(KurvaSService::class)->getChartData($this->dataKapal);
        $progressHistory = app(KurvaSService::class)->getProgressHistory($this->dataKapal);

        // Get work groups for history table
        $workGroupsForHistory = KurvaSWorkGroup::where('data_kapal_id', $this->dataKapalId)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($wg) {
                return [
                    'work_group_id' => $wg->id,
                    'nama' => $wg->nama,
                    'bobot' => $wg->bobot,
                ];
            })
            ->toArray();

        // Calculate totals from progress history using service
        $totalRencana = null;
        $totalAktual = null;
        if (! empty($progressHistory) && ! empty($workGroupsForHistory)) {
            $totals = app(KurvaSService::class)->calculateTotalsFromHistory($progressHistory, $workGroupsForHistory);
            $totalRencana = $totals['total_rencana'];
            $totalAktual = $totals['total_aktual'];
        }

        $this->dispatch('kurva-s-updated', chartData: $chartData);
        $this->dispatch('progress-history-updated', history: $progressHistory);
        $this->dispatch('work-groups-updated', workGroups: $workGroupsForHistory);
        $this->dispatch('totals-updated', totalRencana: $totalRencana, totalAktual: $totalAktual);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->resetPage();
    }

    public function updatingBulanFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'bulanFilter', 'perPage']);
        $this->resetPage();
    }

    public function confirmDelete(int $id): void
    {
        $laporan = LaporanMingguan::findOrFail($id);
        $this->deletingLaporanId = $laporan->id;
        $this->deletingLaporanJudul = $laporan->judul;
        $this->showDeleteModal = true;
    }

    public function delete(LaporanMingguanService $service): void
    {
        try {
            $laporan = LaporanMingguan::findOrFail($this->deletingLaporanId);
            $this->authorize('delete', $laporan);

            $service->delete($laporan);
            $this->notifySuccess('Laporan berhasil dihapus!');
            $this->showDeleteModal = false;
            $this->deletingLaporanId = null;
            $this->deletingLaporanJudul = null;
        } catch (AuthorizationException $e) {
            $this->notifyError('Anda tidak memiliki izin untuk menghapus laporan ini.');
        } catch (\Exception $e) {
            $this->notifyError('Terjadi kesalahan: '.$e->getMessage());
        }
    }

    public function downloadPdf(int $id)
    {
        $laporan = LaporanMingguan::findOrFail($id);
        $this->authorize('downloadWord', $laporan);

        if (! $laporan->hasPdf() || ! $laporan->isPdfCompleted()) {
            $this->notifyWarning('PDF rilis tidak tersedia. Release PDF dari halaman detail laporan.');

            return;
        }

        $files = app(FilePathService::class);
        if (! $files->exists($laporan->pdf_path)) {
            $this->notifyError('File tidak ditemukan.');

            return;
        }

        return $files->download($laporan->pdf_path, $laporan->pdf_name);
    }

    public function exportExcel()
    {
        $this->authorize('exportExcel', LaporanMingguan::class);

        $filename = ($this->dataKapal->kode ?: 'laporan').'-laporan-mingguan-'.now()->format('Y-m-d-His').'.xlsx';

        return (new LaporanMingguanExport($this->search, $this->dataKapalId))
            ->download($filename);
    }

    public function exportPdf()
    {
        $this->authorize('exportPdf', LaporanMingguan::class);

        $laporanList = LaporanMingguan::with(['user', 'dataKapal'])
            ->when($this->search, function ($q) {
                $q->where(function ($q) {
                    $q->where('ringkasan', 'like', "%{$this->search}%")
                        ->orWhereHas('user', function ($q) {
                            $q->where('name', 'like', "%{$this->search}%");
                        });

                    if (is_numeric($this->search)) {
                        $q->orWhere('minggu_ke', (int) $this->search);
                    }
                });
            })
            ->when($this->dataKapalId, function ($q) {
                $q->where('data_kapal_id', $this->dataKapalId);
            })
            ->orderByDesc('tanggal_laporan')
            ->orderByDesc('created_at')
            ->get();

        $pdf = Pdf::loadView('exports.laporan-mingguan-pdf', [
            'laporanList' => $laporanList,
            'tipeLabel' => 'Mingguan',
        ]);
        $pdf->setPaper('a4', 'landscape');

        $filename = ($this->dataKapal->kode ?: 'laporan').'-laporan-mingguan-'.now()->format('Y-m-d-His').'.pdf';

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $filename
        );
    }

    public function render(LaporanMingguanService $service, KurvaSService $kurvaSService, KontrakPeriodeService $periodeService, QueueStatusService $queueStatusService)
    {
        $chartData = [];
        $progressHistory = [];
        $workGroupsForHistory = [];
        $totalRencana = null;
        $totalAktual = null;

        if ($this->tab === 'kurva-s') {
            $dataKapal = $this->dataKapal;
            if ($dataKapal) {
                $chartData = $kurvaSService->getChartData($dataKapal);
                $progressHistory = $kurvaSService->getProgressHistory($dataKapal);

                // Get work groups for history table
                $workGroupsForHistory = KurvaSWorkGroup::where('data_kapal_id', $this->dataKapalId)
                    ->orderBy('sort_order')
                    ->get()
                    ->map(function ($wg) {
                        return [
                            'work_group_id' => $wg->id,
                            'nama' => $wg->nama,
                            'bobot' => $wg->bobot,
                        ];
                    })
                    ->toArray();

                // Calculate totals from progress history
                if (! empty($progressHistory) && ! empty($workGroupsForHistory)) {
                    $totalRencana = 0;
                    $totalAktual = 0;

                    foreach ($progressHistory as $hist) {
                        // plans/progress sudah dalam poin % proyek — jumlahkan langsung
                        if (! empty($hist['plans'])) {
                            foreach ($workGroupsForHistory as $wg) {
                                $totalRencana += (float) ($hist['plans'][$wg['work_group_id']] ?? 0);
                            }
                        }

                        if (! empty($hist['progress'])) {
                            foreach ($workGroupsForHistory as $wg) {
                                $totalAktual += (float) ($hist['progress'][$wg['work_group_id']] ?? 0);
                            }
                        }
                    }

                    $totalRencana = round($totalRencana, 2);
                    $totalAktual = round($totalAktual, 2);
                }
            }
        }

        $laporanList = $service->getFiltered(
            $this->search,
            $this->dataKapalId,
            $this->perPage,
            $this->sortField,
            $this->sortDir,
            $this->bulanFilter
        );
        $queueStatus = $queueStatusService->getQueueStatusMessage();

        return view('livewire.laporan-mingguan.laporan-mingguan-index', [
            'laporanList' => $laporanList,
            'queueStatus' => $queueStatus,
            'needsPoll' => $queueStatus['pending'] > 0
                || $laporanList->getCollection()->contains(fn ($l) => $l->isDocProcessing() || $l->isPdfProcessing()),
            'bulanOptions' => collect($periodeService->getGlobalBulanList($this->dataKapal))
                ->map(fn ($b) => ['value' => $b['bulan_ke'], 'label' => 'Bulan ke-'.$b['bulan_ke'].' ('.$b['label'].')'
                    .(isset($b['adendum_nomor']) ? ' — Adendum '.$b['adendum_nomor'] : '')])->all(),
            'dataKapal' => $this->dataKapal,
            'kurvaSChartData' => $chartData,
            'progressHistory' => $progressHistory,
            'workGroupsForHistory' => $workGroupsForHistory,
            'totalRencana' => $totalRencana,
            'totalAktual' => $totalAktual,
        ]);
    }
}
