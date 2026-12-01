<?php

namespace App\Livewire\Settings;

use App\Enums\CctvStatus;
use App\Enums\CctvVendor;
use App\Livewire\Traits\HasCctvPlayback;
use App\Livewire\Traits\HasDataKapalFilter;
use App\Livewire\Traits\HasNotification;
use App\Models\CctvConfiguration;
use App\Models\DataKapal;
use App\Services\CctvService;
use App\Services\EzvizService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Pengaturan - CCTV'])]
class CctvSettings extends Component
{
    use AuthorizesRequests, HasCctvPlayback, HasDataKapalFilter, HasNotification, WithPagination;

    public DataKapal $dataKapal;

    public string $app_key = '';

    public string $app_secret = '';

    #[Locked]
    public bool $hasCredentials = false;

    #[Locked]
    public ?int $cameraId = null;

    #[Locked]
    public ?int $deleteId = null;

    public bool $showDeleteModal = false;

    #[Locked]
    public bool $hasStreamUrl = false;

    public array $camera = ['name' => '', 'vendor' => 'ezviz', 'device_serial' => '', 'channel_no' => 1, 'stream_url' => '', 'is_active' => true];

    public string $search = '';

    public int $perPage = 10;

    public bool $filterChanged = false;

    public function mount(DataKapal $dataKapal, CctvService $service): void
    {
        $this->dataKapal = $dataKapal;
        $this->authorize('viewProject', [CctvConfiguration::class, $this->dataKapal]);
        $config = $service->configuration($this->dataKapal->id);
        $this->hasCredentials = $config?->hasCredentials() ?? false;
    }

    private function cctvKapalIds(): array
    {
        return $this->getDataKapalQuery()->whereKey($this->dataKapal->id)->pluck('id')->all();
    }

    public function rules(): array
    {
        return [
            'app_key' => $this->usesCloudAccount() ? [$this->hasCredentials ? 'nullable' : 'required', 'string', 'max:255', 'alpha_num:ascii'] : ['nullable'],
            'app_secret' => $this->usesCloudAccount() ? [$this->hasCredentials ? 'nullable' : 'required', 'string', 'max:255', 'alpha_num:ascii'] : ['nullable'],
            'camera.name' => ['required', 'string', 'max:100'],
            'camera.vendor' => ['required', Rule::enum(CctvVendor::class)],
            'camera.device_serial' => $this->usesCloudAccount() ? ['required', 'string', 'max:50', 'alpha_num:ascii'] : ['nullable', 'string', 'max:50', 'alpha_num:ascii'],
            'camera.channel_no' => $this->usesCloudAccount() ? ['required', 'integer', 'min:1', 'max:65535'] : ['nullable', 'integer', 'min:1', 'max:65535'],
            'camera.stream_url' => $this->usesCloudAccount()
                ? ['nullable', 'string', 'max:500']
                : ['bail', $this->hasStreamUrl ? 'nullable' : 'required', 'string', 'max:500', 'regex:/^$|^rtsp:\/\//i'],
        ];
    }

    private function usesCloudAccount(): bool
    {
        return CctvVendor::tryFrom((string) ($this->camera['vendor'] ?? ''))?->usesCloudAccount() ?? true;
    }

    public function getVendorOptionsProperty(): array
    {
        return array_map(fn (CctvVendor $vendor) => ['value' => $vendor->value, 'label' => $vendor->label()], CctvVendor::cases());
    }

    public function validationAttributes(): array
    {
        return ['app_key' => 'AppKey', 'app_secret' => 'Secret', 'camera.name' => 'nama kamera', 'camera.vendor' => 'merek kamera', 'camera.device_serial' => 'serial perangkat', 'camera.channel_no' => 'channel', 'camera.stream_url' => 'URL stream'];
    }

    public function updated(string $property): void
    {
        if (array_key_exists($property, $this->rules())) {
            $this->validateOnly($property);
        }
    }

