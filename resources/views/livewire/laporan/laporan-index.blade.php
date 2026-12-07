<div>
    {{-- Header --}}
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Manajemen Laporan</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pilih data proyek untuk melihat dan mengelola laporan pengawasan pembangunan</p>
    </div>

    {{-- Search + Filter + Actions --}}
    <div class="mb-6 flex flex-col lg:flex-row lg:items-center gap-3">
        <div class="flex-1">
            <input wire:model.live.debounce.300ms="search" type="text" placeholder="Cari data proyek..."
                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white">
        </div>

        <x-filter-popover :filters="['ownerFilter', 'galanganFilter']" :per-page="true">
            <div>
                <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Owner</label>
                <x-searchable-select
                    wire:model.live="ownerFilter"
                    :options="collect($owners)->map(fn($c) => ['value' => $c->id, 'label' => $c->name])->toArray()"
                    placeholder="Semua Owner"
                    searchPlaceholder="Cari owner..."
                />
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Galangan</label>
                <x-searchable-select
                    wire:model.live="galanganFilter"
                    :options="collect($galangans)->map(fn($g) => ['value' => $g->id, 'label' => $g->nama])->toArray()"
                    placeholder="Semua Galangan"
                    searchPlaceholder="Cari galangan..."
                />
            </div>
        </x-filter-popover>

        <div class="flex items-center gap-2 flex-wrap">
            @can('exportExcel', \App\Models\LaporanHarian::class)
                <x-loading-button wire:click="exportExcel" target="exportExcel" variant="success" size="md" loadingText="Exporting..." title="Export Excel">
                    <x-slot:icon>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </x-slot:icon>
                    Excel
                </x-loading-button>
            @endcan
            @can('exportPdf', \App\Models\LaporanHarian::class)
                <x-loading-button wire:click="exportPdf" target="exportPdf" variant="danger" size="md" loadingText="Exporting..." title="Export PDF">
                    <x-slot:icon>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    </x-slot:icon>
                    PDF
                </x-loading-button>
            @endcan
        </div>
    </div>

    {{-- Breadcrumb folder aktif --}}
    @if($currentFolder)
        <div class="mb-4 flex items-center gap-2 text-sm">
            <button type="button" wire:click="backToRoot" wire:target="backToRoot" wire:loading.attr="disabled"
                class="p-1.5 rounded-lg text-gray-500 hover:text-gray-700 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-gray-200 dark:hover:bg-gray-700 transition-colors disabled:opacity-50"
                title="Kembali ke daftar utama">
                <svg wire:loading.class="hidden" wire:target="backToRoot" class="w-4 h-4 -rotate-90" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18"/>
                </svg>
                <svg wire:loading wire:target="backToRoot" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </button>
            <button type="button" wire:click="backToRoot" wire:target="backToRoot"
                class="font-medium text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 transition-colors">
                Manajemen Laporan
            </button>
            <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
            </svg>
            <span class="inline-flex min-w-0 items-center gap-1.5 font-semibold text-gray-900 dark:text-white" title="{{ $currentFolder->name }}">
                <svg class="h-4 w-4 shrink-0 text-amber-500" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M19.5 21a3 3 0 003-3v-4.5a3 3 0 00-3-3h-15a3 3 0 00-3 3V18a3 3 0 003 3h15zM1.5 10.146V6a3 3 0 013-3h5.379a3 3 0 012.12.879l2.122 2.121a3 3 0 002.12.88h5.26a3 3 0 013 3v.267"/>
                </svg>
                <span class="truncate">{{ $currentFolder->name }}</span>
            </span>
            <span class="shrink-0 text-xs text-gray-400 dark:text-gray-500">({{ $dataKapalList->total() }} proyek)</span>
        </div>
    @endif

    {{-- Grid kartu folder read-only (hanya di root — folder tidak bertingkat, menggantikan tabel) --}}
    @if(!$currentFolder)
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 {{ $dataKapalList ? 'mb-6' : '' }}">
            @foreach($folders as $folder)
                <button type="button" wire:click="openFolder({{ $folder->id }})" wire:target="openFolder({{ $folder->id }})"
                    wire:loading.attr="disabled" wire:key="folder-{{ $folder->id }}"
                    class="flex flex-col items-start gap-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm text-left transition-all hover:border-blue-300 hover:shadow-md dark:border-gray-700 dark:bg-gray-800 dark:hover:border-blue-700 disabled:opacity-50">
                    <svg wire:loading.class="hidden" wire:target="openFolder({{ $folder->id }})"
                        class="h-12 w-12 flex-shrink-0 text-amber-500 dark:text-amber-400" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M19.5 21a3 3 0 003-3v-4.5a3 3 0 00-3-3h-15a3 3 0 00-3 3V18a3 3 0 003 3h15zM1.5 10.146V6a3 3 0 013-3h5.379a3 3 0 012.12.879l2.122 2.121a3 3 0 002.12.88h5.26a3 3 0 013 3v.267"/>
                    </svg>
                    <svg wire:loading wire:target="openFolder({{ $folder->id }})"
                        class="h-12 w-12 flex-shrink-0 animate-spin text-amber-500 dark:text-amber-400" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span class="min-w-0 w-full">
                        <span class="block truncate text-base font-semibold text-gray-900 dark:text-white" title="{{ $folder->name }}">{{ $folder->name }}</span>
                        @if(isset($folder->matched_data_kapal_count) && $folder->matched_data_kapal_count > 0)
                            <span class="mt-0.5 block text-xs font-medium text-green-600 dark:text-green-400">{{ $folder->matched_data_kapal_count }} cocok dari {{ $folder->data_kapal_count }} proyek</span>
                        @else
                            <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{{ $folder->data_kapal_count }} proyek</span>
                        @endif
                    </span>
                </button>
            @endforeach
        </div>
    @endif

    {{-- Table --}}
    @if($dataKapalList)
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm overflow-hidden">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-900">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Data Proyek</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Owner</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Galangan</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Laporan</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Progress</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Laporan Terakhir</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Dibuat / Diubah</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($dataKapalList as $dataKapal)
                        <tr wire:key="kapal-{{ $dataKapal->id }}" class="hover:bg-blue-50 dark:hover:bg-blue-900/10 transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10">
                                        <div class="h-10 w-10 rounded-full bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center text-white font-semibold text-xs">
                                            {{ strtoupper(substr($dataKapal->nama, 0, 2)) }}
                                        </div>
                                    </div>
                                    <div class="ml-4">
                                        <div class="flex items-center gap-2">
                                            <div class="text-sm font-medium text-gray-900 dark:text-white">{{ $dataKapal->nama }}</div>
                                            <span class="inline-block px-1.5 py-0.5 rounded text-center text-xs font-mono font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                                                title="Kode proyek">{{ $dataKapal->kode }}</span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($dataKapal->owner)
                                    <div class="text-sm text-gray-900 dark:text-white">{{ $dataKapal->owner->name }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $dataKapal->owner->code }}</div>
                                @else
                                    <span class="text-sm text-gray-400 dark:text-gray-500">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($dataKapal->galangan)
                                    <div class="text-sm text-gray-900 dark:text-white">{{ $dataKapal->galangan->nama }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $dataKapal->galangan->kode }}</div>
                                @else
                                    <span class="text-sm text-gray-400 dark:text-gray-500">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs text-gray-500 dark:text-gray-400 w-16">Harian:</span>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-center text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                            {{ $dataKapal->laporan_harian_count }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs text-gray-500 dark:text-gray-400 w-16">Mingguan:</span>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-center text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                            {{ $dataKapal->laporan_mingguan_count }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs text-gray-500 dark:text-gray-400 w-16">Bulanan:</span>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-center text-xs font-medium bg-emerald-100 text-emerald-800 dark:bg-emerald-900/20 dark:text-emerald-400">
                                            {{ $dataKapal->laporan_bulanan_count }}
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($dataKapal->progress_aktual !== null)
                                    <div class="flex items-center gap-2">
                                        <div class="w-16 bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                            <div class="bg-blue-600 h-2 rounded-full" style="width: {{ min(100, $dataKapal->progress_aktual) }}%"></div>
                                        </div>
                                        <span class="text-sm font-medium text-gray-900 dark:text-white">{{ format_number_id($dataKapal->progress_aktual, 1, true) }}%</span>
                                    </div>
                                @else
                                    <span class="text-sm text-gray-400 dark:text-gray-500">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($dataKapal->laporan_harian_max_tanggal_laporan)
                                    <div class="text-sm text-gray-900 dark:text-white">{{ \Carbon\Carbon::parse($dataKapal->laporan_harian_max_tanggal_laporan)->translatedFormat('d M Y') }}</div>
                                @else
                                    <span class="text-sm text-gray-400 dark:text-gray-500">Belum ada</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                                <div>Dibuat: {{ $dataKapal->createdBy?->name ?? '—' }}</div>
                                <div class="text-gray-400 dark:text-gray-500">Diubah: {{ $dataKapal->updatedBy?->name ?? '—' }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right">
                                <x-loading-button wire:click="openLaporan({{ $dataKapal->id }})"
                                    target="openLaporan({{ $dataKapal->id }})"
                                    variant="primary" size="sm" loadingText="Memuat..."
                                    title="Buka laporan {{ $dataKapal->nama }}"
                                    class="w-24"
                                    wire:key="btn-open-{{ $dataKapal->id }}">
                                    <x-slot:icon>
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                        </svg>
                                    </x-slot:icon>
                                    Buka
                                </x-loading-button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center">
                                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                                </svg>
                                @if($search || $ownerFilter || $galanganFilter)
                                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Tidak ada data proyek yang cocok dengan filter</p>
                                @else
                                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Belum ada data proyek yang dapat diakses</p>
                                    <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">Hubungi administrator untuk mendapatkan akses ke data proyek</p>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($dataKapalList->hasPages())
            <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700">
                {{ $dataKapalList->links() }}
            </div>
        @endif
    </div>
    @endif
</div>
