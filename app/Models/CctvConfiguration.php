<?php

namespace App\Models;

use App\Enums\CctvCredentialStatus;
use App\Enums\CctvStatus;
use App\Traits\HasUserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class CctvConfiguration extends Model
{
    use HasUserStamps, LogsActivity;

    protected $fillable = ['data_kapal_id', 'app_key', 'app_secret', 'is_active'];

    protected $hidden = ['app_key', 'app_secret'];

    protected function casts(): array
    {
        return ['app_key' => 'encrypted', 'app_secret' => 'encrypted', 'is_active' => 'boolean'];
    }

    public function dataKapal(): BelongsTo
    {
        return $this->belongsTo(DataKapal::class);
    }

    public function credentialStatus(string $field): CctvCredentialStatus
    {
        return in_array($field, ['app_key', 'app_secret'], true) && filled($this->getRawOriginal($field))
            ? CctvCredentialStatus::Stored : CctvCredentialStatus::Missing;
    }

    public function status(): CctvStatus
    {
        return $this->is_active ? CctvStatus::Active : CctvStatus::Inactive;
    }

    public function cameras(): HasMany
    {
        return $this->hasMany(CctvCamera::class, 'data_kapal_id', 'data_kapal_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('cctv')->logOnly(['data_kapal_id', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
