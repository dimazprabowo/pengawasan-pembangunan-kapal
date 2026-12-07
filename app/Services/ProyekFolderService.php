<?php

namespace App\Services;

use App\Models\DataKapal;
use App\Models\ProyekFolder;
use Closure;
use Illuminate\Support\Collection;

class ProyekFolderService
{
    /**
     * Daftar folder + jumlah proyek di dalamnya, untuk strip folder di index.
     *
     * @param  Closure|null  $scope  Predicate pembatas dasar data kapal
     *                               (mis. scope akses user di Manajemen Laporan).
     *                               Bila diisi, folder tanpa proyek dalam scope
     *                               disembunyikan dan data_kapal_count hanya
     *                               menghitung proyek dalam scope.
     * @param  Closure|null  $match  Predicate kriteria aktif (search + filter).
     *                               Diisi hanya saat ada kriteria — folder tampil
     *                               bila namanya cocok dengan search ATAU berisi
     *                               proyek yang memenuhi kriteria; jumlah cocok
     *                               tersedia di matched_data_kapal_count.
     */
    public function getFolders(?Closure $scope = null, ?Closure $match = null, ?string $search = null): Collection
    {
        $query = ProyekFolder::query()->orderBy('name');

        if ($scope) {
            $query->withCount(['dataKapal' => $scope])
                ->whereHas('dataKapal', $scope);
        } else {
            $query->withCount('dataKapal');
        }

        if ($match) {
            $query->withCount(['dataKapal as matched_data_kapal_count' => $match])
                ->where(function ($q) use ($match, $search) {
                    if ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhereHas('dataKapal', $match);
                    } else {
                        $q->whereHas('dataKapal', $match);
                    }
                });
        }

        return $query->get();
    }

    public function create(array $data): ProyekFolder
    {
        return ProyekFolder::create(['name' => trim($data['name'])]);
    }

    public function update(ProyekFolder $folder, array $data): ProyekFolder
    {
        $folder->update(['name' => trim($data['name'])]);

        return $folder->fresh();
    }

    /**
     * Folder hanya bisa dihapus jika kosong — proyek di dalamnya harus
     * dipindahkan keluar dulu (data proyek tidak ikut terhapus diam-diam).
     */
    public function delete(ProyekFolder $folder): void
    {
        if ($folder->dataKapal()->exists()) {
            throw new \RuntimeException('Folder tidak dapat dihapus karena masih berisi proyek. Pindahkan proyek keluar folder terlebih dahulu.');
        }

        $folder->delete();
    }

    /**
     * Pindahkan proyek ke folder tujuan — proyek wajib selalu berada di dalam
     * folder, tidak ada opsi "keluar ke root".
     */
    public function moveProyek(DataKapal $dataKapal, ProyekFolder $folder): void
    {
        $dataKapal->update(['proyek_folder_id' => $folder->id]);
    }
}
