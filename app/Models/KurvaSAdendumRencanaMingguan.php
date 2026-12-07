<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Override rencana adendum per minggu per work group — minggu_ke LOKAL
 * dalam adendum (1..jumlah minggu adendum), pola kurva_s_rencana_mingguan
 * utama. Bila sebuah bulan adendum punya baris di sini, pembagian mingguannya
 * memakai nilai tersimpan apa adanya ("mingguan menang"); bulan tanpa baris
 * memakai bagi-rata dari rencana bulanannya.
 */
class KurvaSAdendumRencanaMingguan extends Model
{
    protected $table = 'kurva_s_adendum_rencana_mingguan';

    protected $fillable = [
        'adendum_id',
        'work_group_id',
        'minggu_ke',
        'pct_rencana',
    ];

    protected $casts = [
        'minggu_ke' => 'integer',
        'pct_rencana' => 'float',
    ];

    public function adendum(): BelongsTo
    {
        return $this->belongsTo(KurvaSAdendum::class, 'adendum_id');
    }

    public function workGroup(): BelongsTo
    {
        return $this->belongsTo(KurvaSWorkGroup::class, 'work_group_id');
    }
}
