<?php

namespace App\Livewire\LaporanFinal;

use App\Jobs\GenerateLaporanFinalJob;
use App\Jobs\ReleaseLaporanFinalPdfJob;
use App\Livewire\Traits\HasDataKapalFilter;
use App\Livewire\Traits\HasNotification;
use App\Models\DataKapal;
use App\Models\LaporanFinal;
use App\Models\ProyekFolder;
use App\Services\FilePathService;
use App\Services\LaporanDocumentService;
use App\Services\LaporanFinalService;
use App\Services\QueueStatusService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Laporan Final'])]
class LaporanFinalIndex extends Component
{
    use AuthorizesRequests, HasDataKapalFilter, HasNotification;

    public DataKapal $dataKapal;

    public ProyekFolder $folder;

    public LaporanFinal $laporan;

    public ?string $lastDocStatus = null;

    public ?string $lastPdfStatus = null;

    public bool $showRegenerateConfirm = false;

    public bool $showDeleteDocConfirm = false;

    public bool $showReleaseConfirm = false;

    public function mount(DataKapal $dataKapal): void
    {
        $this->authorize('viewAny', LaporanFinal::class);
        $this->authorizeDataKapalAccess($dataKapal);

        $this->dataKapal = $dataKapal;
        $this->folder = $dataKapal->proyekFolder ?? ProyekFolder::findOrFail(ProyekFolder::defaultFolderId());
        $this->laporan = app(LaporanFinalService::class)->resolveFinal($this->folder);
        $this->lastDocStatus = $this->laporan->doc_status;
        $this->lastPdfStatus = $this->laporan->pdf_status;
    }

    public function gantiKapal()
    {
        return $this->redirect(route('laporan.index'), navigate: true);
    }

    public function confirmRegenerate(): void
    {
        $this->authorize('generateWord', LaporanFinal::class);

        if ($this->laporan->isDocCompleted()) {
            $this->showRegenerateConfirm = true;

            return;
        }

        $this->generateWord();
    }

    public function cancelRegenerate(): void
    {
        $this->showRegenerateConfirm = false;
    }

    public function generateWord(): void
    {
        $this->showRegenerateConfirm = false;
        $this->authorize('generateWord', LaporanFinal::class);

        if ($this->laporan->isDocProcessing()) {
            $this->notifyWarning('Dokumen sedang dalam proses generate. Mohon tunggu.');

            return;
        }

        try {
            if ($this->laporan->doc_path) {
                app(FilePathService::class)->delete($this->laporan->doc_path);
            }

            $this->laporan->update([
                'user_id' => auth()->id(),
                'doc_status' => 'pending',
                'doc_error' => null,
            ]);

            GenerateLaporanFinalJob::dispatch($this->laporan);

            $this->laporan->refresh();
            $this->lastDocStatus = $this->laporan->doc_status;

            $this->notifySuccess('Proses generate dokumen Word dimulai. Halaman akan otomatis diperbarui.');
        } catch (\Exception $e) {
            $this->notifyError('Gagal memulai proses generate. Silakan coba lagi.');
        }
    }

    public function refreshDocStatus(): void
    {
        $this->laporan->refresh();

        // Notifikasi hanya saat status BERUBAH — polling terus berjalan
        // selama processing sehingga tanpa guard toast berulang tiap 4 detik.
        if ($this->laporan->doc_status !== $this->lastDocStatus) {
            $this->lastDocStatus = $this->laporan->doc_status;

            if ($this->laporan->isDocCompleted()) {
                $this->notifySuccess('Dokumen Word berhasil digenerate! Silakan download.');
            } elseif ($this->laporan->isDocFailed()) {
                $this->notifyError('Generate dokumen gagal. Silakan coba lagi.');
            }
        }

        if ($this->laporan->pdf_status !== $this->lastPdfStatus) {
            $this->lastPdfStatus = $this->laporan->pdf_status;

            if ($this->laporan->isPdfCompleted()) {
                $this->notifySuccess('PDF rilis berhasil digenerate! Silakan download.');
            } elseif ($this->laporan->isPdfFailed()) {
                $this->notifyError('Generate PDF rilis gagal. Silakan coba lagi.');
            }
        }
    }

