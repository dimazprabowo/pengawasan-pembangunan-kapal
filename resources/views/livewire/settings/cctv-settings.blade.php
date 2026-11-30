<div class="w-full space-y-6">
    <x-slot name="header">
        <div>
            <nav class="text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
                <a href="{{ route('settings.cctv') }}" wire:navigate class="hover:text-blue-600 dark:hover:text-blue-400">Pengaturan CCTV</a>
                <span class="mx-1">/</span>
                <span class="text-gray-700 dark:text-gray-200">{{ $dataKapal->nama }}</span>
            </nav>
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">CCTV Proyek</h2>
        </div>
    </x-slot>

    @php
        $credentialStatus = $hasCredentials ? \App\Enums\CctvCredentialStatus::Stored : \App\Enums\CctvCredentialStatus::Missing;
        $canManage = auth()->user()->can('update', [\App\Models\CctvConfiguration::class, $dataKapal]);
        $canWatch = auth()->user()->can('watch', \App\Models\CctvConfiguration::class);
    @endphp

    {{-- Ringkasan proyek & koneksi --}}
    <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-slate-900 via-blue-900 to-blue-700 text-white shadow-lg">
        <svg class="absolute -right-12 -top-12 h-64 w-64 text-white/5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M2 6a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6Zm12.553 1.106A1 1 0 0 0 14 8v4a1 1 0 0 0 .553.894l2 1A1 1 0 0 0 18 13V7a1 1 0 0 0-1.447-.894l-2 1Z" /></svg>
        <div class="absolute inset-0 opacity-20" style="background-image: linear-gradient(rgba(255,255,255,.08) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.08) 1px, transparent 1px); background-size: 28px 28px;" aria-hidden="true"></div>
        <div class="relative p-6 sm:p-8 flex flex-col lg:flex-row lg:items-end lg:justify-between gap-6">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full text-center bg-white/10 px-3 py-1 text-xs font-medium ring-1 ring-white/20">
                        <x-icon name="video-camera" class="w-3.5 h-3.5" />
                        EZVIZ Open Platform
                    </span>
                    <span class="inline-block rounded-full text-center bg-white/10 px-2.5 py-1 font-mono text-xs ring-1 ring-white/20">{{ $dataKapal->kode }}</span>
                </div>
                <h3 class="mt-3 text-2xl sm:text-3xl font-bold break-words">{{ $dataKapal->nama }}</h3>
                <p class="mt-1 text-sm text-blue-100">{{ $dataKapal->owner?->name ?? 'Tanpa owner' }} · {{ $dataKapal->galangan?->nama ?? 'Tanpa galangan' }}</p>
                <p class="mt-3 max-w-xl text-xs text-blue-100/80">Kamera EZVIZ memakai koneksi akun proyek ini; kamera merek lain ditayangkan melalui gateway media memakai URL stream per kamera.</p>
            </div>
            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 lg:min-w-[30rem]">
                <div class="rounded-xl bg-white/10 p-3 ring-1 ring-white/15 backdrop-blur">
                    <dt class="text-[11px] uppercase tracking-wider text-blue-100">Total Kamera</dt>
                    <dd class="mt-1 text-2xl font-bold">{{ $stats['total'] }}</dd>
                </div>
                <div class="rounded-xl bg-white/10 p-3 ring-1 ring-white/15 backdrop-blur">
                    <dt class="text-[11px] uppercase tracking-wider text-blue-100">Kamera Aktif</dt>
                    <dd class="mt-1 text-2xl font-bold">{{ $stats['active'] }}</dd>
                </div>
                <div class="rounded-xl bg-white/10 p-3 ring-1 ring-white/15 backdrop-blur">
                    <dt class="text-[11px] uppercase tracking-wider text-blue-100">Koneksi</dt>
                    <dd class="mt-2 flex items-center gap-2 text-sm font-semibold">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $connectionStatus->dotClass() }}"></span>
                        {{ $connectionStatus->label() }}
                    </dd>
                </div>
                <div class="rounded-xl bg-white/10 p-3 ring-1 ring-white/15 backdrop-blur">
                    <dt class="text-[11px] uppercase tracking-wider text-blue-100">Kredensial</dt>
                    <dd class="mt-2 text-sm font-semibold">{{ $credentialStatus->label() }}</dd>
                </div>
            </dl>
        </div>
    </section>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <div class="xl:col-span-5 space-y-6">
            {{-- Koneksi EZVIZ --}}
            <form wire:submit="saveConnection" autocomplete="off" class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3 min-w-0">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 0 1 2 2m4 0a6 6 0 0 1-7.743 5.743L11 17H9v2H7v2H4a1 1 0 0 1-1-1v-2.586a1 1 0 0 1 .293-.707l5.964-5.964A6 6 0 1 1 21 9Z" /></svg>
                        </span>
                        <div class="min-w-0">
                            <h3 class="text-base font-semibold text-gray-900 dark:text-white">Koneksi EZVIZ</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Dipakai kamera EZVIZ; disimpan terenkripsi, tidak pernah ditampilkan kembali.</p>
                        </div>
                    </div>
                    <span class="inline-block shrink-0 rounded-full px-2.5 py-1 text-xs font-medium {{ $connectionStatus->badgeClass() }}">{{ $connectionStatus->label() }}</span>
                </div>

                <div class="p-5 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach(['app_key' => 'AppKey', 'app_secret' => 'Secret'] as $field => $label)
                            @php($status = $configuration?->credentialStatus($field) ?? \App\Enums\CctvCredentialStatus::Missing)
                            <div wire:key="credential-{{ $field }}" class="flex items-center justify-between gap-2 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700/40 px-3 py-2">
                                <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-200">
                                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2Zm10-10V7a4 4 0 0 0-8 0v4h8Z" /></svg>
                                    {{ $label }}
                                </span>
                                <span class="inline-block rounded-full px-2 py-0.5 text-[11px] font-medium {{ $status->badgeClass() }}">{{ $status->label() }}</span>
                            </div>
                        @endforeach
                    </div>

                    @if($canManage)
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="cctv-app-key" value="AppKey" :required="!$hasCredentials" />
                                <x-text-input id="cctv-app-key" type="password" wire:model.blur="app_key" autocomplete="new-password" placeholder="{{ $hasCredentials ? 'Kosongkan untuk mempertahankan' : 'Masukkan AppKey EZVIZ' }}" class="mt-1 block w-full" />
                                <x-input-error :messages="$errors->get('app_key')" />
                            </div>
                            <div>
                                <x-input-label for="cctv-app-secret" value="Secret" :required="!$hasCredentials" />
                                <x-text-input id="cctv-app-secret" type="password" wire:model.blur="app_secret" autocomplete="new-password" placeholder="{{ $hasCredentials ? 'Kosongkan untuk mempertahankan' : 'Masukkan Secret EZVIZ' }}" class="mt-1 block w-full" />
                                <x-input-error :messages="$errors->get('app_secret')" />
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <div>
                                <p class="text-sm font-medium text-gray-900 dark:text-white">Tampilkan di dashboard</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Nonaktifkan untuk menyembunyikan seluruh kamera proyek ini.</p>
                            </div>
                            <x-toggle-switch wire:click="$toggle('is_active')" target="$toggle" :active="$is_active" active-color="emerald" role="switch" :aria-checked="$is_active ? 'true' : 'false'" title="Tampilkan CCTV proyek di dashboard" />
                        </div>
                    @endif

                    <p class="text-xs text-gray-500 dark:text-gray-400">Gunakan AppKey dan Secret dari portal EZVIZ, bukan access token sementara. HLS bergantung pada dukungan perangkat dan layanan akun; aplikasi tidak mengubah enkripsi kamera.</p>
                </div>

                @if($canManage)
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-200 dark:border-gray-700 px-5 py-4">
                        <x-cancel-button wire:click="cancel" target="cancel" class="w-full sm:w-auto" />
                        <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                            <x-loading-button wire:click="testConnection" target="testConnection" variant="secondary" loadingText="Menguji..." class="w-full sm:w-auto" title="Uji koneksi tersimpan">
                                <x-slot:icon>
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7Z" /></svg>
                                </x-slot:icon>
                                Uji Koneksi
                            </x-loading-button>
                            <x-loading-button type="submit" target="saveConnection" loadingText="Menyimpan..." class="w-full sm:w-auto" title="Simpan koneksi">
                                <x-slot:icon>
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                </x-slot:icon>
                                Simpan Koneksi
                            </x-loading-button>
                        </div>
                    </div>
                @endif
            </form>

            {{-- Form kamera --}}
            @if($canManage)
                <form wire:submit="saveCamera" wire:key="camera-editor-{{ $cameraId ?? 'new' }}" class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border {{ $cameraId ? 'border-blue-300 dark:border-blue-700 ring-2 ring-blue-500/20' : 'border-gray-200 dark:border-gray-700' }} overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-900/30 dark:text-indigo-400">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $cameraId ? 'm16 4 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15v5Z' : 'M12 4v16m8-8H4' }}" /></svg>
                            </span>
                            <div class="min-w-0">
                                <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ $cameraId ? 'Edit Kamera' : 'Tambah Kamera' }}</h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Pilih merek, lalu isi serial/channel (EZVIZ) atau URL stream (merek lain).</p>
                            </div>
                        </div>
                    </div>

                    <div class="p-5 space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2">
                                <x-input-label for="cctv-name" value="Nama Kamera" :required="true" />
                                <x-text-input id="cctv-name" wire:model.blur="camera.name" placeholder="Contoh: Area pembangunan lambung" class="mt-1 block w-full" />
                                <x-input-error :messages="$errors->get('camera.name') ?: $errors->get('name')" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label for="cctv-vendor" value="Merek Kamera" :required="true" />
                                <x-searchable-select id="cctv-vendor" wire:model.live="camera.vendor" :options="$this->vendorOptions" placeholder="Pilih merek kamera" :clearable="false" class="mt-1" />
                                <x-input-error :messages="$errors->get('camera.vendor')" />
                            </div>
                            @if(($camera['vendor'] ?? 'ezviz') === \App\Enums\CctvVendor::Ezviz->value)
                                <div>
                                    <x-input-label for="cctv-serial" value="Serial Perangkat" :required="true" />
                                    <x-text-input id="cctv-serial" wire:model.blur="camera.device_serial" placeholder="Contoh: BK0118247" class="mt-1 block w-full font-mono uppercase" />
                                    <x-input-error :messages="$errors->get('camera.device_serial') ?: $errors->get('device_serial')" />
                                </div>
                                <div>
                                    <x-input-label for="cctv-channel" value="Channel" :required="true" />
                                    <x-text-input id="cctv-channel" type="number" min="1" max="65535" wire:model.blur="camera.channel_no" placeholder="Contoh: 1" class="mt-1 block w-full" />
                                    <x-input-error :messages="$errors->get('camera.channel_no') ?: $errors->get('channel_no')" />
                                </div>
                            @else
                                <div class="sm:col-span-2">
                                    <x-input-label for="cctv-stream-url" value="URL Stream (RTSP)" :required="!$hasStreamUrl" />
                                    <x-text-input id="cctv-stream-url" type="password" wire:model.blur="camera.stream_url" autocomplete="off" placeholder="{{ $hasStreamUrl ? 'Kosongkan untuk mempertahankan URL tersimpan' : 'Contoh: rtsp://admin:pass@192.168.1.64:554/Streaming/Channels/101' }}" class="mt-1 block w-full font-mono" />
                                    <x-input-error :messages="$errors->get('camera.stream_url') ?: $errors->get('stream_url')" />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Disimpan terenkripsi. Gateway media menarik stream ini saat tayangan diminta.</p>
                                </div>
                            @endif
                        </div>
                        <div class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <div>
                                <p class="text-sm font-medium text-gray-900 dark:text-white">Kamera aktif</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Kamera nonaktif tidak tampil di dashboard.</p>
                            </div>
                            <x-toggle-switch wire:click="$toggle('camera.is_active')" target="$toggle" :active="$camera['is_active']" active-color="emerald" role="switch" :aria-checked="$camera['is_active'] ? 'true' : 'false'" title="Aktifkan kamera" />
                        </div>
                    </div>

                    <div class="flex flex-col sm:flex-row items-center justify-between gap-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-200 dark:border-gray-700 px-5 py-4">
                        <x-cancel-button wire:click="cancelCamera" target="cancelCamera" class="w-full sm:w-auto" />
                        <x-loading-button type="submit" target="saveCamera" loadingText="Menyimpan..." class="w-full sm:w-auto" title="Simpan kamera">
                            <x-slot:icon>
                                <x-icon name="video-camera" class="w-4 h-4" />
                            </x-slot:icon>
                            {{ $cameraId ? 'Perbarui Kamera' : 'Tambah Kamera' }}
                        </x-loading-button>
                    </div>
                </form>
            @endif
        </div>

        {{-- Daftar kamera --}}
        <section class="xl:col-span-7 bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700" aria-label="Daftar kamera proyek">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">Daftar Kamera</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Kamera EZVIZ memakai koneksi proyek; merek lain memakai gateway media.</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <svg wire:loading wire:target="search,perPage,resetFilters,gotoPage,nextPage,previousPage,saveCamera,deleteCamera" class="animate-spin w-4 h-4 text-blue-600 dark:text-blue-400" viewBox="0 0 24 24" fill="none" role="status" aria-label="Memuat kamera"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" /><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" /></svg>
                    <span class="inline-block rounded-full text-center bg-blue-50 dark:bg-blue-900/20 px-2.5 py-1 text-xs font-semibold text-blue-700 dark:text-blue-300">{{ $stats['total'] }} kamera</span>
                </div>
            </div>

            <div class="p-5 space-y-4">
                <div class="flex flex-col sm:flex-row gap-3">
                    <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari nama kamera..." aria-label="Cari kamera" class="flex-1 w-full" />
                    <x-filter-popover :per-page="true" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @forelse($cameras as $row)
                        @php($cameraStatus = $row->status())
                        @php($rowVendor = $row->vendor ?? \App\Enums\CctvVendor::Ezviz)
                        @php($liveReady = ($rowVendor->usesCloudAccount() ? $configuration?->is_active === true : $gatewayReady) && auth()->user()->can('watch', $row))
                        @php($liveTitle = ! $row->is_active ? 'Aktifkan kamera untuk menonton live' : ($rowVendor->usesCloudAccount() ? ($configuration?->is_active ? 'Tonton live kamera' : 'Aktifkan koneksi proyek untuk menonton live') : ($gatewayReady ? 'Tonton live kamera' : 'Gateway media belum dikonfigurasi')))
                        <article wire:key="settings-camera-{{ $row->id }}" x-data="cctvPlayer" class="group min-w-0 overflow-hidden rounded-xl border transition-shadow hover:shadow-md {{ $cameraId === $row->id ? 'border-blue-400 ring-2 ring-blue-500/30 dark:border-blue-600' : 'border-gray-200 dark:border-gray-700' }}">
                            <div class="relative aspect-video bg-black">
                                <div class="absolute inset-0" wire:ignore>
                                    <video x-ref="video" controls muted playsinline preload="none" class="absolute inset-0 w-full h-full bg-black" aria-label="Tayangan CCTV" x-on:error="if (playing) error = 'Video belum dapat diputar. Coba muat ulang tayangan.'"></video>
                                    <div x-show="!playing" class="absolute inset-0 bg-gradient-to-br from-slate-800 via-slate-900 to-black">
                                        <div class="absolute inset-0 opacity-30" style="background-image: linear-gradient(rgba(255,255,255,.06) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.06) 1px, transparent 1px); background-size: 20px 20px;" aria-hidden="true"></div>
                                        <div class="absolute inset-0 flex items-center justify-center">
                                            <x-icon name="video-camera" class="w-10 h-10 text-white/25 transition-transform group-hover:scale-110" />
                                        </div>
                                    </div>
                                    <div x-show="loading" x-cloak class="absolute inset-0 flex items-center justify-center bg-black/50">
                                        <svg class="animate-spin w-8 h-8 text-white/80" viewBox="0 0 24 24" fill="none" role="status" aria-label="Menghubungkan tayangan"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" /><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" /></svg>
                                    </div>
                                    <span x-show="!playing" class="absolute bottom-3 left-3 text-[11px] font-medium uppercase tracking-wider text-white/50">{{ $rowVendor->label() }}</span>
                                    <span x-show="playing" x-cloak class="absolute bottom-3 left-3 inline-flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-red-400"><span class="h-1.5 w-1.5 rounded-full bg-red-500 animate-pulse"></span>Live</span>
                                    <p x-show="error" x-cloak x-text="error" role="status" class="absolute inset-x-0 bottom-0 bg-black/60 px-3 py-2 text-[11px] text-red-300"></p>
                                </div>
                                <span class="absolute left-3 top-3 z-10 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $cameraStatus->badgeClass() }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $cameraStatus->dotClass() }}"></span>
                                    {{ $cameraStatus->label() }}
                                </span>
                                @if($row->channel_no !== null)
                                    <span class="absolute right-3 top-3 z-10 inline-block rounded-md text-center bg-black/50 px-2 py-1 font-mono text-[11px] font-semibold text-white ring-1 ring-white/10">CH {{ $row->channel_no }}</span>
                                @endif
                            </div>
                            <div class="p-4">
                                <h4 class="font-semibold text-gray-900 dark:text-white break-words">{{ $row->name }}</h4>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $row->is_active ? ($rowVendor->usesCloudAccount() ? 'Ditampilkan saat koneksi proyek aktif' : 'Ditampilkan saat gateway media aktif') : 'Disembunyikan dari dashboard' }}</p>
                                @if($canWatch || $canManage)
                                    <div class="mt-4 space-y-2">
                                        @if($canWatch)
                                            <x-loading-button active-when="playing" active-variant="danger" x-on:click="togglePlayback({{ $row->id }})" x-bind:disabled="loading || {{ $liveReady ? 'false' : 'true' }}" x-bind:aria-pressed="playing" x-bind:aria-busy="loading" x-bind:title="playing ? 'Hentikan tayangan' : @js($liveTitle)" target="play({{ $row->id }})" wire:key="live-camera-{{ $row->id }}" size="sm" class="w-full" title="Tonton live kamera">
                                                <x-slot:icon>
                                                    <svg x-show="loading" x-cloak class="animate-spin w-4 h-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" /><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" /></svg>
                                                    <span x-show="!playing && !loading"><x-icon name="video-camera" class="w-4 h-4" /></span>
                                                    <svg x-show="playing && !loading" x-cloak class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M5 4h10a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z" /></svg>
                                                </x-slot:icon>
                                                <span x-text="loading ? 'Menghubungkan...' : (playing ? 'Hentikan' : 'Live')">Live</span>
                                            </x-loading-button>
                                        @endif
                                        @if($canManage)
                                            <div class="grid grid-cols-2 gap-2">
                                                <x-loading-button wire:click="editCamera({{ $row->id }})" target="editCamera({{ $row->id }})" wire:key="edit-camera-{{ $row->id }}" size="sm" variant="secondary" class="w-full" title="Edit kamera">
                                                    <x-slot:icon>
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m16 4 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15v5Z" /></svg>
                                                    </x-slot:icon>
                                                    Edit
                                                </x-loading-button>
                                                <x-loading-button wire:click="confirmDeleteCamera({{ $row->id }})" target="confirmDeleteCamera({{ $row->id }})" wire:key="delete-camera-{{ $row->id }}" size="sm" variant="danger" class="w-full" title="Hapus kamera">
                                                    <x-slot:icon>
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 7h12l-1 13H7L6 7Zm-2 0h16M9 7V4h6v3m-5 4v5m4-5v5" /></svg>
                                                    </x-slot:icon>
                                                    Hapus
                                                </x-loading-button>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="sm:col-span-2 py-12 text-center rounded-xl border border-dashed border-gray-300 dark:border-gray-600">
                            <x-icon name="video-camera" class="h-12 w-12 mx-auto text-gray-400" />
                            <p class="mt-3 text-sm font-medium text-gray-700 dark:text-gray-200">{{ $search !== '' ? 'Kamera tidak ditemukan' : 'Belum ada kamera' }}</p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $search !== '' ? 'Coba kata kunci lain atau reset filter.' : 'Tambahkan kamera pertama melalui form Tambah Kamera.' }}</p>
                        </div>
                    @endforelse
                </div>

                {{ $cameras->links() }}
            </div>
        </section>
    </div>

    <x-delete-modal wire:model="showDeleteModal" :show="$showDeleteModal" title="Hapus Kamera" message="Hapus kamera dari aplikasi? Perangkat fisik dan rekamannya tidak akan dihapus." confirmMethod="deleteCamera" />
</div>
