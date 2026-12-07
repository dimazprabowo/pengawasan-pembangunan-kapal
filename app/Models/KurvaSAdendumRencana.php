<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rencana Kurva S adendum per bulan per work group — bulan_ke LOKAL dalam
 * adendum (1..jumlah bulan adendum). Dibagi rata ke minggu-minggu bulannya
 * (aturan sama seperti kurva_s_rencana utama); pengelompokan minggu→bulan
 * mengikuti KontrakPeriodeService + override minggu_bulan_map adendum.
 * pct_rencana dalam poin persen proyek; total per grup dibatasi sisa bobot.
 */
class KurvaSAdendumRencana extends Model
{
    protected $table = 'kurva_s_adendum_rencana';

    protected $fillable = [
        'adendum_id',
        'work_group_id',
        'bulan_ke',
        'pct_rencana',
        'keterangan',
    ];

    protected $casts = [
        'bulan_ke' => 'integer',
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
