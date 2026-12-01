<?php

namespace App\Services;

use App\Enums\CctvVendor;
use App\Models\CctvCamera;
use App\Models\CctvConfiguration;
use App\Models\DataKapal;
use App\Traits\HasDynamicLike;
use App\Traits\SortsQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CctvService
{
    use HasDynamicLike, SortsQuery;

    public function projects(Builder $query, string $search, ?int $ownerId, ?int $galanganId, int $perPage, string $sortField, string $sortDir): LengthAwarePaginator
    {
        $query = (clone $query)->reorder()->with('cctvConfiguration')->withCount('cctvCameras')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('nama', $this->getLikeOperator(), '%'.$search.'%')->orWhere('kode', $this->getLikeOperator(), '%'.$search.'%')))
            ->when($ownerId, fn ($q) => $q->where('owner_id', $ownerId))
            ->when($galanganId, fn ($q) => $q->where('galangan_id', $galanganId));
        $this->applySorting($query, ['nama' => 'data_kapal.nama', 'kode' => 'data_kapal.kode'], $sortField, $sortDir, 'nama');

        return $query->paginate(in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10);
    }

    public function configuration(int $kapalId): ?CctvConfiguration
    {
        return CctvConfiguration::where('data_kapal_id', $kapalId)->first();
    }

    public function saveConfiguration(int $kapalId, array $input): void
    {
        DataKapal::findOrFail($kapalId);
        $current = $this->configuration($kapalId);
        $oldKey = $current ? app(EzvizService::class)->cacheKey($current) : null;
        $data = Validator::make($input, [
            'app_key' => [$current?->app_key ? 'nullable' : 'required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9]+$/'],
            'app_secret' => [$current?->app_secret ? 'nullable' : 'required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9]+$/'],
        ], [], ['app_key' => 'AppKey', 'app_secret' => 'Secret'])->validate();
        DB::transaction(function () use ($data, $current, $kapalId) {
            $record = $current ?? new CctvConfiguration(['data_kapal_id' => $kapalId]);
            $record->fill(array_filter($data, filled(...)))->save();
            if (filled($data['app_key'] ?? null) || filled($data['app_secret'] ?? null)) {
                activity('cctv')->performedOn($record)->withProperties(['credentials_updated' => true])->log('Kredensial EZVIZ diperbarui');
            }
        });
        if ($oldKey) {
            Cache::forget($oldKey);
        }
    }

    public function seedDefaults(array $definitions): void
    {
        DB::transaction(function () use ($definitions) {
            $projects = DataKapal::whereIn('nama', array_unique(array_column($definitions, 'project')))->get()->groupBy('nama');
            foreach ($definitions as $definition) {
                $project = $projects->get($definition['project']);
                if ($project?->count() !== 1) {
                    throw ValidationException::withMessages(['project' => 'Proyek seeder CCTV harus tersedia dan memiliki nama yang unik.']);
                }
                $serial = strtoupper(trim($definition['device_serial']));
                $kapalId = $project->first()->id;
                CctvConfiguration::firstOrCreate(['data_kapal_id' => $kapalId]);
                if (CctvCamera::where('data_kapal_id', $kapalId)->where('device_serial', $serial)->where('channel_no', $definition['channel_no'])->exists()) {
                    continue;
                }
                $this->saveCamera([
                    'name' => $definition['name'], 'data_kapal_id' => $kapalId, 'vendor' => CctvVendor::Ezviz->value,
                    'device_serial' => $serial, 'channel_no' => $definition['channel_no'], 'is_active' => true,
                ], [$kapalId]);
            }
        });
    }

    public function cameras(array $kapalIds, string $search = '', int $perPage = 10, bool $activeOnly = false): LengthAwarePaginator
    {
        return CctvCamera::with('dataKapal')->whereIn('data_kapal_id', $kapalIds)
            ->when($activeOnly, fn ($query) => $query->where('is_active', true)
                ->where(fn ($q) => $q->where('vendor', '!=', CctvVendor::Ezviz->value)
                    ->orWhereHas('configuration', fn ($config) => $config->whereNotNull('app_key')->whereNotNull('app_secret'))))
            ->when($search !== '', fn ($query) => $query->where('name', $this->getLikeOperator(), '%'.$search.'%'))
            ->orderBy('name')->orderBy('id')->paginate(in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10, ['*'], 'cameraPage');
    }

    public function cameraStats(int $kapalId): array
    {
        $row = CctvCamera::where('data_kapal_id', $kapalId)
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(CASE WHEN is_active THEN 1 ELSE 0 END), 0) as active')
            ->first();

        return ['total' => (int) $row->total, 'active' => (int) $row->active];
    }

    public function findCamera(array $kapalIds, int $id): CctvCamera
    {
        return CctvCamera::with(['dataKapal', 'configuration'])->whereIn('data_kapal_id', $kapalIds)->findOrFail($id);
    }

    public function liveUrl(CctvCamera $camera): string
    {
        return match ($camera->vendor ?? CctvVendor::Ezviz) {
            CctvVendor::Ezviz => app(EzvizService::class)->liveUrl($camera),
            CctvVendor::Hikvision => app(MediaMtxService::class)->liveUrl($camera),
        };
    }

    public function saveCamera(array $input, array $kapalIds, ?int $id = null): CctvCamera
    {
        $existing = $id === null ? null : $this->findCamera($kapalIds, $id);
        $vendor = CctvVendor::tryFrom((string) ($input['vendor'] ?? '')) ?? CctvVendor::Ezviz;
        $input['vendor'] ??= $vendor->value;
        $cloud = $vendor->usesCloudAccount();
        $input['device_serial'] = strtoupper(trim($input['device_serial'] ?? ''));
        $input['stream_url'] = trim($input['stream_url'] ?? '');
        $input['name'] = trim($input['name'] ?? '');
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:100'],
            'data_kapal_id' => ['required', 'integer', Rule::in($kapalIds)],
            'vendor' => ['required', Rule::enum(CctvVendor::class)],
            'app_key' => $cloud ? ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9]+$/'] : ['nullable'],
            'app_secret' => $cloud ? ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9]+$/'] : ['nullable'],
            'device_serial' => $cloud
                ? ['required', 'string', 'max:50', 'alpha_num:ascii', Rule::unique('cctv_cameras')->where('data_kapal_id', $input['data_kapal_id'] ?? null)->where('channel_no', $input['channel_no'] ?? 1)->ignore($id)]
                : ['nullable', 'string', 'max:50', 'alpha_num:ascii'],
            'channel_no' => $cloud ? ['required', 'integer', 'min:1', 'max:65535'] : ['nullable', 'integer', 'min:1', 'max:65535'],
            'stream_url' => $cloud
                ? ['nullable', 'string', 'max:500']
                : ['bail', $existing?->stream_url ? 'nullable' : 'required', 'string', 'max:500', 'regex:/^$|^rtsp:\/\//i'],
            'is_active' => ['required', 'boolean'],
        ], [], ['name' => 'nama kamera', 'data_kapal_id' => 'data kapal', 'vendor' => 'merek kamera', 'app_key' => 'AppKey', 'app_secret' => 'Secret', 'device_serial' => 'serial perangkat', 'channel_no' => 'channel', 'stream_url' => 'URL stream', 'is_active' => 'aktifkan kamera'])->validate();
        $credentials = ['app_key' => trim((string) ($data['app_key'] ?? '')), 'app_secret' => trim((string) ($data['app_secret'] ?? ''))];
        unset($data['app_key'], $data['app_secret']);
        if ($cloud) {
            $data['stream_url'] = null;
        } else {
            $data['device_serial'] = null;
            $data['channel_no'] = null;
            if ($data['stream_url'] === '' && $existing) {
                $data['stream_url'] = $existing->stream_url;
            }
            if (filled($data['stream_url'])) {
                $duplicate = CctvCamera::where('data_kapal_id', $data['data_kapal_id'])->where('id', '!=', $id ?? 0)
                    ->get()->contains(fn ($camera) => $camera->stream_url === $data['stream_url']);
                if ($duplicate) {
                    throw ValidationException::withMessages(['stream_url' => 'URL stream sudah dipakai kamera lain di proyek ini.']);
                }
            }
        }

        return DB::transaction(function () use ($data, $existing, $credentials) {
            DataKapal::findOrFail($data['data_kapal_id']);
            if (filled($credentials['app_key']) || filled($credentials['app_secret'])) {
                $this->saveConfiguration($data['data_kapal_id'], $credentials);
            }
            $camera = $existing ?? new CctvCamera;
            $camera->fill($data)->save();

            return $camera;
        });
    }

    public function deleteCamera(array $kapalIds, int $id): void
    {
        DB::transaction(fn () => $this->findCamera($kapalIds, $id)->delete());
    }
}
