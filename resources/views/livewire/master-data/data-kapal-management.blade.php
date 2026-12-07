<div>
    <div class="mb-6 flex flex-col lg:flex-row lg:items-center gap-3">
        <div class="flex-1">
            <input wire:model.live.debounce.300ms="search" type="text" placeholder="Cari nama / kode kapal..."
                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white">
        </div>

        <x-filter-popover :filters="['ownerFilter', 'galanganFilter', 'statusFilter']" :per-page="true">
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
            <div>
                <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Status</label>
                <x-searchable-select
                    wire:model.live="statusFilter"
                    :options="collect($statuses)->map(fn($s) => ['value' => $s->value, 'label' => $s->label()])->toArray()"
                    placeholder="Semua Status"
                    searchPlaceholder="Cari status..."
                />
            </div>
        </x-filter-popover>

        <div class="flex items-center gap-2 flex-wrap">
            @can('data_kapal_download_template')
                <x-loading-button wire:click="openDownloadTemplateModal" target="openDownloadTemplateModal" variant="secondary" size="md" loadingText="Memuat..." title="Download Template">
                    <x-slot:icon>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </x-slot:icon>
                    Download Template
                </x-loading-button>
            @endcan
            @can('data_kapal_export_excel')
                <x-loading-button wire:click="exportExcel" target="exportExcel" variant="success" size="md" loadingText="Exporting..." title="Export Excel">
                    <x-slot:icon>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </x-slot:icon>
                    Excel
                </x-loading-button>
            @endcan
            @can('data_kapal_export_pdf')
                <x-loading-button wire:click="exportPdf" target="exportPdf" variant="danger" size="md" loadingText="Exporting..." title="Export PDF">
                    <x-slot:icon>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    </x-slot:icon>
                    PDF
                </x-loading-button>
            @endcan
            @can('data_kapal_update')
                @if(!$currentFolder)
                    <x-loading-button wire:click="createFolder" target="createFolder" variant="secondary" size="md" loadingText="Memuat..." title="Tambah Folder" class="flex-1 lg:flex-none">
                        <x-slot:icon>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10.5v6m3-3H9m4.06-7.19l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z"/></svg>
                        </x-slot:icon>
                        Buat Folder
                    </x-loading-button>
                @endif
            @endcan
            @can('data_kapal_create')
                <x-loading-button wire:click="create" target="create" variant="primary" size="md" loadingText="Memuat..." class="flex-1 lg:flex-none">
                    <x-slot:icon>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    </x-slot:icon>
                    Tambah Kapal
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
                Data Proyek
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

    {{-- Grid kartu folder (hanya di root — folder tidak bertingkat, menggantikan tabel) --}}
    @if(!$currentFolder)
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 {{ $dataKapalList ? 'mb-6' : '' }}">
            @foreach($folders as $folder)
                <div wire:key="folder-{{ $folder->id }}"
                    class="group relative flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition-all hover:border-blue-300 hover:shadow-md dark:border-gray-700 dark:bg-gray-800 dark:hover:border-blue-700">
                    <button type="button" wire:click="openFolder({{ $folder->id }})" wire:target="openFolder({{ $folder->id }})"
                        wire:loading.attr="disabled"
                        class="flex min-w-0 flex-1 flex-col items-start gap-3 text-left">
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
                    <div class="mt-3 flex items-center justify-end gap-1 border-t border-gray-100 pt-3 dark:border-gray-700">
                        @can('data_kapal_update')
                            <button type="button" wire:click="editFolder({{ $folder->id }})"
                                wire:loading.attr="disabled"
                                wire:target="editFolder({{ $folder->id }})"
                                class="p-1.5 text-blue-600 hover:text-blue-900 hover:bg-blue-50 rounded-lg dark:text-blue-400 dark:hover:text-blue-300 dark:hover:bg-blue-900/20 disabled:opacity-50 transition-colors"
                                title="Ubah nama folder">
                                <svg wire:loading.class="hidden" wire:target="editFolder({{ $folder->id }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                                <svg wire:loading wire:target="editFolder({{ $folder->id }})" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            </button>
                            <button type="button" wire:click="confirmDeleteFolder({{ $folder->id }})"
                                wire:loading.attr="disabled"
                                wire:target="confirmDeleteFolder({{ $folder->id }})"
                                class="p-1.5 text-red-600 hover:text-red-900 hover:bg-red-50 rounded-lg dark:text-red-400 dark:hover:text-red-300 dark:hover:bg-red-900/20 disabled:opacity-50 transition-colors"
                                title="Hapus folder">
                                <svg wire:loading.class="hidden" wire:target="confirmDeleteFolder({{ $folder->id }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                                <svg wire:loading wire:target="confirmDeleteFolder({{ $folder->id }})" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            </button>
                        @endcan
                    </div>
                </div>
            @endforeach

            {{-- Kartu tambah folder --}}
            @can('data_kapal_update')
                <button type="button" wire:click="createFolder" wire:target="createFolder" wire:loading.attr="disabled"
                    class="flex min-h-[8.5rem] flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-gray-300 bg-transparent p-5 text-gray-400 transition-all hover:border-blue-400 hover:text-blue-600 hover:bg-blue-50/50 dark:border-gray-600 dark:text-gray-500 dark:hover:border-blue-600 dark:hover:text-blue-400 dark:hover:bg-blue-900/10 disabled:opacity-50">
                    <svg wire:loading.class="hidden" wire:target="createFolder" class="h-10 w-10" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10.5v6m3-3H9m4.06-7.19l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z"/>
                    </svg>
                    <svg wire:loading wire:target="createFolder" class="h-10 w-10 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span class="text-sm font-medium">Buat Folder</span>
                </button>
            @endcan
        </div>
    @endif

    @if($dataKapalList)
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-900">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Proyek</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Owner</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Galangan</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Template</th>
                        <x-sortable-header field="laporan_harian_count" :sort-field="$sortField" :sort-dir="$sortDir">Laporan</x-sortable-header>
                        <x-sortable-header field="kurva_s_adendums_count" :sort-field="$sortField" :sort-dir="$sortDir">Adendum</x-sortable-header>
                        <x-sortable-header field="status" :sort-field="$sortField" :sort-dir="$sortDir">Status</x-sortable-header>
                        <x-sortable-header field="updated_at" :sort-field="$sortField" :sort-dir="$sortDir">Dibuat / Diubah</x-sortable-header>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($dataKapalList as $dataKapal)
                        <tr wire:key="data-kapal-{{ $dataKapal->id }}" class="hover:bg-blue-50 dark:hover:bg-blue-900/10 transition-colors">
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
                                                title="Kode kapal">{{ $dataKapal->kode }}</span>
                                        </div>
                                        @if($dataKapal->hasPelaksanaan())
                                            <div class="text-xs text-gray-500 dark:text-gray-400"
                                                title="Periode pelaksanaan {{ $dataKapal->totalDurasiPelaksanaan() }} hari kalender">
                                                {{ $dataKapal->tanggal_mulai_pelaksanaan->translatedFormat('d M Y') }} – {{ $dataKapal->tanggal_selesai_efektif->translatedFormat('d M Y') }}
                                                <span class="text-gray-400 dark:text-gray-500">({{ $dataKapal->totalDurasiPelaksanaan() }} hari)</span>
                                            </div>
                                        @endif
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
                                    @foreach(\App\Models\DataKapal::TEMPLATE_TIPES as $tipe => $tipeLabel)
                                    <div wire:key="tpl-{{ $dataKapal->id }}-{{ $tipe }}" class="flex items-center gap-2">
                                        <span class="text-xs text-gray-500 dark:text-gray-400 w-16">{{ $tipeLabel }}:</span>
                                        @if($dataKapal->hasTemplate($tipe))
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-center text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                                </svg>
                                                Ada
                                            </span>
                                            @can('data_kapal_download_template')
                                                <button wire:click="downloadTemplate({{ $dataKapal->id }}, '{{ $tipe }}')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="downloadTemplate({{ $dataKapal->id }}, '{{ $tipe }}')"
                                                    class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300 disabled:opacity-50"
                                                    title="Download Template {{ $tipeLabel }}">
                                                    <svg wire:loading.class="hidden" wire:target="downloadTemplate({{ $dataKapal->id }}, '{{ $tipe }}')" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                                    </svg>
                                                    <svg wire:loading wire:target="downloadTemplate({{ $dataKapal->id }}, '{{ $tipe }}')" class="animate-spin w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                    </svg>
                                                </button>
                                            @endcan
                                            @can('data_kapal_upload_template')
                                                <button wire:click="openTemplateUploadModal({{ $dataKapal->id }}, '{{ $tipe }}')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="openTemplateUploadModal({{ $dataKapal->id }}, '{{ $tipe }}')"
                                                    class="text-amber-600 hover:text-amber-900 dark:text-amber-400 dark:hover:text-amber-300 disabled:opacity-50"
                                                    title="Ganti Template {{ $tipeLabel }}">
                                                    <svg wire:loading.class="hidden" wire:target="openTemplateUploadModal({{ $dataKapal->id }}, '{{ $tipe }}')" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                                    </svg>
                                                    <svg wire:loading wire:target="openTemplateUploadModal({{ $dataKapal->id }}, '{{ $tipe }}')" class="animate-spin w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                    </svg>
                                                </button>
                                                <button wire:click="confirmDeleteTemplate({{ $dataKapal->id }}, '{{ $tipe }}')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="confirmDeleteTemplate({{ $dataKapal->id }}, '{{ $tipe }}')"
                                                    class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300 disabled:opacity-50"
                                                    title="Hapus Template {{ $tipeLabel }}">
                                                    <svg wire:loading.class="hidden" wire:target="confirmDeleteTemplate({{ $dataKapal->id }}, '{{ $tipe }}')" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                    </svg>
                                                    <svg wire:loading wire:target="confirmDeleteTemplate({{ $dataKapal->id }}, '{{ $tipe }}')" class="animate-spin w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                    </svg>
                                                </button>
                                            @endcan
                                        @else
                                            @can('data_kapal_upload_template')
                                                <button wire:click="openTemplateUploadModal({{ $dataKapal->id }}, '{{ $tipe }}')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="openTemplateUploadModal({{ $dataKapal->id }}, '{{ $tipe }}')"
                                                    class="text-gray-500 hover:text-blue-600 dark:text-gray-400 dark:hover:text-blue-400 disabled:opacity-50"
                                                    title="Upload Template {{ $tipeLabel }}">
                                                    <svg wire:loading.class="hidden" wire:target="openTemplateUploadModal({{ $dataKapal->id }}, '{{ $tipe }}')" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                                    </svg>
                                                    <svg wire:loading wire:target="openTemplateUploadModal({{ $dataKapal->id }}, '{{ $tipe }}')" class="animate-spin w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                    </svg>
                                                </button>
                                            @endcan
                                            <span class="text-xs text-gray-400 dark:text-gray-500">-</span>
                                        @endif
                                    </div>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="space-y-1">
                                    {{-- Harian --}}
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs text-gray-500 dark:text-gray-400 w-16">Harian:</span>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-center text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                            {{ $dataKapal->getLaporanCount('harian') }} laporan
                                        </span>
                                    </div>
                                    {{-- Mingguan --}}
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs text-gray-500 dark:text-gray-400 w-16">Mingguan:</span>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-center text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                            {{ $dataKapal->getLaporanCount('mingguan') }} laporan
                                        </span>
                                    </div>
                                    {{-- Bulanan --}}
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs text-gray-500 dark:text-gray-400 w-16">Bulanan:</span>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-center text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                            {{ $dataKapal->getLaporanCount('bulanan') }} laporan
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($dataKapal->kurva_s_adendums_count > 0)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-center text-xs font-medium bg-amber-100 text-amber-800 dark:bg-amber-900/20 dark:text-amber-400"
                                        title="{{ $dataKapal->kurva_s_adendums_count }} adendum perpanjangan waktu">
                                        {{ $dataKapal->kurva_s_adendums_count }} adendum
                                    </span>
                                @else
                                    <span class="text-sm text-gray-400 dark:text-gray-500">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @can('data_kapal_update')
                                    <x-toggle-switch wire:click="toggleStatus({{ $dataKapal->id }})"
                                        :active="$dataKapal->status->value === 'active'"
                                        target="toggleStatus({{ $dataKapal->id }})"
                                        activeColor="blue"
                                        title="Aktifkan/Nonaktifkan" />
                                @else
                                    @php
                                        $statusColors = [
                                            'active' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                            'inactive' => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400',
                                        ];
                                    @endphp
                                    <span class="inline-block px-2 py-1 text-xs font-medium text-center rounded-full {{ $statusColors[$dataKapal->status->value] ?? $statusColors['inactive'] }}">
                                        {{ $dataKapal->status->label() }}
                                    </span>
                                @endcan
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                                <div>Dibuat: {{ $dataKapal->createdBy?->name ?? '—' }}</div>
                                <div class="text-gray-400 dark:text-gray-500">Diubah: {{ $dataKapal->updatedBy?->name ?? '—' }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <div class="flex items-center justify-end gap-2">
                                    @can('managekurvaSRencana', $dataKapal)
                                        {{-- Kurva S Button — dispatch langsung ke child; spinner aktif sampai modal benar-benar terbuka (kurvas-modal-opened), watchdog 12s sebagai fallback --}}
                                        <button type="button"
                                            x-data="{ ksLoading: false, ksT: null }"
                                            x-on:kurvas-modal-opened.window="ksLoading = false; clearTimeout(ksT)"
                                            x-on:click="ksLoading = true; clearTimeout(ksT); ksT = setTimeout(() => { ksLoading = false }, 12000); $dispatch('open-kurvas-modal', { dataKapalId: {{ $dataKapal->id }} })"
                                            x-bind:disabled="ksLoading"
                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300 disabled:opacity-50 transition-colors"
                                            title="Kelola Kurva S">
                                            <svg x-show="!ksLoading" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                            </svg>
                                            <svg x-show="ksLoading" x-cloak class="animate-spin w-5 h-5" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </button>
                                    @endcan
                                    @can('proyek_data_view')
                                        <button wire:click="proyek({{ $dataKapal->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="proyek({{ $dataKapal->id }})"
                                            class="text-teal-600 hover:text-teal-900 dark:text-teal-400 dark:hover:text-teal-300 disabled:opacity-50"
                                            title="Data Umum">
                                            <svg wire:loading.class="hidden" wire:target="proyek({{ $dataKapal->id }})" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                            </svg>
                                            <svg wire:loading wire:target="proyek({{ $dataKapal->id }})" class="animate-spin w-5 h-5" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                                            </svg>
                                        </button>
                                    @endcan
                                    @can('data_kapal_update')
                                        <button wire:click="openMoveModal({{ $dataKapal->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="openMoveModal({{ $dataKapal->id }})"
                                            class="text-amber-600 hover:text-amber-900 dark:text-amber-400 dark:hover:text-amber-300 disabled:opacity-50"
                                            title="Pindahkan ke folder">
                                            <svg wire:loading.class="hidden" wire:target="openMoveModal({{ $dataKapal->id }})" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 13.5l3 3m0 0l3-3m-3 3v-6m1.06-4.19l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z"/>
                                            </svg>
                                            <svg wire:loading wire:target="openMoveModal({{ $dataKapal->id }})" class="animate-spin w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </button>
                                        <button wire:click="edit({{ $dataKapal->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="edit({{ $dataKapal->id }})"
                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300 disabled:opacity-50"
                                            title="Edit">
                                            <svg wire:loading.class="hidden" wire:target="edit({{ $dataKapal->id }})" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                            <svg wire:loading wire:target="edit({{ $dataKapal->id }})" class="animate-spin w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </button>
                                    @endcan
                                    @can('data_kapal_create')
                                        <button wire:click="openCloneModal({{ $dataKapal->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="openCloneModal({{ $dataKapal->id }})"
                                            class="text-emerald-600 hover:text-emerald-900 dark:text-emerald-400 dark:hover:text-emerald-300 disabled:opacity-50"
                                            title="Duplikasi">
                                            <svg wire:loading.class="hidden" wire:target="openCloneModal({{ $dataKapal->id }})" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 01-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 011.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 00-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 01-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 00-3.375-3.375h-1.5a1.125 1.125 0 01-1.125-1.125v-1.5a3.375 3.375 0 00-3.375-3.375H9.75"/>
                                            </svg>
                                            <svg wire:loading wire:target="openCloneModal({{ $dataKapal->id }})" class="animate-spin w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </button>
                                    @endcan
                                    @can('data_kapal_delete')
                                        <button wire:click="confirmDelete({{ $dataKapal->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="confirmDelete({{ $dataKapal->id }})"
                                            class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300 disabled:opacity-50"
                                            title="Hapus">
                                            <svg wire:loading.class="hidden" wire:target="confirmDelete({{ $dataKapal->id }})" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                            </svg>
                                            <svg wire:loading wire:target="confirmDelete({{ $dataKapal->id }})" class="animate-spin w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center">
                                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                                </svg>
                                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Tidak ada proyek ditemukan</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700">
            {{ $dataKapalList->links() }}
        </div>
    </div>
    @endif

    <x-delete-modal
        :show="$showDeleteModal"
        wire:model="showDeleteModal"
        title="Hapus Kapal"
        message="Apakah Anda yakin ingin menghapus proyek"
        :itemName="$deletingDataKapalNama"
        confirmMethod="delete"
    />

    <x-delete-modal
        :show="$showDeleteFolderModal"
        wire:model="showDeleteFolderModal"
        title="Hapus Folder"
        message="Apakah Anda yakin ingin menghapus folder"
        :itemName="$deletingFolderName"
        confirmMethod="deleteFolder"
    />

    {{-- Modal tambah/ubah folder --}}
    @if($showFolderModal)
        <div class="fixed inset-0 z-50 overflow-y-auto custom-scrollbar" x-data="{ show: @entangle('showFolderModal') }">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75 dark:bg-gray-900 dark:bg-opacity-75" @click="$wire.closeFolderModal()"></div>

                <div class="inline-block align-bottom w-full bg-white dark:bg-gray-800 rounded-lg text-left shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full">
                    <form wire:submit="saveFolder">
                        <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-1">
                                {{ $editingFolderId ? 'Ubah Folder' : 'Tambah Folder' }}
                            </h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                                Folder dipakai untuk mengelompokkan proyek di halaman ini.
                            </p>

                            <div class="space-y-4">
                                <div>
                                    <x-input-label for="folderName" value="Nama Folder" :required="true" />
                                    <x-text-input id="folderName" wire:model="folderName" type="text" class="mt-1 block w-full"
                                        placeholder="Mis. Proyek 2026, Kontrak Batch 2" />
                                    <x-input-error :messages="$errors->get('folderName')" class="mt-1" />
                                </div>
                            </div>
                        </div>

                        <div class="bg-gray-50 dark:bg-gray-900 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
                            <x-loading-button type="submit" target="saveFolder" variant="primary" size="md" loadingText="Menyimpan...">
                                {{ $editingFolderId ? 'Simpan' : 'Buat Folder' }}
                            </x-loading-button>
                            <x-cancel-button wire:click="closeFolderModal" target="closeFolderModal" size="md" />
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal pindah proyek ke folder --}}
    @if($showMoveModal)
        <div class="fixed inset-0 z-50 overflow-y-auto custom-scrollbar" x-data="{ show: @entangle('showMoveModal') }">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75 dark:bg-gray-900 dark:bg-opacity-75" @click="$wire.closeMoveModal()"></div>

                <div class="inline-block align-bottom w-full bg-white dark:bg-gray-800 rounded-lg text-left shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full">
                    <form wire:submit="saveMove">
                        <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-1">Pindahkan Proyek</h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                                Pilih folder tujuan untuk proyek <span class="font-semibold text-gray-700 dark:text-gray-200">{{ $movingDataKapalNama }}</span>.
                            </p>

                            <div class="space-y-4">
                                <div>
                                    <x-input-label for="moveFolderId" value="Folder Tujuan" :required="true" />
                                    <x-searchable-select
                                        wire:model="moveFolderId"
                                        :options="$this->folderOptions"
                                        placeholder="Pilih Folder"
                                        searchPlaceholder="Cari folder..."
                                        emptyText="Belum ada folder — buat dulu di halaman utama"
                                        :clearable="false"
                                    />
                                    <x-input-error :messages="$errors->get('moveFolderId')" class="mt-1" />
                                </div>
                            </div>
                        </div>

                        <div class="bg-gray-50 dark:bg-gray-900 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
                            <x-loading-button type="submit" target="saveMove" variant="primary" size="md" loadingText="Memindahkan...">
                                Pindahkan
                            </x-loading-button>
                            <x-cancel-button wire:click="closeMoveModal" target="closeMoveModal" size="md" />
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal duplikat proyek --}}
    @if($showCloneModal)
        <div class="fixed inset-0 z-50 overflow-y-auto custom-scrollbar" x-data="{ show: @entangle('showCloneModal') }">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75 dark:bg-gray-900 dark:bg-opacity-75" @click="$wire.closeCloneModal()"></div>

                <div class="inline-block align-bottom w-full bg-white dark:bg-gray-800 rounded-lg text-left shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full">
                    <form wire:submit="saveClone">
                        <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-1">Duplikat Proyek</h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                                Membuat proyek baru berdasarkan <span class="font-semibold text-gray-700 dark:text-gray-200">{{ $cloningDataKapalNama }}</span>.
                                Data master, template laporan, dan tanggal pelaksanaan ikut tersalin — laporan & data register tidak ikut.
                            </p>

                            <div class="space-y-4">
                                <div>
                                    <x-input-label for="cloneNama" value="Nama Kapal Baru" :required="true" />
                                    <x-text-input id="cloneNama" wire:model="cloneNama" type="text" class="mt-1 block w-full"
                                        placeholder="Nama kapal untuk hasil duplikat" />
                                    <x-input-error :messages="$errors->get('cloneNama')" class="mt-1" />
                                </div>
                                <div>
                                    <x-input-label for="cloneFolderId" value="Folder Tujuan" :required="true" />
                                    <x-searchable-select
                                        wire:model="cloneFolderId"
                                        :options="$this->folderOptions"
                                        placeholder="Pilih Folder"
                                        searchPlaceholder="Cari folder..."
                                        emptyText="Belum ada folder — buat dulu di halaman utama"
                                        :clearable="false"
                                    />
                                    <x-input-error :messages="$errors->get('cloneFolderId')" class="mt-1" />
                                </div>
                                <label class="flex items-start gap-2 text-sm text-gray-600 dark:text-gray-300">
                                    <input wire:model="cloneKurvaS" type="checkbox" class="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500 dark:bg-gray-700 dark:border-gray-600">
                                    <span>
                                        Sertakan rencana Kurva-S
                                        <span class="block text-xs text-gray-400 dark:text-gray-500">
                                            {{ $cloningKurvaSCount }} work group beserta rencana bulanan & mingguan (tanpa progress aktual).
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="bg-gray-50 dark:bg-gray-900 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
                            <x-loading-button type="submit" target="saveClone" variant="primary" size="md" loadingText="Menduplikasi...">
                                Duplikat
                            </x-loading-button>
                            <x-cancel-button wire:click="closeCloneModal" target="closeCloneModal" size="md" />
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <x-download-template-modal 
        :show="$showDownloadTemplateModal"
        wire:model="showDownloadTemplateModal"
    />

    <x-upload-template-modal 
        :show="$showTemplateUploadModal"
        wire:model="showTemplateUploadModal"
        :tipe="$uploadingTemplateTipe"
    />

    <x-delete-modal 
        :show="$showDeleteTemplateModal"
        wire:model="showDeleteTemplateModal"
        title="Hapus Template"
        message="Apakah Anda yakin ingin menghapus template laporan {{ $deletingTemplateTipe }} untuk proyek ini?"
        confirmMethod="deleteTemplate"
    />

    <x-kurva-s-import-modal 
        :show="$showKurvaSImportModal"
    />

    @can('data_kapal_manage_kurva_s')
        <livewire:master-data.kurva-s-management />
    @endcan
</div>
