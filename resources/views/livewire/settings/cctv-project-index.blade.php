<div class="w-full space-y-6">
    <div>
        <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Pengaturan CCTV</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pilih data proyek untuk mengelola koneksi EZVIZ dan kamera. Kredensial tersimpan terenkripsi dan tidak ditampilkan kembali.</p>
    </div>
    <div class="flex flex-col sm:flex-row gap-3">
        <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari nama atau kode proyek..." aria-label="Cari proyek CCTV" class="flex-1 w-full" />
        <x-filter-popover :filters="['ownerFilter', 'galanganFilter']" :per-page="true">
            <div>
                <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Owner</label>
                <x-searchable-select wire:model.live="ownerFilter" :options="$ownerOptions" placeholder="Semua Owner" searchPlaceholder="Cari owner..." />
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Galangan</label>
                <x-searchable-select wire:model.live="galanganFilter" :options="$galanganOptions" placeholder="Semua Galangan" searchPlaceholder="Cari galangan..." />
            </div>
        </x-filter-popover>
    </div>
    <div class="relative bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
        <div wire:loading.flex wire:target="search,ownerFilter,galanganFilter,perPage,sortBy,resetFilters,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/80 dark:bg-gray-800/80" role="status" aria-label="Memuat data proyek">
            <svg class="animate-spin w-6 h-6 text-blue-600 dark:text-blue-400" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" /><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" /></svg>
        </div>
        <div class="overflow-x-auto custom-scrollbar">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                <thead class="bg-gray-50 dark:bg-gray-700/50 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    <tr>
                        <x-sortable-header field="nama" :sort-field="$sortField" :sort-dir="$sortDir">Data Proyek</x-sortable-header>
                        <x-sortable-header field="kode" :sort-field="$sortField" :sort-dir="$sortDir">Kode</x-sortable-header>
                        <th class="px-6 py-3 text-left">Owner / Galangan</th>
                        <th class="px-6 py-3 text-left">AppKey</th>
                        <th class="px-6 py-3 text-left">Secret</th>
                        <th class="px-6 py-3 text-center">Kamera</th>
                        <th class="px-6 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($projects as $project)
                        <tr wire:key="cctv-project-{{ $project->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-700/30 transition-colors">
                            <td class="px-6 py-4 font-medium text-gray-900 dark:text-white">{{ $project->nama }}</td>
                            <td class="px-6 py-4 font-mono text-gray-500 dark:text-gray-400">{{ $project->kode }}</td>
                            <td class="px-6 py-4 text-gray-500 dark:text-gray-400"><p>{{ $project->owner?->name ?? 'Tanpa owner' }}</p><p class="text-xs mt-1">{{ $project->galangan?->nama ?? 'Tanpa galangan' }}</p></td>
                            @foreach(['app_key', 'app_secret'] as $field)
                                <td class="px-6 py-4 whitespace-nowrap"><span class="inline-block px-2.5 py-1 rounded-full text-xs font-medium {{ ($project->cctvConfiguration?->credentialStatus($field) ?? \App\Enums\CctvCredentialStatus::Missing)->badgeClass() }}">{{ ($project->cctvConfiguration?->credentialStatus($field) ?? \App\Enums\CctvCredentialStatus::Missing)->label() }}</span></td>
                            @endforeach
                            <td class="px-6 py-4 text-center text-gray-700 dark:text-gray-300">{{ $project->cctv_cameras_count }}</td>
                            <td class="px-6 py-4 text-right">
                                <x-loading-button wire:click="openProject('{{ $project->getRouteKey() }}')" target="openProject('{{ $project->getRouteKey() }}')" size="sm" class="w-24" loadingText="Membuka..." title="Kelola CCTV proyek">
                                    <x-slot:icon>
                                        <x-icon name="cog" class="w-4 h-4" />
                                    </x-slot:icon>
                                    Kelola
                                </x-loading-button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12 text-center"><x-icon name="video-camera" class="h-12 w-12 mx-auto text-gray-400" /><p class="mt-3 text-sm text-gray-500 dark:text-gray-400">Tidak ada data proyek yang sesuai atau dapat Anda akses.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4 border-t border-gray-200 dark:border-gray-700">{{ $projects->links() }}</div>
    </div>
</div>