    private function runAction(\Closure $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->notifyValidationError($e);
            throw $e;
        } catch (\DomainException $e) {
            $this->notifyWarning($e->getMessage());
        } catch (\Exception $e) {
            \Log::error('Operasi pengaturan CCTV gagal', ['type' => get_class($e)]);
            $this->notifyError('Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    public function back()
    {
        $this->authorize('viewProject', [CctvConfiguration::class, $this->dataKapal]);

        return $this->redirect(route('settings.cctv'), navigate: true);
    }

    public function testConnection(CctvService $service, EzvizService $ezviz): void
    {
        $this->authorize('update', [CctvConfiguration::class, $this->dataKapal]);
        $this->runAction(function () use ($service, $ezviz) {
            if (filled($this->app_key) || filled($this->app_secret)) {
                $this->validateOnly('app_key', ['app_key' => ['required', 'string', 'max:255', 'alpha_num:ascii']]);
                $this->validateOnly('app_secret', ['app_secret' => ['required', 'string', 'max:255', 'alpha_num:ascii']]);
                $ezviz->probeCredentials($this->app_key, $this->app_secret);
                $this->notifySuccess('Kredensial EZVIZ yang diisi berhasil terautentikasi.');

                return;
            }
            $config = $service->configuration($this->dataKapal->id);
            if (! $config?->hasCredentials()) {
                throw new \DomainException('Isi AppKey dan Secret pada form kamera terlebih dahulu.');
            }
            Cache::forget($ezviz->cacheKey($config));
            $ezviz->token($config);
            $this->notifySuccess('Autentikasi EZVIZ berhasil. Uji live kamera melalui dashboard.');
        });
    }

    public function editCamera(int $id, CctvService $service): void
    {
        $this->authorize('update', [CctvConfiguration::class, $this->dataKapal]);
        $record = $service->findCamera($this->cctvKapalIds(), $id);
        $this->authorize('update', $record);
        $this->cameraId = $id;
        $this->hasStreamUrl = filled($record->stream_url);
        $this->camera = array_merge($record->only(['name', 'device_serial', 'channel_no', 'is_active']), ['vendor' => ($record->vendor ?? CctvVendor::Ezviz)->value, 'stream_url' => '']);
        $this->resetValidation();
    }

    public function resetCamera(): void
    {
        $this->authorize('update', [CctvConfiguration::class, $this->dataKapal]);
        $this->reset(['camera', 'cameraId', 'hasStreamUrl', 'app_key', 'app_secret']);
        $this->resetValidation();
    }

    public function saveCamera(CctvService $service): void
    {
        $this->authorize('update', [CctvConfiguration::class, $this->dataKapal]);
        if ($this->cameraId !== null) {
            $this->authorize('update', $service->findCamera($this->cctvKapalIds(), $this->cameraId));
        }
        $this->runAction(function () use ($service) {
            $this->validate();
            $service->saveCamera(array_merge($this->camera, $this->only(['app_key', 'app_secret']), ['data_kapal_id' => $this->dataKapal->id]), $this->cctvKapalIds(), $this->cameraId);
            $this->hasCredentials = $service->configuration($this->dataKapal->id)?->hasCredentials() ?? false;
            $this->resetCamera();
            $this->resetPage('cameraPage');
            $this->notifySuccess('Data kamera disimpan.');
        });
    }

    public function confirmDeleteCamera(int $id, CctvService $service): void
    {
        $this->authorize('update', [CctvConfiguration::class, $this->dataKapal]);
        $this->authorize('delete', $service->findCamera($this->cctvKapalIds(), $id));
        $this->deleteId = $id;
        $this->showDeleteModal = true;
    }

    public function closeDeleteModal(): void
    {
        $this->reset(['deleteId', 'showDeleteModal']);
    }

    public function deleteCamera(CctvService $service): void
    {
        $this->authorize('update', [CctvConfiguration::class, $this->dataKapal]);
        abort_if($this->deleteId === null, 404);
        $this->authorize('delete', $service->findCamera($this->cctvKapalIds(), $this->deleteId));
        $this->runAction(function () use ($service) {
            $service->deleteCamera($this->cctvKapalIds(), $this->deleteId);
            if ($this->cameraId === $this->deleteId) {
                $this->resetCamera();
            }
            $this->closeDeleteModal();
            $this->resetPage('cameraPage');
            $this->notifySuccess('Kamera dihapus dari aplikasi. Perangkat EZVIZ tidak dihapus.');
        });
    }

    public function updatingSearch(): void
    {
        $this->resetPage('cameraPage');
        $this->filterChanged = true;
    }

    public function updatingPerPage(): void
    {
        $this->resetPage('cameraPage');
        $this->filterChanged = true;
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'perPage']);
        $this->resetPage('cameraPage');
        $this->filterChanged = true;
    }

    public function render(CctvService $service)
    {
        $this->authorize('viewProject', [CctvConfiguration::class, $this->dataKapal]);
        $cameras = $service->cameras($this->cctvKapalIds(), $this->search, $this->perPage);
        if ($this->filterChanged) {
            $this->notifyInfo("Ditemukan {$cameras->total()} kamera.");
            $this->filterChanged = false;
        }

        $configuration = $service->configuration($this->dataKapal->id);

        return view('livewire.settings.cctv-settings', [
            'cameras' => $cameras,
            'configuration' => $configuration,
            'connectionStatus' => $configuration?->status() ?? CctvStatus::Unconfigured,
            'stats' => $service->cameraStats($this->dataKapal->id),
            'gatewayReady' => filled(config('services.mediamtx.hls_url')),
        ]);
    }
}
