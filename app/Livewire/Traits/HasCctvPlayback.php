<?php

namespace App\Livewire\Traits;

use App\Models\CctvConfiguration;
use App\Services\CctvService;

/**
 * Aksi play(id) untuk komponen Livewire yang memutar live HLS kamera.
 * Komponen wajib memakai AuthorizesRequests + HasNotification dan
 * mendefinisikan `cctvKapalIds(): array` berisi id data kapal yang
 * diizinkan untuk aksi ini (kamera kapal lain ditolak 404).
 */
trait HasCctvPlayback
{
    public function play(int $id, CctvService $service): ?string
    {
        $this->authorize('watch', CctvConfiguration::class);
        $camera = $service->findCamera($this->cctvKapalIds(), $id);
        $this->authorize('watch', $camera);
        try {
            return $service->liveUrl($camera);
        } catch (\DomainException $e) {
            $this->notifyWarning($e->getMessage());
        } catch (\Exception $e) {
            \Log::error('Live CCTV gagal', ['type' => get_class($e)]);
            $this->notifyError('Tayangan CCTV belum dapat dimuat. Silakan coba lagi.');
        }

        return null;
    }
}
