<section aria-label="CCTV kapal terpilih" class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-4 sm:p-6 space-y-4">
    <div class="pr-8"><h3 class="text-lg font-semibold text-gray-900 dark:text-white">Live CCTV</h3><p class="text-sm text-gray-500 dark:text-gray-400">Kamera mengikuti kapal yang dipilih pada Progres Proyek. Klik Live untuk memulai; tayangan tidak dimuat otomatis.</p></div>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @forelse($cameras as $camera)
            @php($cameraStatus = $camera->status())
            @php($cameraVendor = $camera->vendor ?? \App\Enums\CctvVendor::Ezviz)
            <article wire:key="dashboard-camera-{{ $camera->id }}-{{ $camera->updated_at->timestamp }}" x-data="cctvPlayer" class="group min-w-0 overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 transition-shadow hover:shadow-md">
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
                        <span x-show="!playing" class="absolute bottom-3 left-3 text-[11px] font-medium uppercase tracking-wider text-white/50">{{ $cameraVendor->label() }}</span>
                        <span x-show="playing" x-cloak class="absolute bottom-3 left-3 inline-flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-red-400"><span class="h-1.5 w-1.5 rounded-full bg-red-500 animate-pulse"></span>Live</span>
                        <p x-show="error" x-cloak x-text="error" role="status" class="absolute inset-x-0 bottom-0 bg-black/60 px-3 py-2 text-[11px] text-red-300"></p>
                    </div>
                    <span class="absolute left-3 top-3 z-10 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $cameraStatus->badgeClass() }}">
                        <span class="h-1.5 w-1.5 rounded-full {{ $cameraStatus->dotClass() }}"></span>
                        {{ $cameraStatus->label() }}
                    </span>
                    @if($camera->channel_no !== null)
                        <span class="absolute right-3 top-3 z-10 inline-block rounded-md text-center bg-black/50 px-2 py-1 font-mono text-[11px] font-semibold text-white ring-1 ring-white/10">CH {{ $camera->channel_no }}</span>
                    @endif
                </div>
                <div class="p-4">
                    <h4 class="font-semibold text-gray-900 dark:text-white break-words">{{ $camera->name }}</h4>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $camera->dataKapal->nama }}</p>
                    <div class="mt-4 space-y-2">
                        <x-loading-button active-when="playing" active-variant="danger" x-on:click="togglePlayback({{ $camera->id }})" x-bind:disabled="loading" x-bind:aria-pressed="playing" x-bind:aria-busy="loading" x-bind:title="playing ? 'Hentikan tayangan' : 'Tonton live kamera'" target="play({{ $camera->id }})" wire:key="play-camera-{{ $camera->id }}" size="sm" class="w-full" title="Tonton live kamera">
                            <x-slot:icon>
                                <svg x-show="loading" x-cloak class="animate-spin w-4 h-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" /><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" /></svg>
                                <span x-show="!playing && !loading"><x-icon name="video-camera" class="w-4 h-4" /></span>
                                <svg x-show="playing && !loading" x-cloak class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M5 4h10a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z" /></svg>
                            </x-slot:icon>
                            <span x-text="loading ? 'Menghubungkan...' : (playing ? 'Hentikan' : 'Live')">Live</span>
                        </x-loading-button>
                    </div>
                </div>
            </article>
        @empty
            <div class="lg:col-span-2 py-12 text-center">
                <x-icon name="video-camera" class="h-12 w-12 mx-auto text-gray-400" />
                @if($dataKapalId === null)
                    <p class="mt-3 text-sm font-medium text-gray-700 dark:text-gray-200">Pilih kapal untuk melihat CCTV</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Klik salah satu kapal pada tabel Progres Proyek untuk menampilkan kameranya.</p>
                @else
                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">Belum ada kamera aktif untuk kapal yang dipilih.</p>
                @endif
            </div>
        @endforelse
    </div>
    {{ $cameras->links() }}
</section>
