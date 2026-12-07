@props(['laporanExternal', 'deletingExternalId', 'rowsModel' => 'laporanExternal', 'day' => null])

@php
    use App\Enums\LaporanExternalKategori;

    $actionArgs = $day === null ? '' : $day . ', ';
    $addAction = $day === null ? 'addExternalReport' : 'addExternalReport(' . $day . ')';
    $keyPrefix = $day === null ? 'external' : 'external-day-' . $day;
    $kategoriOptions = LaporanExternalKategori::options();
@endphp

<div class="mt-6">
    <div @class([
        'flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-3' => $day === null,
        'flex items-center justify-between gap-2 mb-3' => $day !== null,
    ])>
        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
            Dokumen Pendukung
            <span class="inline-block ml-2 px-2 py-0.5 text-xs font-semibold text-center rounded-full @if(count($laporanExternal) > 0) bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200 @else bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300 @endif">
                {{ count($laporanExternal) }} dokumen
            </span>
        </label>
        <x-loading-button type="button" wire:click="{{ $addAction }}" wire:key="add-{{ $keyPrefix }}-btn"
            target="{{ $addAction }}" :variant="$day === null ? 'primary' : 'soft-primary'" :size="$day === null ? 'sm' : 'compact'"
            :loading-text="$day === null ? 'Menambahkan...' : null"
            :class="$day === null ? 'w-full sm:w-auto shrink-0' : 'shrink-0'" title="Tambah Dokumen Pendukung">
            <x-slot:icon>
                <svg @class(['w-4 h-4' => $day === null, 'w-3.5 h-3.5' => $day !== null]) fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
            </x-slot:icon>
            Tambah Dokumen
        </x-loading-button>
    </div>

    @if(count($laporanExternal) > 0)
        <div class="space-y-3">
            @foreach($laporanExternal as $index => $external)
                @php
                    $isExisting = isset($external['id']) && is_numeric($external['id']);
                    $isProcessing = isset($external['file_status']) && in_array($external['file_status'], ['pending', 'processing']);
                    $isFailed = isset($external['file_status']) && $external['file_status'] === 'failed';
                    $isCompleted = isset($external['file_status']) && $external['file_status'] === 'completed';
                    $rowKategori = LaporanExternalKategori::tryFrom($external['kategori'] ?? '') ?? ($isExisting ? LaporanExternalKategori::Lainnya : null);
                @endphp
                <div wire:key="{{ $keyPrefix }}-{{ $external['id'] }}-{{ $index }}" class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
                    <div class="flex items-center justify-between gap-2 px-4 py-2.5 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700/50">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="text-xs font-semibold text-gray-600 dark:text-gray-400">Dokumen #{{ $index + 1 }}</span>
                            @if($rowKategori)
                                <span class="inline-block px-1.5 py-0.5 text-[10px] font-semibold text-center rounded-full {{ $rowKategori->badgeClass() }}">{{ $rowKategori->label() }}</span>
                            @endif
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            @if($isExisting && isset($external['existing_file_name']) && $external['existing_file_name'] && $isCompleted)
                                <button type="button" wire:click="downloadExternalFile({{ $actionArgs }}{{ $index }})"
                                    wire:loading.attr="disabled" wire:target="downloadExternalFile({{ $actionArgs }}{{ $index }})"
                                    class="text-blue-500 hover:text-blue-700 p-1 transition-colors disabled:opacity-50"
                                    title="Download">
                                    <svg wire:loading.remove wire:target="downloadExternalFile({{ $actionArgs }}{{ $index }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                    </svg>
                                    <svg wire:loading wire:target="downloadExternalFile({{ $actionArgs }}{{ $index }})" wire:key="{{ $keyPrefix }}-download-loading-{{ $external['id'] }}-{{ $index }}" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                </button>
                            @endif
                            <button type="button"
                                wire:click="confirmDeleteExternal({{ $actionArgs }}'{{ $external['id'] }}')"
                                wire:loading.attr="disabled"
                                wire:target="confirmDeleteExternal({{ $actionArgs }}'{{ $external['id'] }}')"
                                class="text-red-500 hover:text-red-700 p-1 disabled:opacity-50" title="Hapus dokumen">
                                <svg wire:loading.class="hidden" wire:target="confirmDeleteExternal({{ $actionArgs }}'{{ $external['id'] }}')" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                                <svg wire:loading wire:target="confirmDeleteExternal({{ $actionArgs }}'{{ $external['id'] }}')" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            </button>
                        </div>
                    </div>
                    @if($isExisting)
                        {{-- Existing Data - Read Only Display (Like Show Page) --}}
                        <div class="px-4 py-3">
                        <div class="grid grid-cols-[1.25rem_minmax(0,1fr)] items-start gap-3 p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            @if($isProcessing)
                                <svg class="animate-spin w-5 h-5 text-blue-500 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            @elseif($isFailed)
                                <svg class="w-5 h-5 text-red-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            @else
                                <svg class="w-5 h-5 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            @endif
                            <div class="min-w-0 space-y-1 [overflow-wrap:anywhere]">
                                <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $external['judul'] }}</p>
                                @if($rowKategori === LaporanExternalKategori::Sertifikat)
                                    <div class="text-xs text-gray-500 dark:text-gray-400 space-y-0.5">
                                        @if(!empty($external['nomor_dokumen']))
                                            <p>No. Dokumen: {{ $external['nomor_dokumen'] }}</p>
                                        @endif
                                        @if(!empty($external['tempat']))
                                            <p>Tempat: {{ $external['tempat'] }}</p>
                                        @endif
                                        <p>Terbit: {{ !empty($external['tanggal_terbit']) ? \Illuminate\Support\Carbon::parse($external['tanggal_terbit'])->translatedFormat('d F Y') : '-' }}
                                            · Berlaku s.d.: {{ !empty($external['tanggal_kadaluarsa']) ? \Illuminate\Support\Carbon::parse($external['tanggal_kadaluarsa'])->translatedFormat('d F Y') : 'Seumur hidup' }}</p>
                                    </div>
                                @endif
                                @if($external['deskripsi'])
                                    <p class="text-xs text-gray-500 dark:text-gray-400 whitespace-pre-line">{{ $external['deskripsi'] }}</p>
                                @endif
                                @if($isProcessing)
                                    <p class="text-xs text-blue-600 dark:text-blue-400">Sedang diproses...</p>
                                @elseif($isFailed && isset($external['file_error']))
                                    <p class="text-xs text-red-600 dark:text-red-400">{{ $external['file_error'] }}</p>
                                @endif
                                @if(isset($external['existing_file_name']) && $external['existing_file_name'])
                                    @php
                                        $extension = strtoupper(pathinfo($external['existing_file_name'], PATHINFO_EXTENSION));
                                    @endphp
                                    <div class="pt-1 text-xs text-gray-500 dark:text-gray-400">
                                        <p>{{ $external['existing_file_name'] }}</p>
                                        <p class="mt-1">{{ $extension }}
                                            @if(isset($external['existing_file_size']))
                                                • {{ format_number_id($external['existing_file_size'] / 1024, 1) }} KB
                                            @endif
                                        </p>
                                    </div>
                                @endif
                            </div>
                        </div>
                        </div>
                    @else
                        {{-- New Data - Input Fields --}}
                        <div class="px-4 py-3">
                        <div class="mb-3">
                            <x-input-label for="{{ $keyPrefix }}-kategori-{{ $external['id'] }}" value="Kategori" :required="true" />
                            <x-searchable-select id="{{ $keyPrefix }}-kategori-{{ $external['id'] }}" wire:model.live="{{ $rowsModel }}.{{ $index }}.kategori"
                                :options="$kategoriOptions" placeholder="Pilih kategori dokumen" searchPlaceholder="Cari kategori..."
                                :clearable="false" class="mt-1" />
                            <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                {{ LaporanExternalKategori::tryFrom($external['kategori'] ?? '')?->hint() }}
                            </p>
                            @error($rowsModel.'.'.$index.'.kategori')
                                <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <x-input-label for="{{ $keyPrefix }}-judul-{{ $external['id'] }}" value="Judul Dokumen" :required="true" />
                            <x-text-input id="{{ $keyPrefix }}-judul-{{ $external['id'] }}" wire:model.blur="{{ $rowsModel }}.{{ $index }}.judul"
                                placeholder="Masukkan judul dokumen pendukung" class="mt-1 block w-full" />
                            @error($rowsModel.'.'.$index.'.judul')
                                <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>

                        @if(($external['kategori'] ?? null) === LaporanExternalKategori::Sertifikat->value)
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                                <div>
                                    <x-input-label for="{{ $keyPrefix }}-nomor-{{ $external['id'] }}" value="No. Sertifikat / Dokumen" :required="true" />
                                    <x-text-input id="{{ $keyPrefix }}-nomor-{{ $external['id'] }}" wire:model.blur="{{ $rowsModel }}.{{ $index }}.nomor_dokumen"
                                        placeholder="Nomor sertifikat atau dokumen" class="mt-1 block w-full" />
                                    @error($rowsModel.'.'.$index.'.nomor_dokumen')
                                        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <x-input-label for="{{ $keyPrefix }}-tempat-{{ $external['id'] }}" value="Tempat / Kota" :required="true" />
                                    <x-text-input id="{{ $keyPrefix }}-tempat-{{ $external['id'] }}" wire:model.blur="{{ $rowsModel }}.{{ $index }}.tempat"
                                        placeholder="Kota penerbitan" class="mt-1 block w-full" />
                                    @error($rowsModel.'.'.$index.'.tempat')
                                        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <x-input-label for="{{ $keyPrefix }}-terbit-{{ $external['id'] }}" value="Tanggal Terbit" :required="true" />
                                    <x-tanggal-picker wire:model="{{ $rowsModel }}.{{ $index }}.tanggal_terbit"
                                        id="{{ $keyPrefix }}-terbit-{{ $external['id'] }}" display-format="j M Y" class="mt-1" />
                                    @error($rowsModel.'.'.$index.'.tanggal_terbit')
                                        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <x-input-label for="{{ $keyPrefix }}-kadaluarsa-{{ $external['id'] }}" value="Tanggal Kadaluarsa" />
                                    <x-tanggal-picker wire:model="{{ $rowsModel }}.{{ $index }}.tanggal_kadaluarsa"
                                        id="{{ $keyPrefix }}-kadaluarsa-{{ $external['id'] }}" display-format="j M Y" class="mt-1" />
                                    <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">Kosongkan jika berlaku seumur hidup.</p>
                                    @error($rowsModel.'.'.$index.'.tanggal_kadaluarsa')
                                        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        @endif

                        <div class="mb-3">
                            <x-input-label for="{{ $keyPrefix }}-deskripsi-{{ $external['id'] }}" value="Deskripsi" />
                            <textarea id="{{ $keyPrefix }}-deskripsi-{{ $external['id'] }}" wire:model="{{ $rowsModel }}.{{ $index }}.deskripsi"
                                placeholder="Deskripsi (opsional)"
                                rows="2"
                                class="w-full px-3 py-2 text-sm text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:focus:ring-blue-600 resize-none transition-colors"></textarea>
                            @error($rowsModel.'.'.$index.'.deskripsi')
                                <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- File Upload --}}
                        <div>
                            @if(isset($external['file']) && $external['file'] && is_object($external['file']))
                            {{-- File Selected (New Upload) --}}
                            <div class="grid grid-cols-[1rem_minmax(0,1fr)_auto] items-start gap-2 px-3 py-2 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg">
                                <svg class="w-4 h-4 text-blue-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <div class="min-w-0 space-y-1 [overflow-wrap:anywhere]">
                                    <p class="text-xs text-blue-700 dark:text-blue-300">{{ $external['file']->getClientOriginalName() }}</p>
                                    <p class="text-xs text-blue-500 dark:text-blue-400">{{ format_number_id($external['file']->getSize() / 1024, 0) }} KB</p>
                                </div>
                                <button type="button" wire:click="removeExternalFile({{ $actionArgs }}{{ $index }})"
                                    wire:loading.attr="disabled"
                                    wire:target="removeExternalFile({{ $actionArgs }}{{ $index }})"
                                    class="text-red-500 hover:text-red-700 p-0.5 disabled:opacity-50" title="Hapus file">
                                    <svg wire:loading.class="hidden" wire:target="removeExternalFile({{ $actionArgs }}{{ $index }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                    </svg>
                                    <svg wire:loading wire:target="removeExternalFile({{ $actionArgs }}{{ $index }})" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                </button>
                            </div>
                        @else
                            {{-- Upload Area with Loading Progress --}}
                            <div x-data="{ uploading: false, progress: 0 }"
                                 x-on:livewire-upload-start="uploading = true"
                                 x-on:livewire-upload-finish="uploading = false; progress = 0"
                                 x-on:livewire-upload-cancel="uploading = false"
                                 x-on:livewire-upload-error="uploading = false"
                                 x-on:livewire-upload-progress="progress = $event.detail.progress">
                                <label class="flex flex-col items-center justify-center w-full px-3 py-3 border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg cursor-pointer hover:border-blue-400 dark:hover:border-blue-500 transition-colors bg-white dark:bg-gray-800">
                                    <div x-show="!uploading" class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                                        </svg>
                                        <span>Klik untuk upload file</span>
                                    </div>
                                    <div x-show="uploading" x-cloak class="flex items-center justify-center gap-2">
                                        <svg class="animate-spin w-3 h-3 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <span class="text-xs text-blue-600" x-text="progress + '%'"></span>
                                    </div>
                                    <input type="file" wire:model="{{ $rowsModel }}.{{ $index }}.file" class="hidden"
                                        accept=".{{ implode(',.', get_allowed_mimes_array('laporan_external')) }}">
                                </label>
                            </div>
                        @endif
                        @error($rowsModel.'.'.$index.'.file')
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ get_upload_config_display('laporan_external') }}
                        </p>
                        @error($rowsModel.'.'.$index)
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="py-12 text-center bg-gray-50 dark:bg-gray-700/30 border border-dashed border-gray-300 dark:border-gray-600 rounded-lg">
            <svg class="h-12 w-12 mx-auto text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Belum ada dokumen pendukung</p>
        </div>
    @endif
</div>
