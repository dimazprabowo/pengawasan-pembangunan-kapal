<?php

namespace App\Models;

use App\Traits\HasUserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Adendum perpanjangan waktu kontrak — menambah minggu proyek di luar
 * periode pelaksanaan utama. tanggal_mulai opsional: null berarti otomatis
 * lanjut dari akhir kontrak/adendum sebelumnya; tanggal selesai selalu
 * diturunkan berantai (KontrakPeriodeService), bukan disimpan.
 */
class KurvaSAdendum extends Model
{
    use HasUserStamps, LogsActivity;

    protected $table = 'kurva_s_adendum';

    protected $fillable = [
        'data_kapal_id',
        'nomor',
        'tanggal_mulai',
        'durasi_hari',
        'minggu_bulan_map',
    ];

    protected $casts = [
        'nomor' => 'integer',
        'tanggal_mulai' => 'date',
        'durasi_hari' => 'integer',
        'minggu_bulan_map' => 'array',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('kurva_s_adendum')
            ->logOnly(['data_kapal_id', 'nomor', 'tanggal_mulai', 'durasi_hari', 'minggu_bulan_map'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Nama tampilan adendum — otomatis dari nomor urut, bukan field input.
     */
    public function getNamaAttribute(): string
    {
        return 'Adendum '.$this->nomor;
    }

    public function dataKapal(): BelongsTo
    {
        return $this->belongsTo(DataKapal::class, 'data_kapal_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(KurvaSAdendumFile::class, 'adendum_id');
    }

    public function rencana(): HasMany
    {
        return $this->hasMany(KurvaSAdendumRencana::class, 'adendum_id')->orderBy('bulan_ke');
    }

    public function rencanaMingguan(): HasMany
    {
        return $this->hasMany(KurvaSAdendumRencanaMingguan::class, 'adendum_id')->orderBy('minggu_ke');
    }

    /**
     * Jumlah minggu adendum — aturan yang sama dengan kontrak:
     * blok 7 hari, sisa hari < 7 digabung ke minggu terakhir.
     */
    public function jumlahMinggu(): int
    {
        return max(1, intdiv($this->durasi_hari, 7));
    }
}
