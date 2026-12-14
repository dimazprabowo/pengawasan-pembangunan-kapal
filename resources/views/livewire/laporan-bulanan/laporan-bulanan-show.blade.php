<div
    @if($this->hasProcessingExternalFiles())
        wire:poll.4s="refreshExternalFileStatus"
    @endif
    @if($laporan->isDocProcessing() || $laporan->isPdfProcessing() || $hasProcessingMingguanDocs)
        wire:poll.4s="refreshDocStatus"
    @endif
>
    {{-- Header --}}
    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('laporan-bulanan.index', $dataKapal) }}" wire:navigate
                    x-data="{ loading: false }" x-on:click="loading = true"
                    x-bind:class="loading ? 'opacity-50 pointer-events-none' : ''"
                    class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors">
                    <svg x-show="!loading" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    <svg x-show="loading" x-cloak class="animate-spin w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                </a>
                <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Detail Laporan Bulanan</h2>
            </div>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Informasi lengkap laporan</p>
        </div>
        <div class="flex items-center gap-2">
            @can('update', $laporan)
                <a href="{{ route('laporan-bulanan.edit', [$dataKapal, $laporan]) }}" wire:navigate
                    x-data="{ loading: false }" x-on:click="loading = true"
                    x-bind:class="loading ? 'opacity-75 pointer-events-none' : ''"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg bg-blue-600 hover:bg-blue-700 text-white transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                    <svg x-show="!loading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                    <svg x-show="loading" x-cloak class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span x-show="!loading">Edit</span>
                    <span x-show="loading" x-cloak>Memuat...</span>
                </a>
            @endcan
        </div>
    </div>

    {{-- Data Proyek Info Card --}}
    <x-data-kapal-info-card :data-kapal="$laporan->dataKapal" />

    {{-- Detail Card --}}
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
        {{-- Card Header --}}
        <div class="px-5 py-3 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Informasi Laporan</h3>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400">
                    Bulanan
                </span>
            </div>
        </div>

        {{-- Card Body --}}
        <div class="p-5 space-y-5">
            {{-- Tanggal + Judul --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Tanggal Laporan</label>
                    <p class="text-sm text-gray-900 dark:text-white">{{ $laporan->tanggal_laporan->translatedFormat('d F Y') }}</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Judul</label>
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">
                        {{ $laporan->judul }}
                        @if($bulanAdendumNomor)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-center text-xs font-medium bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-400">Adendum {{ $bulanAdendumNomor }}</span>
                        @endif
                    </p>
                </div>
            </div>

            {{-- Periode --}}
            @if($laporan->periode_mulai || $laporan->periode_selesai)
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Periode Mulai</label>
                    <p class="text-sm text-gray-900 dark:text-white">{{ $laporan->periode_mulai?->translatedFormat('d F Y') ?? '-' }}</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Periode Selesai</label>
                    <p class="text-sm text-gray-900 dark:text-white">{{ $laporan->periode_selesai?->translatedFormat('d F Y') ?? '-' }}</p>
                </div>
            </div>
            @endif

            {{-- Ringkasan --}}
            @if($laporan->ringkasan)
            <div>
                <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Executive Summary</label>
                <p class="text-sm text-gray-900 dark:text-white whitespace-pre-wrap">{{ $laporan->ringkasan }}</p>
            </div>
            @endif

            {{-- Pembuat + Dibuat --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Pembuat</label>
                    <div class="flex items-center gap-2">
                        <div class="h-7 w-7 rounded-full bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center text-white font-semibold text-xs">
                            {{ substr($laporan->user->name ?? '-', 0, 1) }}
                        </div>
                        <span class="text-sm text-gray-900 dark:text-white">{{ $laporan->user->name ?? '-' }}</span>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Dibuat</label>
                    <p class="text-sm text-gray-900 dark:text-white">{{ $laporan->created_at->translatedFormat('d F Y H:i') }}</p>
                </div>
            </div>

            {{-- Diupdate --}}
            <div>
                <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Diupdate Pada</label>
                <p class="text-sm text-gray-900 dark:text-white">{{ $laporan->updated_at->translatedFormat('d F Y H:i') }}</p>
            </div>
        </div>
    </div>

    {{-- Word Document Card --}}
    @can('download', $laporan)
        <div class="mt-6 mb-6 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-3 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-blue-700 dark:text-blue-400" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm-1 1.5L18.5 9H13V3.5zM8.5 17l1.5-5 1.5 5 1.5-4.5 1 3.5h1l-2-6-1.5 4.5L10 10l-2 7h1z"/>
                    </svg>
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Dokumen Word Laporan Bulanan</h3>
                </div>

                {{-- Status Badge --}}
                @if($laporan->isDocProcessing())
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400">
                        <svg class="animate-spin w-3 h-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        {{ $laporan->doc_status === 'pending' ? 'Menunggu antrian...' : 'Sedang diproses...' }}
                    </span>
                @elseif($laporan->isDocCompleted())
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        Siap diunduh
                    </span>
                @elseif($laporan->isDocFailed())
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                        Gagal
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                        Belum digenerate
                    </span>
                @endif
            </div>

            <div class="p-6">
                {{-- Template Status Info --}}
                @if($laporan->dataKapal)
                    @if($laporan->dataKapal->hasTemplate('bulanan'))
                        <div class="mb-4 flex items-start gap-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg">
                            <svg class="w-4 h-4 text-green-600 dark:text-green-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <p class="text-sm text-green-700 dark:text-green-400">
                                Template khusus tersedia untuk proyek <strong>{{ $laporan->dataKapal->nama }}</strong>. Dokumen akan digenerate menggunakan template khusus.
                            </p>
                        </div>
                    @else
                        <div class="mb-4 flex items-start gap-2 p-3 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-lg">
                            <svg class="w-4 h-4 text-yellow-600 dark:text-yellow-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                            <p class="text-sm text-yellow-700 dark:text-yellow-400">
                                Template khusus belum tersedia untuk proyek <strong>{{ $laporan->dataKapal->nama }}</strong>. Dokumen akan digenerate menggunakan template default.
                                @can('data_kapal_upload_template')
                                    <a href="{{ route('master-data.data-kapal') }}" wire:navigate class="underline hover:text-yellow-800 dark:hover:text-yellow-300">Upload template di Master Data Kapal</a>
                                @endcan
                            </p>
                        </div>
                    @endif
                @endif

                @if($laporan->isPdfFailed())
                    <div class="mb-4 flex items-start gap-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                        <svg class="w-4 h-4 text-red-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <p class="text-sm text-red-700 dark:text-red-400">Release PDF gagal: {{ $laporan->pdf_error ?? 'Terjadi kesalahan saat konversi PDF.' }}</p>
                    </div>
                @endif

                @if($laporan->isDocFailed())
                    <div class="mb-4 flex items-start gap-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                        <svg class="w-4 h-4 text-red-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <p class="text-sm text-red-700 dark:text-red-400">{{ $laporan->doc_error ?? 'Terjadi kesalahan saat generate dokumen.' }}</p>
                    </div>
                @endif

                @if($laporan->isDocCompleted())
                    <div class="mb-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 rounded-lg">
                        <div class="flex items-center gap-3 min-w-0">
                            <svg class="w-8 h-8 text-blue-700 dark:text-blue-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-emerald-800 dark:text-emerald-300 truncate">{{ $laporan->doc_name }}</p>
                                @if($laporan->doc_generated_at)
                                    <p class="text-xs text-emerald-600 dark:text-emerald-400">
                                        Digenerate: {{ $laporan->doc_generated_at->translatedFormat('d F Y, H:i') }}
                                    </p>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-2 flex-shrink-0">
                            @can('download', $laporan)
                                <button wire:click="downloadWord"
                                    x-data="{ loading: false }"
                                    x-on:click="loading = true; setTimeout(() => loading = false, 2000)"
                                    title="Download Dokumen Word"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold rounded-lg bg-blue-600 hover:bg-blue-700 text-white transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 shadow-sm">
                                    <svg x-show="!loading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                    </svg>
                                    <svg x-show="loading" x-cloak class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    Word
                                </button>
                            @endcan
                            @if($laporan->hasPdf() && $laporan->isPdfCompleted())
                                @can('download', $laporan)
                                    <button wire:click="downloadPdf"
                                        x-data="{ loading: false }"
                                        x-on:click="loading = true; setTimeout(() => loading = false, 2000)"
                                        title="Download PDF Rilis"
                                        class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold rounded-lg bg-red-600 hover:bg-red-700 text-white transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 shadow-sm">
                                        <svg x-show="!loading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                        </svg>
                                        <svg x-show="loading" x-cloak class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        PDF
                                    </button>
                                @endcan
                            @endif
                            @can('download', $laporan)
                                <button wire:click="confirmDeleteDoc"
                                    wire:loading.attr="disabled"
                                    wire:target="confirmDeleteDoc,deleteDoc"
                                    title="Hapus Dokumen"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold rounded-lg bg-red-600 hover:bg-red-700 text-white transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 shadow-sm disabled:opacity-60">
                                    <svg wire:loading.class="hidden" wire:target="confirmDeleteDoc,deleteDoc" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                    <svg wire:loading wire:target="confirmDeleteDoc,deleteDoc" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                </button>
                            @endcan
                        </div>
                    </div>
                @elseif(!$laporan->isDocProcessing())
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                        Generate dokumen Word (.docx) berdasarkan data laporan ini. Proses dilakukan di background — Anda dapat meninggalkan halaman ini dan kembali nanti.
                    </p>
                @endif

                <div class="flex items-center gap-3 flex-wrap">
                    {{-- Generate / Regenerate button --}}
                    @if(!$laporan->isDocProcessing())
                        <button wire:click="confirmRegenerate"
                            wire:loading.attr="disabled"
                            wire:target="confirmRegenerate,generateWord"
                            class="inline-flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm shadow-indigo-500/20 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 disabled:opacity-60">
                            <svg wire:loading.class="hidden" wire:target="confirmRegenerate,generateWord" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                @if($laporan->isDocCompleted())
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                @else
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                @endif
                            </svg>
                            <svg wire:loading wire:target="confirmRegenerate,generateWord" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span wire:loading.remove wire:target="confirmRegenerate,generateWord">
                                {{ $laporan->isDocCompleted() ? 'Generate Ulang' : ($laporan->isDocFailed() ? 'Coba Generate Ulang' : 'Generate Word') }}
                            </span>
                            <span wire:loading wire:target="confirmRegenerate,generateWord">Memproses...</span>
                        </button>
                        @if($laporan->isDocCompleted())
                            @can('download', $laporan)
                            @if($laporan->isPdfProcessing())
                                <button disabled
                                    class="inline-flex items-center gap-1.5 px-4 py-2.5 text-sm font-medium rounded-lg bg-red-100 text-red-600 dark:bg-red-900/30 dark:text-red-400 cursor-not-allowed opacity-75">
                                    <svg class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    {{ $laporan->pdf_status === 'pending' ? 'Menunggu antrian...' : 'Merilis PDF...' }}
                                </button>
                            @else
                                <button wire:click="confirmReleasePdf"
                                    wire:loading.attr="disabled"
                                    wire:target="confirmReleasePdf"
                                    title="Konversi dokumen Word menjadi PDF rilis"
                                    class="inline-flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold rounded-lg bg-red-600 hover:bg-red-700 text-white shadow-sm shadow-red-500/20 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 disabled:opacity-60">
                                    <svg wire:loading.class="hidden" wire:target="confirmReleasePdf" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                    </svg>
                                    <svg wire:loading wire:target="confirmReleasePdf" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <span wire:loading.remove wire:target="confirmReleasePdf">
                                        {{ $laporan->isPdfFailed() ? 'Coba Release Lagi' : 'Release PDF' }}
                                    </span>
                                    <span wire:loading wire:target="confirmReleasePdf">Memproses...</span>
                                </button>
                            @endif
                            @endcan
                        @endif
                    @else
                        <button disabled
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400 cursor-not-allowed opacity-75">
                            <svg class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            Sedang Diproses...
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endcan

    {{-- Lembar Pengesahan (tanda tangan basah, PDF) --}}
    @can('update', $laporan)
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden mt-6" @if($laporan->isPengesahanProcessing()) wire:poll.3s @endif>
        <div class="px-5 py-3 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <svg class="w-5 h-5 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Lembar Pengesahan</h3>
            </div>
            @if($laporan->isPengesahanProcessing())
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400">
                    <svg class="animate-spin w-3 h-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    {{ $laporan->pengesahan_status === 'pending' ? 'Menunggu antrian...' : 'Sedang diproses...' }}
                </span>
            @elseif($laporan->isPengesahanFailed())
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                    Gagal
                </span>
            @elseif($laporan->pengesahan_path && $laporan->isPengesahanCompleted())
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    Terupload
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-center text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                    Belum diupload
                </span>
            @endif
        </div>
        <div class="p-6">
            <div class="mb-4 flex items-start gap-2 p-3 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg">
                <svg class="w-4 h-4 text-blue-600 dark:text-blue-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="text-sm text-blue-700 dark:text-blue-400">
                    Upload scan lembar pengesahan bertanda tangan basah dalam format <strong>PDF</strong>. Saat dokumen dirilis ke PDF, halaman pengesahan dari Word akan digantikan file ini.
                </p>
            </div>

            @if($laporan->isPengesahanFailed())
                <div class="mb-4 flex items-start gap-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                    <svg class="w-4 h-4 text-red-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <p class="text-sm text-red-700 dark:text-red-400">Upload lembar pengesahan gagal: {{ $laporan->pengesahan_error ?? 'Terjadi kesalahan.' }}</p>
                </div>
            @endif

            @if($laporan->pengesahan_path && $laporan->isPengesahanCompleted())
                <div class="mb-4 flex items-center gap-3 p-4 bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 rounded-lg">
                    <svg class="w-8 h-8 text-red-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-emerald-800 dark:text-emerald-300 truncate">{{ $laporan->pengesahan_name }}</p>
                        <p class="text-xs text-emerald-600 dark:text-emerald-400">
                            {{ $laporan->pengesahan_size ? format_number_id($laporan->pengesahan_size / 1024, 0).' KB' : '' }}
                            @if($laporan->pengesahan_processed_at) · Diupload {{ $laporan->pengesahan_processed_at->translatedFormat('d M Y, H:i') }} @endif
                            · Dipakai sebagai halaman pengesahan pada PDF rilis
                        </p>
                    </div>
                    <button wire:click="downloadPengesahan" wire:loading.attr="disabled" wire:target="downloadPengesahan"
                        title="Download lembar pengesahan" aria-label="Download lembar pengesahan"
                        class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300 disabled:opacity-50 focus:ring-2 focus:ring-blue-500">
                        <svg wire:loading.class="hidden" wire:target="downloadPengesahan" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <svg wire:loading wire:target="downloadPengesahan" class="animate-spin w-5 h-5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/></svg>
                    </button>
                    <button wire:click="confirmDeletePengesahan" wire:loading.attr="disabled" wire:target="confirmDeletePengesahan"
                        title="Hapus lembar pengesahan" aria-label="Hapus lembar pengesahan"
                        class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300 disabled:opacity-50 focus:ring-2 focus:ring-blue-500">
                        <svg wire:loading.class="hidden" wire:target="confirmDeletePengesahan" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m-9-9h14M9 7V4h6v3"/></svg>
                        <svg wire:loading wire:target="confirmDeletePengesahan" class="animate-spin w-5 h-5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/></svg>
                    </button>
                </div>
            @endif

            <form wire:submit="savePengesahan"
                x-data="{ dragging: false }"
                x-on:dragover.prevent="dragging = true"
                x-on:dragleave.prevent="dragging = false"
                x-on:drop.prevent="dragging = false; if ($event.dataTransfer.files.length) { $refs.pengesahanInput.files = $event.dataTransfer.files; $refs.pengesahanInput.dispatchEvent(new Event('change', { bubbles: true })); }">
                <div
                    :class="dragging ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/20 dark:border-blue-500 ring-2 ring-blue-500/20' : 'border-gray-300 dark:border-gray-600 hover:border-blue-400 dark:hover:border-blue-500'"
                    class="flex flex-col sm:flex-row sm:items-center gap-3 px-4 py-3 border-2 border-dashed rounded-lg transition-all">
                    <label class="flex items-center gap-3 flex-1 min-w-0 cursor-pointer">
                        <span class="flex items-center justify-center w-10 h-10 rounded-lg flex-shrink-0 transition-colors"
                            :class="dragging ? 'bg-blue-100 dark:bg-blue-900/40 text-blue-600 dark:text-blue-400' : 'bg-gray-100 dark:bg-gray-700 text-gray-400 dark:text-gray-500'">
                            <svg wire:loading.remove wire:target="pengesahanFile" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                            </svg>
                            <svg wire:loading wire:target="pengesahanFile" class="animate-spin w-5 h-5 text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </span>
                        <span class="flex-1 min-w-0">
                            @if($pengesahanFile)
                                <span class="block text-sm font-medium text-gray-900 dark:text-white truncate">{{ $pengesahanFile->getClientOriginalName() }}</span>
                                <span wire:loading.remove wire:target="pengesahanFile" class="block text-xs text-gray-500 dark:text-gray-400">Klik atau seret file lain untuk mengganti</span>
                                <span wire:loading wire:target="pengesahanFile" class="block text-xs text-blue-600 dark:text-blue-400">Mengunggah file...</span>
                            @else
                                <span wire:loading.remove wire:target="pengesahanFile" class="block text-sm font-medium text-gray-500 dark:text-gray-400">Seret &amp; letakkan PDF di sini, atau <span class="text-blue-600 dark:text-blue-400">pilih file</span></span>
                                <span wire:loading.remove wire:target="pengesahanFile" class="block text-xs text-gray-400 dark:text-gray-500">Hanya PDF · maks {{ format_number_id(get_max_upload_size() / 1024, 0) }} MB</span>
                                <span wire:loading wire:target="pengesahanFile" class="block text-sm text-blue-600 dark:text-blue-400">Mengunggah file...</span>
                            @endif
                        </span>
                        <input x-ref="pengesahanInput" type="file" wire:model="pengesahanFile" accept="application/pdf" class="sr-only" />
                    </label>
                    <x-loading-button type="submit" target="savePengesahan" variant="primary" size="sm" loadingText="Mengunggah..." class="w-full sm:w-auto flex-shrink-0" :disabled="$laporan->isPengesahanProcessing()">
                        <x-slot:icon><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg></x-slot:icon>
                        {{ $laporan->pengesahan_path ? 'Ganti' : 'Upload' }}
                    </x-loading-button>
                </div>
                <x-input-error :messages="$errors->get('pengesahanFile')" />
            </form>
        </div>
    </div>
    @endcan

    {{-- Laporan Mingguan dalam Bulan Ini --}}
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden mt-6">
        <div class="px-5 py-3 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">
                Laporan Mingguan dalam Bulan Ini
                <span class="inline-block ml-2 px-2 py-0.5 text-xs font-semibold text-center rounded-full @if($laporanMingguanBulan->count() > 0) bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-200 @else bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300 @endif">
                    {{ $laporanMingguanBulan->count() }} laporan
                </span>
            </h3>
        </div>
        <div class="p-5">
            @if($laporanMingguanBulan->isEmpty())
                <div class="flex flex-col items-center justify-center py-8 text-center">
                    <svg class="w-12 h-12 text-gray-300 dark:text-gray-600 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada laporan mingguan pada bulan ini</p>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Progress bulanan dihitung dari realisasi laporan mingguan</p>
                </div>
            @else
                <div class="space-y-2">
                    @foreach($laporanMingguanBulan as $mingguan)
                        <div class="flex items-center gap-3 p-2 bg-gray-50 dark:bg-gray-700 rounded-lg" wire:key="bulan-mingguan-{{ $mingguan->id }}">
                            <div class="flex items-center justify-center w-8 h-8 bg-purple-100 dark:bg-purple-900/40 rounded-lg flex-shrink-0">
                                <span class="text-xs font-bold text-purple-700 dark:text-purple-300">M{{ $mingguan->minggu_ke }}</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <a href="{{ route('laporan-mingguan.show', [$dataKapal, $mingguan]) }}" wire:navigate
                                    class="font-medium text-gray-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400">
                                    {{ $mingguan->judul }}
                                </a>
                                <div class="text-xs text-gray-500 dark:text-gray-400">
                                    @if($mingguan->periode_mulai && $mingguan->periode_selesai)
                                        {{ $mingguan->periode_mulai->translatedFormat('d M Y') }} – {{ $mingguan->periode_selesai->translatedFormat('d M Y') }}
                                    @else
                                        {{ $mingguan->tanggal_laporan->translatedFormat('d M Y') }}
                                    @endif
                                </div>
                            </div>
                            @if($mingguan->total_progress !== null)
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-center text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400 whitespace-nowrap">
                                    +{{ format_number_id((float) $mingguan->total_progress, 2) }}%
                                </span>
                            @endif
                            @can('generateWord', $mingguan)
                                @if($mingguan->isDocProcessing())
                                    <span class="inline-flex items-center gap-1.5 px-2 py-1 text-xs font-medium text-gray-500 dark:text-gray-400 flex-shrink-0" title="Dokumen sedang digenerate">
                                        <svg class="animate-spin w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                                        </svg>
                                        Memproses
                                    </span>
                                @elseif(!$mingguan->isDocCompleted())
                                    <x-loading-button wire:click="generateMingguanDoc({{ $mingguan->id }})" target="generateMingguanDoc({{ $mingguan->id }})" variant="primary" size="xs" loadingText="Proses" class="w-24 justify-center flex-shrink-0" title="Generate dokumen Word laporan mingguan ini">
                                        Generate
                                    </x-loading-button>
                                @endif
                            @endcan
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Kurva S Bulanan Chart --}}
    <x-kurva-s-chart-card
        :chartData="$kurvaSChartData"
        :dataKapalNama="$dataKapalNama"
        :showStats="true"
        :showMingguBadge="false"
        :totalRencana="$totalRencana"
        :totalAktual="$totalAktual"
        height="300px"
        class="mt-6"
    />

    {{-- Riwayat Progress Bulanan per Work Group --}}
    <x-laporan-mingguan.riwayat-progress-card
        :workGroups="$workGroupsForHistory"
        :progressHistory="$progressHistory"
        unitLabel="Bulan"
        class="mt-6"
    />

    {{-- Laporan External --}}
    <x-laporan-mingguan.external-reports-show-section :laporanExternal="$laporan->laporanExternal" />

    {{-- Regenerate Confirmation Modal --}}
    @include('livewire.laporan-bulanan.partials.missing-reports')

    <x-document-confirm-modal
        :show="$showRegenerateConfirm"
        showProperty="showRegenerateConfirm"
        title="Generate Ulang Dokumen Word?"
        message="Tindakan ini akan menghapus dokumen yang sudah ada."
        type="regenerate"
        :docName="$laporan->doc_name"
        confirmAction="generateWord"
        cancelAction="cancelRegenerate"
    />

    {{-- Delete Document Confirmation Modal --}}
    <x-document-confirm-modal
        :show="$showDeleteDocConfirm"
        showProperty="showDeleteDocConfirm"
        title="Hapus Dokumen Word?"
        message="Tindakan ini tidak dapat dibatalkan."
        type="delete"
        :docName="$laporan->doc_name"
        confirmAction="deleteDoc"
        cancelAction="cancelDeleteDoc"
    />

    {{-- Release PDF Confirmation Modal --}}
    <x-document-confirm-modal
        :show="$showReleaseConfirm"
        showProperty="showReleaseConfirm"
        title="Release Dokumen ke PDF?"
        message="Dokumen Word tetap tersimpan dan akan dikonversi menjadi PDF rilis. Hanya PDF rilis lama, jika ada, yang akan diganti."
        type="release"
        :docName="$laporan->doc_name"
        confirmAction="releasePdf"
        cancelAction="cancelReleasePdf"
    />

    {{-- Delete Lembar Pengesahan Confirmation Modal --}}
    <x-document-confirm-modal
        :show="$showDeletePengesahanConfirm"
        showProperty="showDeletePengesahanConfirm"
        title="Hapus Lembar Pengesahan?"
        message="File pengesahan yang diupload akan dihapus. PDF rilis akan dirilis ulang memakai halaman pengesahan dari dokumen Word."
        type="delete"
        :docName="$laporan->pengesahan_name"
        confirmAction="deletePengesahan"
        cancelAction="cancelDeletePengesahan"
    />
</div>
