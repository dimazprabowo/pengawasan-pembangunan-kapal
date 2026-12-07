{{--
    Body form adendum — dipakai di dalam collapse tiap adendum (edit inline)
    dan di collapse "Tambah Adendum". Struktur plek form Kurva-S utama:
    dokumen dulu → periode pelaksanaan (+ detail minggu/bulan editable) →
    kartu per work group → tombol simpan/batal.
    Vars: $formData, $ad (array adendum|null untuk create), $ctx (prefix wire:key).
--}}
@php
    $editable = $formIsLast;
    $existingFiles = $ad ? ($ad['files'] ?? collect()) : collect();
    $draftBulan = $this->formBulanDraft['bulan'];
    $draftWeeksList = $this->formBulanDraft['weeks'];
    $draftWeeks = collect($draftWeeksList)->keyBy('minggu_lokal');
    $firstWeek = $draftWeeksList[0] ?? null;
    $lastWeek = empty($draftWeeksList) ? null : $draftWeeksList[count($draftWeeksList) - 1];
    $weekBulan = [];
    foreach ($draftBulan as $b) {
        for ($w = $b['minggu_dari']; $w <= $b['minggu_sampai']; $w++) {
            $weekBulan[$w] = $b['bulan_ke'];
        }
    }
@endphp

