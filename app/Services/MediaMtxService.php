<?php

namespace App\Services;

use App\Models\CctvCamera;
use DomainException;
use Illuminate\Support\Facades\Http;

/**
 * Gateway MediaMTX: mendaftarkan sumber RTSP kamera non-EZVIZ sebagai path
 * on-demand (ditarik hanya saat ada pemirsa) lalu mengembalikan URL HLS-nya.
 * API internal dipanggil sisi server; kredensial di dalam URL RTSP tidak
 * pernah diteruskan ke browser — path HLS hanya membawa nama kamera.
 */
class MediaMtxService
{
    private function apiBase(): string
    {
        $base = rtrim((string) config('services.mediamtx.api_url'), '/');
        if (! in_array(parse_url($base, PHP_URL_SCHEME) ?: '', ['http', 'https'], true)) {
            throw new DomainException('Gateway media belum dikonfigurasi. Hubungi pengelola aplikasi.');
        }

        return $base;
    }

    private function hlsBase(): string
    {
        $base = rtrim((string) config('services.mediamtx.hls_url'), '/');
        if (! in_array(parse_url($base, PHP_URL_SCHEME) ?: '', ['http', 'https'], true)) {
            throw new DomainException('Alamat tayangan gateway belum dikonfigurasi. Hubungi pengelola aplikasi.');
        }

        return $base;
    }

    private function request(string $method, string $path, ?array $body = null): ?array
    {
        try {
            $pending = Http::acceptJson()->connectTimeout(3)->timeout(10)
                ->withOptions(['allow_redirects' => false]);
            $response = $body === null
                ? $pending->send($method, $this->apiBase().$path)
                : $pending->send($method, $this->apiBase().$path, ['json' => $body]);

            return $response->successful() && is_array($response->json()) ? $response->json() : null;
        } catch (\Exception) {
            throw new DomainException('Gateway media tidak dapat dihubungi. Coba lagi nanti.');
        }
    }

    public function liveUrl(CctvCamera $camera): string
    {
        if (! $camera->is_active) {
            throw new DomainException('Kamera sedang dinonaktifkan.');
        }
        $source = trim((string) $camera->stream_url);
        if ($source === '') {
            throw new DomainException('URL stream kamera belum diisi. Lengkapi di Pengaturan CCTV.');
        }
        $path = 'cam-'.$camera->id;
        if ($this->request('POST', '/v3/config/paths/add/'.$path, ['name' => $path, 'source' => $source, 'sourceOnDemand' => true]) === null
            && $this->request('PATCH', '/v3/config/paths/patch/'.$path, ['source' => $source, 'sourceOnDemand' => true]) === null) {
            throw new DomainException('Gateway media menolak pendaftaran kamera. Periksa URL stream.');
        }

        return $this->hlsBase().'/'.$path.'/index.m3u8';
    }
}
