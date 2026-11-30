<?php

namespace App\Models;

use App\Enums\CctvStatus;
use App\Enums\CctvVendor;
use App\Traits\HasUserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class CctvCamera extends Model
{
    use HasUserStamps, LogsActivity;

    protected $fillable = ['data_kapal_id', 'name', 'vendor', 'device_serial', 'channel_no', 'stream_url', 'is_active'];

    protected $hidden = ['device_serial', 'stream_url'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'channel_no' => 'integer', 'vendor' => CctvVendor::class, 'stream_url' => 'encrypted'];
    }

    public function configuration(): BelongsTo
    {
        return $this->belongsTo(CctvConfiguration::class, 'data_kapal_id', 'data_kapal_id');
    }

    public function status(): CctvStatus
    {
        return $this->is_active ? CctvStatus::Active : CctvStatus::Inactive;
    }

    public function dataKapal(): BelongsTo
    {
        return $this->belongsTo(DataKapal::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('cctv')->logOnly(['name', 'data_kapal_id', 'vendor', 'channel_no', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
