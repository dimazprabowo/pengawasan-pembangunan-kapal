<?php

namespace App\Jobs;

use App\Models\LaporanFinal;
use App\Services\LaporanDocumentService;
use App\Services\LaporanFinalWordService;
use App\Services\QueueStatusService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class GenerateLaporanFinalJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public int $timeout = 900;

    public function __construct(
        public LaporanFinal $laporan,
    ) {}

    public function handle(LaporanFinalWordService $wordService, QueueStatusService $queueStatusService): void
    {
        $queueStatusService->markWorkerActive();

        $this->laporan->load('proyekFolder');

        // Delete old generated doc if re-generating
        app(LaporanDocumentService::class)->deleteDocFile($this->laporan->doc_path);
        ReleaseLaporanFinalPdfJob::clearPdf($this->laporan);

        $this->laporan->update([
            'doc_status' => 'processing',
            'doc_error' => null,
        ]);

        try {
            $storagePath = $wordService->generate($this->laporan);

            $this->laporan->update([
                'doc_path' => $storagePath,
                'doc_name' => Str::slug($this->laporan->proyekFolder?->name ?? 'proyek')
                    .'-Laporan-Final.docx',
                'doc_status' => 'completed',
                'doc_generated_at' => now(),
                'doc_error' => null,
            ]);

            $queueStatusService->markWorkerActive();
        } catch (\Exception $e) {
            $this->laporan->update([
                'doc_status' => 'failed',
                'doc_error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        $this->laporan->update([
            'doc_status' => 'failed',
            'doc_error' => $exception->getMessage(),
        ]);
    }
}
