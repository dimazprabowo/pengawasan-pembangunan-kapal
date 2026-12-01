<?php

namespace App\Services;

use App\Models\CctvCamera;
use App\Models\CctvConfiguration;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

class EzvizService
{
    private const AUTH_URL = 'https://open.ezvizlife.com';

    private const API_HOSTS = ['open.ezvizlife.com', 'isgpopen.ezvizlife.com', 'ieuopen.ezvizlife.com', 'iusopen.ezvizlife.com', 'isgpopen.ezviz.com', 'ieuopen.ezviz.com', 'iusopen.ezviz.com'];

    public function cacheKey(CctvConfiguration $config): string
    {
        return 'cctv.token.'.$config->data_kapal_id.'.'.hash('sha256', $config->getRawOriginal('app_key').$config->getRawOriginal('app_secret'));
    }

    private function post(string $base, string $path, array $data): array
    {
        if (! in_array($base, array_map(fn ($host) => 'https://'.$host, self::API_HOSTS), true)) {
            throw new DomainException('Region EZVIZ belum didukung. Hubungi pengelola aplikasi.');
        }
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(12)
                ->withOptions(['allow_redirects' => false])->post($base.'/api/lapp/'.$path, $data);
            if ($response->successful() && is_array($response->json())) {
                return $response->json();
            }
        } catch (\Exception) {
            throw new DomainException('Layanan EZVIZ tidak dapat dihubungi. Coba lagi nanti.');
        }
        throw new DomainException('Layanan EZVIZ tidak memberikan respons yang valid.');
    }

    public function token(CctvConfiguration $config): array
    {
        if (! $config->app_key || ! $config->app_secret) {
            throw new DomainException('Kredensial EZVIZ belum lengkap. Lengkapi di Pengaturan CCTV.');
        }
        $key = $this->cacheKey($config);
        if ($cached = Cache::get($key)) {
            return json_decode(Crypt::decryptString($cached), true, 512, JSON_THROW_ON_ERROR);
        }
        [$data, $domain] = $this->requestToken($config->app_key, $config->app_secret);
        $ttl = min(3600, (int) floor(((int) ($data['expireTime'] ?? 0)) / 1000 - time() - 60));
        if ($ttl <= 0) {
            throw new DomainException('Token EZVIZ sudah kedaluwarsa. Periksa waktu server.');
        }
        $token = ['token' => $data['accessToken'], 'domain' => $domain];
        Cache::put($key, Crypt::encryptString(json_encode($token, JSON_THROW_ON_ERROR)), $ttl);

        return $token;
    }

    public function probeCredentials(string $appKey, string $appSecret): void
    {
        $this->requestToken($appKey, $appSecret);
    }

    private function requestToken(string $appKey, string $appSecret): array
    {
        $response = $this->post(self::AUTH_URL, 'token/get', ['appKey' => $appKey, 'appSecret' => $appSecret]);
        $data = $response['data'] ?? null;
        if (! in_array($response['code'] ?? null, ['200', 200], true) || ! is_array($data)
            || ! is_string($data['accessToken'] ?? null) || $data['accessToken'] === ''
            || ! is_string($data['areaDomain'] ?? null) || ! is_numeric($data['expireTime'] ?? null)) {
            throw new DomainException('Autentikasi EZVIZ ditolak. Periksa AppKey, Secret, dan region akun.');
        }
        $domain = rtrim($data['areaDomain'], '/');
        if (! in_array($domain, array_map(fn ($host) => 'https://'.$host, self::API_HOSTS), true)) {
            throw new DomainException('Region akun EZVIZ tidak dikenali. Kredensial tidak diteruskan.');
        }

        return [$data, $domain];
    }

    public function liveUrl(CctvCamera $camera): string
    {
        $config = $camera->configuration;
        if (! $camera->is_active || ! $config?->hasCredentials()) {
            throw new DomainException('Kamera dinonaktifkan atau kredensial EZVIZ proyek belum diisi.');
        }
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = $this->token($config);
            $response = $this->post($token['domain'], 'live/address/get', [
                'accessToken' => $token['token'], 'deviceSerial' => $camera->device_serial,
                'channelNo' => $camera->channel_no, 'protocol' => 2, 'quality' => 2,
                'type' => 1, 'expireTime' => 300,
            ]);
            $code = (string) ($response['code'] ?? '');
            if ($code === '10002' && $attempt === 0) {
                Cache::forget($this->cacheKey($config));

                continue;
            }
            $url = $response['data']['url'] ?? '';
            if ($code !== '200' || ! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
                || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) !== null
                || str_contains($url, $token['token'])) {
                throw new DomainException('Live HLS belum tersedia. Periksa kamera online, serial/channel, izin layanan HLS, dan pengaturan enkripsi video di EZVIZ.');
            }

            return $url;
        }
        throw new DomainException('Token EZVIZ tidak valid. Uji kembali koneksi di Pengaturan CCTV.');
    }
}