    public function confirmDeleteDoc(): void
    {
        $this->authorize('generateWord', LaporanFinal::class);
        $this->showDeleteDocConfirm = true;
    }

    public function cancelDeleteDoc(): void
    {
        $this->showDeleteDocConfirm = false;
    }

    public function deleteDoc(): void
    {
        $this->showDeleteDocConfirm = false;
        $this->authorize('generateWord', LaporanFinal::class);

        try {
            app(LaporanDocumentService::class)->clearDoc($this->laporan);

            $this->laporan->refresh();
            $this->notifySuccess('Dokumen Word berhasil dihapus.');
        } catch (\Exception $e) {
            $this->notifyError('Gagal menghapus dokumen. Silakan coba lagi.');
        }
    }

    public function downloadWord()
    {
        $this->authorize('downloadWord', LaporanFinal::class);

        if (! $this->laporan->hasDoc() || ! $this->laporan->isDocCompleted()) {
            $this->notifyError('Dokumen tidak tersedia.');

            return;
        }

        $files = app(FilePathService::class);
        if (! $files->exists($this->laporan->doc_path)) {
            $this->notifyError('File tidak ditemukan.');

            return;
        }

        return $files->download($this->laporan->doc_path, $this->laporan->doc_name);
    }

    public function confirmReleasePdf(): void
    {
        $this->authorize('generateWord', LaporanFinal::class);

        if (! $this->laporan->hasDoc() || ! $this->laporan->isDocCompleted()) {
            $this->notifyWarning('Generate dokumen Word terlebih dahulu sebelum release PDF.');

            return;
        }

        $this->showReleaseConfirm = true;
    }

    public function cancelReleasePdf(): void
    {
        $this->showReleaseConfirm = false;
    }

    public function releasePdf(): void
    {
        $this->showReleaseConfirm = false;
        $this->authorize('generateWord', LaporanFinal::class);

        if (! $this->laporan->hasDoc() || ! $this->laporan->isDocCompleted()) {
            $this->notifyWarning('Generate dokumen Word terlebih dahulu sebelum release PDF.');

            return;
        }

        if ($this->laporan->isPdfProcessing()) {
            $this->notifyWarning('PDF rilis sedang dalam proses generate. Mohon tunggu.');

            return;
        }

        try {
            $this->laporan->update([
                'pdf_status' => 'pending',
                'pdf_error' => null,
            ]);

            ReleaseLaporanFinalPdfJob::dispatch($this->laporan);

            $this->laporan->refresh();
            $this->lastPdfStatus = $this->laporan->pdf_status;

            $this->notifySuccess('Proses release PDF dimulai. Halaman akan otomatis diperbarui.');
        } catch (\Exception $e) {
            $this->notifyError('Gagal memulai proses release PDF. Silakan coba lagi.');
        }
    }

    public function downloadPdf()
    {
        $this->authorize('downloadWord', LaporanFinal::class);

        if (! $this->laporan->hasPdf() || ! $this->laporan->isPdfCompleted()) {
            $this->notifyError('PDF rilis tidak tersedia. Klik Release terlebih dahulu.');

            return;
        }

        $files = app(FilePathService::class);
        if (! $files->exists($this->laporan->pdf_path)) {
            $this->notifyError('File tidak ditemukan.');

            return;
        }

        return $files->download($this->laporan->pdf_path, $this->laporan->pdf_name);
    }

    public function render(QueueStatusService $queueStatusService)
    {
        $kapals = app(LaporanFinalService::class)->dataKapals($this->folder);

        return view('livewire.laporan-final.laporan-final-index', [
            'kapals' => $kapals,
            'queueStatus' => $queueStatusService->getQueueStatusMessage(),
        ]);
    }
}
