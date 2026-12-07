@props([
    'laporanExternal' => null,
])

@php
    use App\Enums\LaporanExternalKategori;

    $grouped = $laporanExternal ? $laporanExternal->groupBy(fn ($e) => $e->kategori?->value ?? LaporanExternalKategori::Lainnya->value) : collect();
@endphp

@if($laporanExternal && $laporanExternal->count() > 0)
<div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden mt-6">
    <div class="px-5 py-3 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
        <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">
            Dokumen Pendukung
            <span class="inline-block ml-2 px-2 py-0.5 text-xs font-semibold text-center rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                {{ $laporanExternal->count() }}
            </span>
        </h3>
    </div>
    <div class="p-5">
        <div class="space-y-4">
            @foreach(LaporanExternalKategori::cases() as $groupIndex => $kategori)
                @php
                    $rows = $grouped->get($kategori->value, collect());
                @endphp
                @if($rows->isNotEmpty())
                    <div>
                        <div class="flex items-center gap-2 mb-2">
                            <span class="text-xs font-bold text-gray-500 dark:text-gray-400 tabular-nums">{{ $groupIndex + 1 }}.</span>
                            <span class="text-xs font-semibold uppercase tracking-wide text-gray-700 dark:text-gray-300">{{ $kategori->label() }}</span>
                            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-semibold rounded-full {{ $kategori->badgeClass() }}">{{ $rows->count() }}</span>
                        </div>
                        <div class="space-y-2">
                            @foreach($rows->values() as $rowIndex => $external)
                                <div wire:key="external-show-{{ $external->id }}" class="grid grid-cols-[auto_1.25rem_minmax(0,1fr)_auto] items-start gap-2 p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                                    <span class="pt-0.5 text-xs font-semibold text-gray-400 dark:text-gray-500 tabular-nums">{{ $groupIndex + 1 }}.{{ $rowIndex + 1 }}</span>
                                    @if($external->isFileProcessing())
                                        <svg class="animate-spin w-5 h-5 text-blue-500 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                    @elseif($external->isFileFailed())
                                        <svg class="w-5 h-5 text-red-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                    @else
                                        <svg class="w-5 h-5 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                        </svg>
                                    @endif
                                    <div class="min-w-0 space-y-1 [overflow-wrap:anywhere]">
                                        <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $external->judul }}</p>
                                        @if($external->isSertifikat())
                                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $external->sertifikatMeta() }}</p>
                                        @endif
                                        @if($external->deskripsi)
                                            <p class="text-xs text-gray-500 dark:text-gray-400 whitespace-pre-line">{{ $external->deskripsi }}</p>
                                        @endif
                                        @if($external->isFileFailed() && $external->file_error)
                                            <p class="text-xs text-red-600 dark:text-red-400">{{ $external->file_error }}</p>
                                        @endif
                                        @if($external->file_name)
                                            @php
                                                $extension = strtoupper(pathinfo($external->file_name, PATHINFO_EXTENSION));
                                            @endphp
                                            <div class="pt-1 text-xs text-gray-500 dark:text-gray-400">
                                                <p>{{ $external->file_name }}</p>
                                                <p class="mt-1">{{ $extension }}
                                                    @if($external->file_size)
                                                        • {{ format_number_id($external->file_size / 1024, 1) }} KB
                                                    @endif
                                                </p>
                                            </div>
                                        @endif
                                    </div>
                                    @if($external->hasFile() && $external->isFileCompleted())
                                        <button wire:click="downloadExternalFile({{ $external->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="downloadExternalFile({{ $external->id }})"
                                            class="text-blue-500 hover:text-blue-700 p-1.5 transition-colors bg-transparent border-none cursor-pointer disabled:opacity-50"
                                            title="Download">
                                            <svg wire:loading.remove wire:target="downloadExternalFile({{ $external->id }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                            </svg>
                                            <svg wire:loading wire:target="downloadExternalFile({{ $external->id }})" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
</div>
@endif
