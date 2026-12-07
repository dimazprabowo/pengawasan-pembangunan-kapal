<div>
    @if($formData)
    <div class="border border-amber-200 dark:border-amber-800 rounded-lg" x-data="{ openAdendumArea: {{ count($formData['adendums']) > 0 ? 'true' : 'false' }} }">

        {{-- Section header — collapse area adendum --}}
        <button type="button" x-on:click="openAdendumArea = !openAdendumArea"
            class="w-full flex items-center gap-3 px-4 py-3 bg-amber-50 dark:bg-amber-900/20 rounded-lg hover:bg-amber-100/70 dark:hover:bg-amber-900/30 transition-colors">
            <svg class="w-4 h-4 flex-shrink-0 text-amber-600 dark:text-amber-400 transition-transform" :class="openAdendumArea ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
            <span class="flex-1 text-left text-sm font-semibold text-amber-800 dark:text-amber-300">Adendum — Perpanjangan Waktu Kontrak</span>
            <span class="flex-shrink-0 inline-flex items-center text-center px-2 py-0.5 text-xs font-medium rounded-full bg-amber-100 text-amber-700 dark:bg-amber-800/60 dark:text-amber-300">
                {{ count($formData['adendums']) }} adendum
            </span>
        </button>

        <div x-show="openAdendumArea" x-collapse>
            <div class="px-4 pb-4 pt-3 space-y-4">

                {{-- Info strip: progress utama & sisa --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div class="px-3 py-2 bg-white/80 dark:bg-amber-950/40 rounded-lg border border-amber-200/80 dark:border-amber-800/60">
                        <p class="text-[10px] font-medium uppercase tracking-wide text-amber-600/80 dark:text-amber-400/80">Progress Real Terkini</p>
                        <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">
                            {{ $formData['progress_terkini'] !== null ? format_number_id($formData['progress_terkini'], 2).'%' : '—' }}
                        </p>
                    </div>
                    <div class="px-3 py-2 bg-white/80 dark:bg-amber-950/40 rounded-lg border border-amber-200/80 dark:border-amber-800/60">
                        <p class="text-[10px] font-medium uppercase tracking-wide text-amber-600/80 dark:text-amber-400/80">Total Bobot Kurva-S Utama</p>
                        <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">{{ format_number_id($formData['total_bobot'], 2) }}%</p>
                    </div>
                    <div class="px-3 py-2 bg-white/80 dark:bg-amber-950/40 rounded-lg border border-amber-200/80 dark:border-amber-800/60">
                        <p class="text-[10px] font-medium uppercase tracking-wide text-amber-600/80 dark:text-amber-400/80">Sisa Progress (untuk Adendum)</p>
                        <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">{{ format_number_id(max(0, $formData['sisa']), 2) }}%</p>
                    </div>
                </div>
                <p class="text-xs text-amber-600/80 dark:text-amber-400/80">
                    Rencana adendum membagi sisa progress di atas ke minggu-minggu lanjutan (melanjutkan nomor minggu kontrak).
                    Setiap adendum wajib melampirkan minimal 1 file dokumen.
                </p>

                {{-- Daftar adendum — tiap baris = collapse sendiri yang langsung
                     berisi form editable plek form utama (tanpa tombol Edit) --}}
                @foreach($formData['adendums'] as $ad)
                @php $adOpen = $expandedAdendumId === $ad['id']; @endphp
                <div wire:key="adendum-{{ $ad['id'] }}" class="border border-amber-200/80 dark:border-amber-800/60 rounded-lg">
                    <div wire:click="toggleAdendum({{ $ad['id'] }})"
                        wire:loading.attr="disabled" wire:target="toggleAdendum({{ $ad['id'] }})"
                        class="flex items-center gap-3 px-4 py-3 bg-amber-50/60 dark:bg-amber-900/10 {{ $adOpen ? 'rounded-t-lg' : 'rounded-lg' }} cursor-pointer hover:bg-amber-100/60 dark:hover:bg-amber-900/25 transition-colors"
                        role="button" tabindex="0" title="{{ $adOpen ? 'Tutup adendum' : 'Buka & edit adendum' }}">
                        <span class="flex-shrink-0 p-0.5 text-amber-600 dark:text-amber-400">
                            <svg wire:loading.class="hidden" wire:target="toggleAdendum({{ $ad['id'] }})" class="w-4 h-4 transition-transform {{ $adOpen ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <svg wire:loading wire:target="toggleAdendum({{ $ad['id'] }})" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                            </svg>
                        </span>
                        <span class="flex-shrink-0 w-7 h-7 rounded-full bg-amber-100 dark:bg-amber-800/50 text-amber-700 dark:text-amber-300 text-xs font-bold flex items-center justify-center">
                            A{{ $ad['nomor'] }}
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate">{{ $ad['nama'] }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ $ad['durasi_hari'] }} hari · {{ $ad['jumlah_minggu'] }} minggu
                                @if($ad['minggu_dari'])
                                    · M{{ $ad['minggu_dari'] }}–M{{ $ad['minggu_sampai'] }} ({{ $ad['mulai'] }} – {{ $ad['selesai'] }})
                                @endif
                            </p>
                        </div>
                        <span class="flex-shrink-0 inline-flex items-center text-center px-2 py-0.5 text-xs font-medium rounded-full {{ $ad['files']->count() > 0 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-800/50 dark:text-emerald-300' : 'bg-red-100 text-red-600 dark:bg-red-900/40 dark:text-red-300' }}">
                            {{ $ad['files']->count() }} file
                        </span>
                        @if($ad['is_last'])
                        <button type="button" wire:click.stop="requestDeleteAdendum({{ $ad['id'] }})"
                            wire:loading.attr="disabled" wire:target="requestDeleteAdendum({{ $ad['id'] }})"
                            class="flex-shrink-0 p-1 text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 disabled:opacity-50"
                            title="Hapus adendum">
                            <svg wire:loading.class="hidden" wire:target="requestDeleteAdendum({{ $ad['id'] }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                            <svg wire:loading wire:target="requestDeleteAdendum({{ $ad['id'] }})" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                            </svg>
                        </button>
                        @endif
                    </div>

                    @if($adOpen)
                        @include('livewire.master-data.partials.kurva-s-adendum-form', ['ad' => $ad, 'ctx' => 'adendum-'.$ad['id']])
                    @endif
                </div>
                @endforeach

                {{-- Collapse "Tambah Adendum" — di bawah adendum terakhir --}}
                <div class="border {{ $creating ? 'border-amber-300 dark:border-amber-700' : 'border-dashed border-amber-300 dark:border-amber-700' }} rounded-lg">
                    <button type="button" wire:click="toggleCreate"
                        wire:loading.attr="disabled" wire:target="toggleCreate"
                        class="w-full flex items-center gap-3 px-4 py-3 {{ $creating ? 'bg-amber-50/60 dark:bg-amber-900/10 rounded-t-lg' : 'rounded-lg' }} hover:bg-amber-50/70 dark:hover:bg-amber-900/20 transition-colors disabled:opacity-60">
                        <svg wire:loading.class="hidden" wire:target="toggleCreate" class="w-4 h-4 flex-shrink-0 text-amber-600 dark:text-amber-400 transition-transform {{ $creating ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                        <svg wire:loading wire:target="toggleCreate" class="animate-spin w-4 h-4 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                        <span class="flex-shrink-0 w-7 h-7 rounded-full bg-amber-100 dark:bg-amber-800/50 text-amber-700 dark:text-amber-300 text-xs font-bold flex items-center justify-center">+</span>
                        <span class="flex-1 text-left text-sm font-semibold text-amber-800 dark:text-amber-300">Tambah Adendum {{ $formData['next_nomor'] }}</span>
                    </button>

                    @if($creating)
                        @include('livewire.master-data.partials.kurva-s-adendum-form', ['ad' => null, 'ctx' => 'adendum-new'])
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Modal konfirmasi hapus adendum — pola x-delete-modal aplikasi --}}
    <x-delete-modal
        :show="$showDeleteAdendum"
        wire:model="showDeleteAdendum"
        title="Hapus Adendum"
        message="Adendum ini beserta seluruh rencana minggu dan file lampirannya akan dihapus. Tindakan ini tidak dapat dibatalkan."
        confirmMethod="deleteAdendum"
    />

    {{-- Modal konfirmasi hapus baris dokumen — pola x-delete-modal aplikasi --}}
    <x-delete-modal
        :show="$showDeleteDocRow"
        wire:model="showDeleteDocRow"
        title="Hapus Baris Dokumen"
        message="Apakah Anda yakin ingin menghapus baris dokumen"
        :itemName="$deletingDocIndex !== null ? '#' . ($deletingDocIndex + 1) : ''"
        confirmMethod="removeDocRowConfirmed"
    />

    {{-- Modal konfirmasi hapus file lampiran tersimpan --}}
    <x-delete-modal
        :show="$showDeleteFile"
        wire:model="showDeleteFile"
        title="Hapus File Adendum"
        message="File yang tersimpan akan dihapus permanen. Lanjutkan menghapus?"
        confirmMethod="deleteFileConfirmed"
    />

    {{-- ── Confirm: Hapus Pembagian Mingguan (pola form Kurva-S utama) ── --}}
    @if($confirmClearWeeksKey !== null)
    @php [$cwWg, $cwBulan] = array_map('intval', explode('-', $confirmClearWeeksKey)); @endphp
    <div class="fixed inset-0 z-[80] flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/60" wire:click="cancelClearFormWeeks"></div>
        <div class="relative z-10 w-full max-w-md bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0 flex items-center justify-center w-10 h-10 rounded-full bg-red-100 dark:bg-red-900/30">
                    <svg class="w-5 h-5 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </div>
                <div class="flex-1">
                    <h4 class="text-base font-semibold text-gray-900 dark:text-white">Hapus Pembagian Mingguan?</h4>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Pembagian mingguan bulan ke-{{ $cwBulan }} pada work group <strong>{{ collect($formData['work_groups'] ?? [])->firstWhere('id', $cwWg)['nama'] ?? '(tanpa nama)' }}</strong> akan dihapus. Bulan ini kembali memakai bagi rata otomatis dari nilai rencana bulanan.
                    </p>
                </div>
            </div>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" wire:click="cancelClearFormWeeks"
                    wire:loading.attr="disabled" wire:target="cancelClearFormWeeks"
                    class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors disabled:opacity-50 flex items-center gap-1.5">
                    <svg wire:loading wire:target="cancelClearFormWeeks" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                    </svg>
                    <span wire:loading.remove wire:target="cancelClearFormWeeks">Batal</span>
                    <span wire:loading wire:target="cancelClearFormWeeks">Menutup...</span>
                </button>
                <button type="button" wire:click="confirmClearFormWeeks"
                    wire:loading.attr="disabled" wire:target="confirmClearFormWeeks"
                    class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 rounded-lg transition-colors disabled:opacity-75 flex items-center gap-1.5">
                    <svg wire:loading wire:target="confirmClearFormWeeks" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                    </svg>
                    Ya, Hapus
                </button>
            </div>
        </div>
    </div>
    @endif

    {{-- ── Confirm: Bagi Rata ke Mingguan (pola form Kurva-S utama) ── --}}
    @if($confirmBagiRataKey !== null)
    @php [$brWg, $brBulan] = array_map('intval', explode('-', $confirmBagiRataKey)); @endphp
    <div class="fixed inset-0 z-[80] flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/60" wire:click="cancelBagiRataForm"></div>
        <div class="relative z-10 w-full max-w-md bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0 flex items-center justify-center w-10 h-10 rounded-full bg-amber-100 dark:bg-amber-900/30">
                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126z"/>
                    </svg>
                </div>
                <div class="flex-1">
                    <h4 class="text-base font-semibold text-gray-900 dark:text-white">Bagi Rata ke Mingguan?</h4>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Rencana bulan ke-{{ $brBulan }} pada work group <strong>{{ collect($formData['work_groups'] ?? [])->firstWhere('id', $brWg)['nama'] ?? '(tanpa nama)' }}</strong> akan dibagi rata ke seluruh minggunya (3 desimal, sisa ke minggu terakhir).
                        <span class="block mt-1 text-amber-600 dark:text-amber-400">Nilai mingguan yang sudah diisi manual akan ditimpa.</span>
                    </p>
                </div>
            </div>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" wire:click="cancelBagiRataForm"
                    wire:loading.attr="disabled" wire:target="cancelBagiRataForm"
                    class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors disabled:opacity-50 flex items-center gap-1.5">
                    <svg wire:loading wire:target="cancelBagiRataForm" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                    </svg>
                    <span wire:loading.remove wire:target="cancelBagiRataForm">Batal</span>
                    <span wire:loading wire:target="cancelBagiRataForm">Menutup...</span>
                </button>
                <button type="button" wire:click="confirmBagiRataForm"
                    wire:loading.attr="disabled" wire:target="confirmBagiRataForm"
                    class="px-4 py-2 text-sm font-medium text-white bg-amber-600 hover:bg-amber-700 rounded-lg transition-colors disabled:opacity-75 flex items-center gap-1.5">
                    <svg wire:loading wire:target="confirmBagiRataForm" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                    </svg>
                    Ya, Bagi Rata
                </button>
            </div>
        </div>
    </div>
    @endif
</div>
