<?php

namespace App\Models;

use App\Traits\HasEncryptedRouteKey;
use App\Traits\HasUserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ProyekFolder extends Model
{
    use HasEncryptedRouteKey, HasUserStamps, LogsActivity;

    protected $fillable = [
        'name',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Folder penampung proyek yang dibuat tanpa folder eksplisit (seeder,
     * import, kode internal). Folder ini memastikan invariant "semua proyek
     * wajib ada dalam folder" tetap terpenuhi di level model.
     */
    public static function defaultFolderId(): int
    {
        return static::firstOrCreate(['name' => 'Umum'])->id;
    }

    public function dataKapal(): HasMany
    {
        return $this->hasMany(DataKapal::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('proyek_folder')
            ->logOnly(['name'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