<div class="px-4 py-4 space-y-4 border-t border-amber-200/80 dark:border-amber-800/60"
    x-data="{
        sisa: @js($formData['sisa_per_group']),
        vals: @js((object) $formPlan),
        wvals: @js((object) $formPlanMingguan),
        weekBulan: @js((object) $weekBulan),
        bulans: @js(collect($draftBulan)->pluck('bulan_ke')->values()),
        num(v) {
            return parseFloat(String(v ?? '').replace(',', '.')) || 0;
        },
        fmt(v, d = 2) {
            return v.toFixed(d).replace('.', ',');
        },
        weekCount(gid, bulanKe) {
            return Object.keys(this.wvals[gid] || {}).filter(m => this.weekBulan[m] === bulanKe).length;
        },
        weekSum(gid, bulanKe) {
            return Object.entries(this.wvals[gid] || {})
                .filter(([m]) => this.weekBulan[m] === bulanKe)
                .reduce((a, [, v]) => a + this.num(v), 0);
        },
        sum(gid) {
            return this.bulans.reduce((s, b) =>
                s + (this.weekCount(gid, b) > 0 ? this.weekSum(gid, b) : this.num((this.vals[gid] || {})[b])), 0);
        },
        cum(gid, upto) {
            return this.bulans.filter(b => b <= upto).reduce((s, b) =>
                s + (this.weekCount(gid, b) > 0 ? this.weekSum(gid, b) : this.num((this.vals[gid] || {})[b])), 0);
        },
        onInput(e) {
            const t = e.target;
            const g = t.dataset.wg;
            if (! g) return;
            if (t.dataset.bulan !== undefined) {
                (this.vals[g] ??= {})[t.dataset.bulan] = t.value;
            } else if (t.dataset.minggu !== undefined) {
                (this.wvals[g] ??= {})[t.dataset.minggu] = t.value;
            }
        },
        init() {
            this.$wire.$watch('formPlan', (v) => { this.vals = v || {}; });
            this.$wire.$watch('formPlanMingguan', (v) => { this.wvals = v || {}; });
        }
    }"
    @input="onInput($event)">

    @if(!$editable)
    <p class="text-xs text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800/60 rounded-lg px-3 py-2">
        Periode, pemetaan minggu, dan rencana hanya dapat diubah pada adendum terakhir — di sini ditampilkan read-only. Dokumen tetap dapat ditambah.
    </p>
    @endif

    {{-- Dokumen adendum — diisi dulu; tiap baris = 1 judul dokumen + 1 file --}}
    <div class="p-4 bg-white dark:bg-gray-800/60 border border-amber-200 dark:border-amber-800/60 rounded-lg">
        <div class="flex items-center justify-between mb-2">
            <p class="text-xs font-semibold text-gray-700 dark:text-gray-300">
                Dokumen Adendum @if(!$ad) <span class="text-red-500">*</span> @endif
                <span class="font-normal text-gray-400 dark:text-gray-500">— resmi (PDF/JPG/PNG/WebP), judul per dokumen</span>
            </p>
            <x-loading-button type="button" wire:click="addDocRow" target="addDocRow" variant="soft-primary" size="compact" class="shrink-0" title="Tambah Dokumen">
                <x-slot:icon>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                </x-slot:icon>
                Tambah Dokumen
            </x-loading-button>
        </div>

        @if($existingFiles->isNotEmpty())
        <ul class="space-y-1.5 mb-3">
            @foreach($existingFiles as $file)
            <li wire:key="adendum-file-{{ $file->id }}" class="flex items-center gap-2.5 px-3 py-1.5 bg-gray-50 dark:bg-gray-700/40 border border-gray-200 dark:border-gray-600 rounded-lg">
                @if($file->isFileProcessing())
                    <svg class="animate-spin w-4 h-4 flex-shrink-0 text-blue-500" fill="none" viewBox="0 0 24 24" title="Sedang diproses">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                @elseif($file->isFileFailed())
                    <svg class="w-4 h-4 flex-shrink-0 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" title="{{ $file->file_error ?? 'Gagal diproses' }}">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                @else
                    <svg class="w-4 h-4 flex-shrink-0 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                @endif
                <span class="flex-1 min-w-0 text-xs text-gray-700 dark:text-gray-300 truncate" title="{{ $file->file_name }}">{{ $file->judul }}</span>
                @if($file->isFileCompleted())
                <a href="{{ route('kurva-s-adendum-file.file', $file) }}" target="_blank"
                    class="flex-shrink-0 p-1 text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300" title="Lihat file">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                    </svg>
                </a>
                @endif
                <button type="button" wire:click="requestDeleteFile({{ $file->id }})"
                    wire:loading.attr="disabled" wire:target="requestDeleteFile({{ $file->id }})"
                    class="flex-shrink-0 p-1 text-gray-400 hover:text-red-500 dark:hover:text-red-400 disabled:opacity-50" title="Hapus file">
                    <svg wire:loading.class="hidden" wire:target="requestDeleteFile({{ $file->id }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                    <svg wire:loading wire:target="requestDeleteFile({{ $file->id }})" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                </button>
            </li>
            @endforeach
        </ul>
        @endif

        <div class="space-y-2 max-h-56 overflow-y-auto custom-scrollbar">
            @forelse($formDocs as $di => $doc)
            <div wire:key="{{ $ctx }}-doc-{{ $di }}" class="flex items-start gap-2">
                <span class="flex-shrink-0 mt-1.5 w-6 h-6 rounded-full bg-amber-100 dark:bg-amber-800/50 text-amber-700 dark:text-amber-300 text-[10px] font-bold flex items-center justify-center">{{ $di + 1 }}</span>
                <div class="flex-1 min-w-0 space-y-2">
                    <div>
                        <input type="text" wire:model="formDocs.{{ $di }}.judul"
                            placeholder="Judul dokumen (contoh: Adendum 1 — Perpanjangan 45 hari)"
                            class="w-full px-3 py-2 text-sm border rounded-lg focus:ring-1 focus:ring-amber-500 dark:bg-gray-700 dark:text-white @error('formDocs.'.$di.'.judul') border-red-500 @else border-gray-300 dark:border-gray-600 @enderror">
                        @error('formDocs.'.$di.'.judul') <p class="text-[11px] text-red-600 dark:text-red-400 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div x-data="{ uploading: false, progress: 0 }"
                         x-on:livewire-upload-start="uploading = true"
                         x-on:livewire-upload-finish="uploading = false; progress = 0"
                         x-on:livewire-upload-cancel="uploading = false"
                         x-on:livewire-upload-error="uploading = false"
                         x-on:livewire-upload-progress="progress = $event.detail.progress">
                        <label class="flex flex-col items-center justify-center w-full px-3 py-3 border-2 border-dashed rounded-lg cursor-pointer transition-colors
                            {{ ($doc['file'] ?? null) ? 'border-emerald-300 dark:border-emerald-700 bg-emerald-50/50 dark:bg-emerald-900/10' : 'border-gray-300 dark:border-gray-600 hover:border-blue-400 dark:hover:border-blue-500 bg-white dark:bg-gray-800' }}">
                            <div x-show="!uploading" class="flex items-center gap-2 text-xs {{ ($doc['file'] ?? null) ? 'text-emerald-700 dark:text-emerald-300' : 'text-gray-500 dark:text-gray-400' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                                </svg>
                                <span class="truncate">{{ ($doc['file'] ?? null) ? $doc['file']->getClientOriginalName() : 'Klik untuk upload file' }}</span>
                            </div>
                            <div x-show="uploading" x-cloak class="flex items-center justify-center gap-2">
                                <svg class="animate-spin w-3 h-3 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                                </svg>
                                <span class="text-xs text-blue-600" x-text="progress + '%'"></span>
                            </div>
                            <input type="file" wire:model="formDocs.{{ $di }}.file" class="hidden"
                                accept=".{{ implode(',.', get_allowed_mimes_array('kurva_s_adendum_file')) }}">
                        </label>
                        @error('formDocs.'.$di.'.file') <p class="mt-1 text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                        <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ get_upload_config_display('kurva_s_adendum_file') }}</p>
                    </div>
                </div>
                <button type="button" wire:click="requestRemoveDocRow({{ $di }})"
                    wire:loading.attr="disabled" wire:target="requestRemoveDocRow({{ $di }})"
                    class="flex-shrink-0 mt-1 p-1 text-gray-300 hover:text-red-500 dark:text-gray-600 dark:hover:text-red-400 transition-colors disabled:opacity-50"
                    title="Hapus baris dokumen">
                    <svg wire:loading.class="hidden" wire:target="requestRemoveDocRow({{ $di }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    <svg wire:loading wire:target="requestRemoveDocRow({{ $di }})" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                </button>
            </div>
            @empty
            <p class="text-xs text-gray-400 dark:text-gray-500 italic">Belum ada baris dokumen — klik "Tambah Dokumen".</p>
            @endforelse
        </div>
        @error('formDocs') <p class="text-xs text-red-600 dark:text-red-400 mt-1.5">{{ $message }}</p> @enderror
    </div>

    {{-- Periode pelaksanaan adendum — plek kartu "Periode Pelaksanaan" form utama --}}
    <div class="p-4 bg-white dark:bg-gray-800/60 border border-amber-200 dark:border-amber-800/60 rounded-lg"
        x-data="{ showDetail: false, detailTab: 'minggu' }">
        <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">Periode Pelaksanaan Adendum (Hari Kalender)</p>
        <p class="text-xs text-amber-600/80 dark:text-amber-400/80 mt-0.5">Minggu &amp; bulan lanjutan digenerate otomatis mengikuti periode ini — melanjutkan nomor minggu kontrak.</p>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
            <div>
                <label for="{{ $ctx }}-mulai" class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Tanggal Mulai <span class="text-red-500">*</span></label>
                <x-tanggal-picker id="{{ $ctx }}-mulai" wire:model="formTanggalMulai" display-format="j F Y" placeholder="Pilih tanggal mulai" :disabled="!$editable" />
                @if($editable)
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Default lanjut dari akhir periode sebelumnya — bisa diundurkan (jeda), tidak bisa dimajukan.</p>
                @endif
                @error('formTanggalMulai') <p class="text-xs text-red-600 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="{{ $ctx }}-durasi" class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Waktu Pelaksanaan (hari) <span class="text-red-500">*</span></label>
                <input id="{{ $ctx }}-durasi" type="number" min="1" max="3650" step="1"
                    wire:model.live.debounce.400ms="formDurasiHari"
                    placeholder="Contoh: 30" @if(!$editable) disabled @endif
                    class="w-full px-3 py-2.5 text-sm border rounded-lg focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white disabled:opacity-60 @error('formDurasiHari') border-red-500 @else border-gray-300 dark:border-gray-600 @enderror">
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Sisa &lt; 7 hari digabung ke minggu terakhir.</p>
                @error('formDurasiHari') <p class="text-xs text-red-600 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        @if($firstWeek)
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 mt-3">
            <div class="px-3 py-2 bg-amber-50/60 dark:bg-amber-900/20 rounded-lg border border-amber-200/80 dark:border-amber-800/60">
                <p class="text-[10px] font-medium uppercase tracking-wide text-amber-600/80 dark:text-amber-400/80">Tanggal Selesai</p>
                <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">{{ $lastWeek['selesai']->translatedFormat('d M Y') }}</p>
            </div>
            <div class="px-3 py-2 bg-amber-50/60 dark:bg-amber-900/20 rounded-lg border border-amber-200/80 dark:border-amber-800/60">
                <p class="text-[10px] font-medium uppercase tracking-wide text-amber-600/80 dark:text-amber-400/80">Minggu Lanjutan</p>
                <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">{{ count($draftWeeksList) }} minggu (M{{ $firstWeek['minggu_ke'] }}@if($lastWeek['minggu_ke'] !== $firstWeek['minggu_ke'])–M{{ $lastWeek['minggu_ke'] }}@endif)</p>
            </div>
            <div class="px-3 py-2 bg-amber-50/60 dark:bg-amber-900/20 rounded-lg border border-amber-200/80 dark:border-amber-800/60">
                <p class="text-[10px] font-medium uppercase tracking-wide text-amber-600/80 dark:text-amber-400/80">Bulan Kalender</p>
                <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">{{ count($draftBulan) }} bulan</p>
            </div>
        </div>

        <button type="button" x-on:click="showDetail = !showDetail"
            class="mt-3 inline-flex items-center gap-1.5 text-xs font-medium text-amber-700 hover:text-amber-900 dark:text-amber-300 dark:hover:text-amber-100 transition-colors">
            <svg class="w-3.5 h-3.5 transition-transform" :class="showDetail ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
            <span x-text="showDetail ? 'Sembunyikan detail periode' : 'Lihat detail periode (preview generate sistem)'"></span>
        </button>

        <div x-show="showDetail" x-cloak class="mt-2">
            <div class="inline-flex items-center gap-1 p-0.5 bg-amber-100/70 dark:bg-amber-900/40 rounded-lg mb-2">
                <button type="button" x-on:click="detailTab = 'minggu'"
                    class="px-3 py-1 text-xs font-medium rounded-md transition-colors"
                    :class="detailTab === 'minggu' ? 'bg-white dark:bg-amber-800 text-amber-800 dark:text-amber-100 shadow-sm' : 'text-amber-600 dark:text-amber-400 hover:text-amber-800 dark:hover:text-amber-200'">
                    Minggu Proyek ({{ count($draftWeeksList) }})
                </button>
                <button type="button" x-on:click="detailTab = 'bulan'"
                    class="px-3 py-1 text-xs font-medium rounded-md transition-colors"
                    :class="detailTab === 'bulan' ? 'bg-white dark:bg-amber-800 text-amber-800 dark:text-amber-100 shadow-sm' : 'text-amber-600 dark:text-amber-400 hover:text-amber-800 dark:hover:text-amber-200'">
                    Bulan Kalender ({{ count($draftBulan) }})
                </button>
            </div>

            {{-- Tabel minggu — kolom Bulan menunjukkan hasil pemetaan (plek form utama) --}}
            <div x-show="detailTab === 'minggu'" class="max-h-56 overflow-auto custom-scrollbar bg-white/80 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/60 rounded-lg">
                <table class="min-w-full text-xs">
                    <thead class="sticky top-0 bg-amber-100 dark:bg-amber-900">
                        <tr>
                            <th class="px-3 py-1.5 text-left font-semibold text-amber-800 dark:text-amber-200 w-24 whitespace-nowrap">Minggu</th>
                            <th class="px-3 py-1.5 text-left font-semibold text-amber-800 dark:text-amber-200 whitespace-nowrap">Periode Tanggal</th>
                            <th class="px-3 py-1.5 text-left font-semibold text-amber-800 dark:text-amber-200 w-20 whitespace-nowrap">Bulan</th>
                            <th class="px-3 py-1.5 text-right font-semibold text-amber-800 dark:text-amber-200 w-16 whitespace-nowrap">Hari</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-amber-100 dark:divide-amber-900/50">
                        @foreach($draftWeeksList as $w)
                        <tr wire:key="{{ $ctx }}-pv-minggu-{{ $w['minggu_lokal'] }}" class="hover:bg-amber-50/70 dark:hover:bg-amber-900/30">
                            <td class="px-3 py-1 font-medium text-amber-800 dark:text-amber-200 whitespace-nowrap">
                                Minggu Ke - {{ $w['minggu_lokal'] }} <span class="text-amber-500/80 dark:text-amber-400/70">(M{{ $w['minggu_ke'] }})</span>
                            </td>
                            <td class="px-3 py-1 text-amber-700 dark:text-amber-300 whitespace-nowrap">{{ $w['mulai']->translatedFormat('d M Y') }} – {{ $w['selesai']->translatedFormat('d M Y') }}</td>
                            <td class="px-3 py-1 text-amber-700 dark:text-amber-300 whitespace-nowrap">
                                @if(isset($weekBulan[$w['minggu_lokal']])) Bulan Ke - {{ $weekBulan[$w['minggu_lokal']] }} @else — @endif
                            </td>
                            <td class="px-3 py-1 text-right text-amber-700 dark:text-amber-300 whitespace-nowrap">{{ $w['total_hari'] }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Tabel bulan — cakupan minggu editable via ◀▶ plek form utama --}}
            <div x-show="detailTab === 'bulan'" class="max-h-56 overflow-auto custom-scrollbar bg-white/80 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/60 rounded-lg">
                @if($editable && !empty($formMingguBulanMap))
                <div class="flex items-center justify-between gap-2 px-3 py-1.5 bg-amber-50 dark:bg-amber-900/30 border-b border-amber-200/70 dark:border-amber-800/50">
                    <span class="text-[11px] text-amber-700 dark:text-amber-300">Pemetaan minggu→bulan disesuaikan manual — berlaku untuk semua work group</span>
                    <button type="button" wire:click="resetAdendumMingguMap"
                        wire:loading.attr="disabled" wire:target="resetAdendumMingguMap"
                        class="inline-flex items-center gap-1 text-[11px] font-medium text-amber-700 hover:text-amber-900 dark:text-amber-300 dark:hover:text-amber-100 underline underline-offset-2 disabled:opacity-50">
                        <svg wire:loading wire:target="resetAdendumMingguMap" class="animate-spin w-3 h-3" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        Reset ke otomatis
                    </button>
                </div>
                @endif
                <table class="min-w-full text-xs">
                    <thead class="sticky top-0 bg-amber-100 dark:bg-amber-900">
                        <tr>
                            <th class="px-3 py-1.5 text-left font-semibold text-amber-800 dark:text-amber-200 w-24 whitespace-nowrap">Bulan</th>
                            <th class="px-3 py-1.5 text-left font-semibold text-amber-800 dark:text-amber-200 whitespace-nowrap">Periode</th>
                            <th class="px-3 py-1.5 text-left font-semibold text-amber-800 dark:text-amber-200 w-32 whitespace-nowrap">Cakupan Minggu</th>
                            <th class="px-3 py-1.5 text-left font-semibold text-amber-800 dark:text-amber-200 whitespace-nowrap">Periode Tanggal</th>
                            <th class="px-3 py-1.5 text-right font-semibold text-amber-800 dark:text-amber-200 w-16 whitespace-nowrap">Hari</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-amber-100 dark:divide-amber-900/50">
                        @foreach($draftBulan as $b)
                        @php
                            $weekFirst = $draftWeeks[$b['minggu_dari']] ?? null;
                            $weekLast = $draftWeeks[$b['minggu_sampai']] ?? null;
                            $irisanFirst = $weekFirst && $weekFirst['mulai']->format('Y-m') !== $weekFirst['selesai']->format('Y-m');
                            $irisanLast = $weekLast && $weekLast['mulai']->format('Y-m') !== $weekLast['selesai']->format('Y-m');
                        @endphp
                        <tr wire:key="{{ $ctx }}-pv-bulan-{{ $b['bulan_ke'] }}" class="hover:bg-amber-50/70 dark:hover:bg-amber-900/30">
                            <td class="px-3 py-1 font-medium text-amber-800 dark:text-amber-200 whitespace-nowrap">Bulan Ke - {{ $b['bulan_ke'] }}</td>
                            <td class="px-3 py-1 text-amber-700 dark:text-amber-300 whitespace-nowrap">{{ $b['label'] }}</td>
                            <td class="px-3 py-1 text-amber-700 dark:text-amber-300 whitespace-nowrap">
                                <span class="inline-flex items-center gap-0.5">
                                    @if($editable && $b['bulan_ke'] > 1 && $b['total_minggu'] > 1 && $irisanFirst)
                                    <button type="button"
                                        wire:click="moveAdendumWeek({{ $b['minggu_dari'] }}, 'prev')"
                                        wire:loading.attr="disabled" wire:target="moveAdendumWeek({{ $b['minggu_dari'] }}, 'prev')"
                                        class="p-0.5 -ml-0.5 text-amber-500/70 hover:text-amber-700 dark:text-amber-400/70 dark:hover:text-amber-200 rounded transition-colors disabled:opacity-30"
                                        title="Pindahkan Minggu {{ $b['minggu_dari'] }} ke bulan sebelumnya">
                                        <svg wire:loading.class="hidden" wire:target="moveAdendumWeek({{ $b['minggu_dari'] }}, 'prev')" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                                        <svg wire:loading wire:target="moveAdendumWeek({{ $b['minggu_dari'] }}, 'prev')" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                    </button>
                                    @endif
                                    <span>Minggu {{ $b['minggu_dari'] }}@if($b['minggu_sampai'] !== $b['minggu_dari']) – {{ $b['minggu_sampai'] }}@endif
                                        <span class="text-amber-500/80 dark:text-amber-400/70">({{ $b['total_minggu'] }} mgg · M{{ $b['minggu_dari_abs'] }}{{ $b['minggu_sampai_abs'] !== $b['minggu_dari_abs'] ? '–'.$b['minggu_sampai_abs'] : '' }})</span>
                                    </span>
                                    @if($editable && $b['bulan_ke'] < count($draftBulan) && $b['total_minggu'] > 1 && $irisanLast)
                                    <button type="button"
                                        wire:click="moveAdendumWeek({{ $b['minggu_sampai'] }}, 'next')"
                                        wire:loading.attr="disabled" wire:target="moveAdendumWeek({{ $b['minggu_sampai'] }}, 'next')"
                                        class="p-0.5 -mr-0.5 text-amber-500/70 hover:text-amber-700 dark:text-amber-400/70 dark:hover:text-amber-200 rounded transition-colors disabled:opacity-30"
                                        title="Pindahkan Minggu {{ $b['minggu_sampai'] }} ke bulan berikutnya">
                                        <svg wire:loading.class="hidden" wire:target="moveAdendumWeek({{ $b['minggu_sampai'] }}, 'next')" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                        <svg wire:loading wire:target="moveAdendumWeek({{ $b['minggu_sampai'] }}, 'next')" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                    </button>
                                    @endif
                                </span>
                            </td>
                            <td class="px-3 py-1 text-amber-700 dark:text-amber-300 whitespace-nowrap">{{ $b['mulai']->translatedFormat('d M Y') }} – {{ $b['selesai']->translatedFormat('d M Y') }}</td>
                            <td class="px-3 py-1 text-right text-amber-700 dark:text-amber-300 whitespace-nowrap">{{ $b['total_hari'] }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>

    {{-- Work Groups — baris kartu plek Kurva-S utama --}}
    @if(count($draftBulan) > 0)
    <div class="space-y-3">
        <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">
            Distribusi rencana per bulan — total per grup maksimal sisa bobotnya
            (Σ hijau = pas sisa, kuning = kurang, merah = melebihi)
        </p>
        @foreach($formData['work_groups'] as $gi => $wg)
        @php
            $realWg = (float) ($formData['realisasi_per_group'][$wg['id']] ?? 0);
            $sisaWg = (float) ($formData['sisa_per_group'][$wg['id']] ?? 0);
            $wgOpen = $expandedGroupId === $wg['id'];
        @endphp
        <div wire:key="{{ $ctx }}-wg-{{ $wg['id'] }}" class="border border-gray-200 dark:border-gray-600 rounded-lg">

            {{-- Work Group Row --}}
            <div class="flex items-center gap-3 px-4 py-3 bg-gray-50 dark:bg-gray-700 {{ $wgOpen ? 'rounded-t-lg' : 'rounded-lg' }}">
                <span class="flex-shrink-0 w-7 h-7 rounded-full bg-amber-100 dark:bg-amber-800/50 text-amber-700 dark:text-amber-300 text-xs font-bold flex items-center justify-center">
                    {{ $gi + 1 }}
                </span>

                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate">{{ $wg['nama'] }}</p>
                    <p class="text-xs tabular-nums {{ round($realWg, 3) >= round((float) $wg['bobot'], 3) ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-500 dark:text-gray-400' }}">
                        Aktual {{ format_number_id($realWg, 3) }} / Bobot {{ format_number_id((float) $wg['bobot'], 3) }}% — sisa {{ format_number_id($sisaWg, 3) }}%
                    </p>
                </div>

                <span class="flex-shrink-0 inline-flex items-center justify-end gap-1 text-xs tabular-nums w-24"
                    :class="Math.round(sum({{ $wg['id'] }}) * 100) > Math.round((sisa[{{ $wg['id'] }}] || 0) * 100)
                        ? 'text-red-600 dark:text-red-400 font-semibold'
                        : (Math.round(sum({{ $wg['id'] }}) * 100) === Math.round((sisa[{{ $wg['id'] }}] || 0) * 100)
                            ? 'text-emerald-600 dark:text-emerald-400'
                            : 'text-yellow-600 dark:text-yellow-400')"
                    :title="'Total rencana: ' + fmt(sum({{ $wg['id'] }}), 3) + '% dari sisa ' + fmt(sisa[{{ $wg['id'] }}] || 0, 3) + '%'">
                    <span x-text="'Σ ' + fmt(sum({{ $wg['id'] }})) + '%'"></span>
                </span>

                <button type="button" wire:click="toggleFormGroup({{ $wg['id'] }})"
                    wire:loading.attr="disabled" wire:target="toggleFormGroup({{ $wg['id'] }})"
                    class="flex-shrink-0 flex items-center justify-center gap-1 w-24 px-2.5 py-1 text-xs font-medium rounded-md transition-colors disabled:opacity-60
                        {{ $wgOpen
                            ? 'bg-amber-100 text-amber-700 dark:bg-amber-800/50 dark:text-amber-300'
                            : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-600' }}"
                    title="{{ $editable ? 'Edit rencana bulanan' : 'Lihat rencana bulanan' }}">
                    <svg wire:loading.class="hidden" wire:target="toggleFormGroup({{ $wg['id'] }})" class="w-3.5 h-3.5 transition-transform {{ $wgOpen ? 'rotate-180' : '' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                    <svg wire:loading wire:target="toggleFormGroup({{ $wg['id'] }})" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                    {{ count($draftBulan) }} bulan
                </button>
            </div>

            {{-- Expanded Monthly Plan — plek tabel bulan Kurva-S utama --}}
            @if($wgOpen)
            <div class="border-t border-gray-200 dark:border-gray-600 px-4 py-3 rounded-b-lg">
                <div class="overflow-x-auto custom-scrollbar">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="bg-gray-50 dark:bg-gray-900/30">
                                <th class="px-3 py-1.5 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase w-44">Bulan</th>
                                <th class="px-3 py-1.5 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase w-44">Rencana (%)</th>
                                <th class="px-3 py-1.5 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase w-40">Mingguan</th>
                                <th class="px-3 py-1.5 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Keterangan</th>
                                <th class="px-3 py-1.5 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase w-28">Kumulatif</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/50">
                            @foreach($draftBulan as $b)
                            <tr wire:key="{{ $ctx }}-wg-{{ $wg['id'] }}-bulan-{{ $b['bulan_ke'] }}" class="hover:bg-gray-50/50 dark:hover:bg-gray-700/20">
                                <td class="px-3 py-1.5">
                                    <div class="flex items-center gap-2 whitespace-nowrap">
                                        <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-amber-50 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400 text-xs font-semibold">
                                            {{ $b['bulan_ke'] }}
                                        </span>
                                        <div class="leading-tight">
                                            <p class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ $b['label'] }}</p>
                                            <p class="text-[10px] text-gray-400 dark:text-gray-500">Mgg {{ $b['minggu_dari'] }}{{ $b['minggu_sampai'] !== $b['minggu_dari'] ? '–'.$b['minggu_sampai'] : '' }} · {{ $b['mulai']->format('d M') }} – {{ $b['selesai']->format('d M Y') }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-1.5">
                                    <div class="relative w-28">
                                        <input type="text" inputmode="decimal"
                                            wire:model.unintrusive="formPlan.{{ $wg['id'] }}.{{ $b['bulan_ke'] }}"
                                            data-wg="{{ $wg['id'] }}" data-bulan="{{ $b['bulan_ke'] }}" @if(!$editable) disabled @endif
                                            class="w-full pr-6 pl-2 py-1 text-sm border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-right tabular-nums disabled:opacity-60
                                                @error('formPlan.'.$wg['id'].'.'.$b['bulan_ke']) border-red-500 @enderror"
                                            placeholder="0,000">
                                        <span class="absolute right-1.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs">%</span>
                                    </div>
                                </td>
                                <td class="px-3 py-1.5">
                                    <div class="flex items-center gap-2 whitespace-nowrap">
                                        <button type="button"
                                            wire:click="toggleFormWeeks({{ $wg['id'] }}, {{ $b['bulan_ke'] }})"
                                            wire:loading.attr="disabled" wire:target="toggleFormWeeks({{ $wg['id'] }}, {{ $b['bulan_ke'] }})" @if(!$editable) disabled @endif
                                            class="flex items-center gap-1 px-1.5 py-0.5 text-xs font-medium rounded transition-colors disabled:opacity-50
                                                {{ $expandedFormWeeksKey === $wg['id'].'-'.$b['bulan_ke']
                                                    ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300'
                                                    : 'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-600' }}"
                                            title="Edit pembagian rencana ke minggu-minggu bulan ini">
                                            <span>Mgg</span>
                                            <svg wire:loading.class="hidden" wire:target="toggleFormWeeks({{ $wg['id'] }}, {{ $b['bulan_ke'] }})" class="w-3 h-3 transition-transform {{ $expandedFormWeeksKey === $wg['id'].'-'.$b['bulan_ke'] ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                            </svg>
                                            <svg wire:loading wire:target="toggleFormWeeks({{ $wg['id'] }}, {{ $b['bulan_ke'] }})" class="animate-spin w-3 h-3" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                                            </svg>
                                        </button>
                                        {{-- Σ mingguan vs bulanan — merah bila melebihi nilai bulanan --}}
                                        <span x-show="weekCount({{ $wg['id'] }}, {{ $b['bulan_ke'] }}) > 0" x-cloak
                                            class="text-xs tabular-nums"
                                            :class="Math.round(weekSum({{ $wg['id'] }}, {{ $b['bulan_ke'] }}) * 1000) > Math.round(num((vals[{{ $wg['id'] }}] || {})[{{ $b['bulan_ke'] }}]) * 1000)
                                                ? 'text-red-600 dark:text-red-400 font-semibold'
                                                : (Math.round(weekSum({{ $wg['id'] }}, {{ $b['bulan_ke'] }}) * 1000) === Math.round(num((vals[{{ $wg['id'] }}] || {})[{{ $b['bulan_ke'] }}]) * 1000)
                                                    ? 'text-emerald-600 dark:text-emerald-400'
                                                    : 'text-yellow-600 dark:text-yellow-400')"
                                            :title="'Σ mingguan ' + fmt(weekSum({{ $wg['id'] }}, {{ $b['bulan_ke'] }}), 3) + '% vs bulanan ' + fmt(num((vals[{{ $wg['id'] }}] || {})[{{ $b['bulan_ke'] }}])) + '% — merah bila melebihi'"
                                            x-text="'Σ ' + fmt(weekSum({{ $wg['id'] }}, {{ $b['bulan_ke'] }}), 3) + '%'">
                                        </span>
                                        <span x-show="weekCount({{ $wg['id'] }}, {{ $b['bulan_ke'] }}) === 0"
                                            class="text-[10px] text-gray-400 dark:text-gray-500 italic"
                                            title="Nilai bulan dibagi rata ke {{ $b['total_minggu'] }} minggunya (sisa ke minggu terakhir)">auto</span>
                                    </div>
                                </td>
                                <td class="px-3 py-1.5">
                                    <input type="text"
                                        wire:model.unintrusive.blur="formKeterangan.{{ $wg['id'] }}.{{ $b['bulan_ke'] }}" @if(!$editable) disabled @endif
                                        class="w-full px-2 py-1 text-sm border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-amber-500 dark:bg-gray-700 dark:text-white disabled:opacity-60"
                                        placeholder="Opsional...">
                                </td>
                                <td class="px-3 py-1.5 text-right">
                                    <span class="text-sm font-medium tabular-nums"
                                        :class="cum({{ $wg['id'] }}, {{ $b['bulan_ke'] }}) > (sisa[{{ $wg['id'] }}] || 0) + 0.01 ? 'text-red-600 dark:text-red-400' : 'text-gray-600 dark:text-gray-300'"
                                        x-text="fmt(cum({{ $wg['id'] }}, {{ $b['bulan_ke'] }})) + '%'">
                                    </span>
                                </td>
                            </tr>

                            {{-- Panel pembagian mingguan bulan ini (mingguan menang vs bagi-rata otomatis) --}}
                            @if($expandedFormWeeksKey === $wg['id'].'-'.$b['bulan_ke'])
                            <tr wire:key="{{ $ctx }}-wg-{{ $wg['id'] }}-bulan-{{ $b['bulan_ke'] }}-weeks" class="bg-amber-50/50 dark:bg-amber-900/10">
                                <td colspan="5" class="px-4 py-3">
                                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5 mb-2.5">
                                        <p class="text-xs font-medium text-amber-700 dark:text-amber-300">
                                            Pembagian Mingguan — Bulan ke-{{ $b['bulan_ke'] }} ({{ $b['label'] }}, {{ $b['cakupan'] ?? ('Mgg '.$b['minggu_dari'].($b['minggu_sampai'] !== $b['minggu_dari'] ? '–'.$b['minggu_sampai'] : '')) }})
                                            <span class="block sm:inline font-normal text-amber-500/80 dark:text-amber-400/70">nilai mingguan menimpa bagi rata otomatis · maks 3 desimal</span>
                                        </p>
                                        @if($editable)
                                        <div class="flex items-center gap-1.5 self-start sm:self-auto whitespace-nowrap">
                                            <button type="button"
                                                wire:click="requestBagiRataForm({{ $wg['id'] }}, {{ $b['bulan_ke'] }})"
                                                wire:loading.attr="disabled" wire:target="requestBagiRataForm({{ $wg['id'] }}, {{ $b['bulan_ke'] }})"
                                                class="p-1.5 rounded-lg border border-amber-300 dark:border-amber-700 text-amber-600 dark:text-amber-400 hover:bg-amber-100 hover:text-amber-800 dark:hover:bg-amber-900/40 dark:hover:text-amber-200 transition-colors disabled:opacity-50"
                                                title="Bagi Rata — bagi nilai bulanan rata ke semua minggunya (sisa ke minggu terakhir)"
                                                aria-label="Bagi rata nilai bulanan ke minggu-minggunya">
                                                <svg wire:loading.class="hidden" wire:target="requestBagiRataForm({{ $wg['id'] }}, {{ $b['bulan_ke'] }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/>
                                                </svg>
                                                <svg wire:loading wire:target="requestBagiRataForm({{ $wg['id'] }}, {{ $b['bulan_ke'] }})" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                                                </svg>
                                            </button>
                                            <button type="button"
                                                wire:click="requestClearFormWeeks({{ $wg['id'] }}, {{ $b['bulan_ke'] }})"
                                                wire:loading.attr="disabled" wire:target="requestClearFormWeeks({{ $wg['id'] }}, {{ $b['bulan_ke'] }})"
                                                class="p-1.5 rounded-lg border border-red-300 dark:border-red-800 text-red-500 dark:text-red-400 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-900/30 dark:hover:text-red-300 transition-colors disabled:opacity-50"
                                                title="Hapus Pembagian — bulan ini kembali ke bagi rata otomatis"
                                                aria-label="Hapus pembagian mingguan bulan ini">
                                                <svg wire:loading.class="hidden" wire:target="requestClearFormWeeks({{ $wg['id'] }}, {{ $b['bulan_ke'] }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3"/>
                                                </svg>
                                                <svg wire:loading wire:target="requestClearFormWeeks({{ $wg['id'] }}, {{ $b['bulan_ke'] }})" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                                                </svg>
                                            </button>
                                        </div>
                                        @endif
                                    </div>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                                        @foreach(range($b['minggu_dari'], $b['minggu_sampai']) as $ml)
                                        @php $wMeta = $draftWeeks[$ml] ?? null; @endphp
                                        <div wire:key="{{ $ctx }}-wg-{{ $wg['id'] }}-bulan-{{ $b['bulan_ke'] }}-week-{{ $ml }}">
                                            <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-0.5 truncate" @if($wMeta) title="{{ $wMeta['mulai']->translatedFormat('d M Y') }} – {{ $wMeta['selesai']->translatedFormat('d M Y') }}" @endif>
                                                Mgg {{ $ml }}@if($wMeta) <span class="text-gray-400 dark:text-gray-500">· M{{ $wMeta['minggu_ke'] }} · {{ $wMeta['mulai']->format('d M') }}–{{ $wMeta['selesai']->format('d M') }}</span>@endif
                                            </label>
                                            <div class="relative">
                                                <input type="text" inputmode="decimal"
                                                    wire:model.unintrusive="formPlanMingguan.{{ $wg['id'] }}.{{ $ml }}"
                                                    data-wg="{{ $wg['id'] }}" data-minggu="{{ $ml }}" @if(!$editable) disabled @endif
                                                    class="w-full pr-6 pl-2 py-1 text-xs border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-right tabular-nums disabled:opacity-60
                                                        @error('formPlanMingguan.'.$wg['id'].'.'.$ml) border-red-500 @enderror"
                                                    placeholder="0,000">
                                                <span class="absolute right-1.5 top-1/2 -translate-y-1/2 text-gray-400 text-[10px]">%</span>
                                            </div>
                                        </div>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                            @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif
        </div>
        @endforeach
    </div>
    @endif

    <div class="flex items-center justify-end gap-2 pt-1">
        <x-cancel-button wire:click="cancelForm" target="cancelForm" variant="secondary" size="sm" />
        <x-loading-button wire:click="saveAdendum" target="saveAdendum" variant="primary" size="sm" loadingText="Menyimpan...">
            <x-slot:icon>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
            </x-slot:icon>
            {{ $ad ? 'Update Adendum' : 'Simpan Adendum' }}
        </x-loading-button>
    </div>
</div>
