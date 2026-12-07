<?php

namespace App\Models;

use App\Traits\HasUserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class LaporanFinal extends Model
{
    use HasUserStamps, LogsActivity, SoftDeletes;

    protected $table = 'laporan_final';

    protected $fillable = [
        'proyek_folder_id',
        'user_id',
        'doc_path',
        'doc_name',
        'doc_status',
        'doc_generated_at',
        'doc_error',
        'pdf_path',
        'pdf_name',
        'pdf_status',
        'pdf_generated_at',
        'pdf_error',
    ];

    protected function casts(): array
    {
        return [
            'doc_generated_at' => 'datetime',
            'pdf_generated_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('laporan_final')
            ->logOnly(['proyek_folder_id', 'user_id', 'doc_path', 'doc_name', 'doc_status', 'doc_generated_at', 'pdf_path', 'pdf_status', 'pdf_generated_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function proyekFolder(): BelongsTo
    {
        return $this->belongsTo(ProyekFolder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDocProcessing(): bool
    {
        return in_array($this->doc_status, ['pending', 'processing']);
    }

    public function isDocCompleted(): bool
    {
        return $this->doc_status === 'completed';
    }

    public function isDocFailed(): bool
    {
        return $this->doc_status === 'failed';
    }

    public function hasDoc(): bool
    {
        return ! empty($this->doc_path) && ! empty($this->doc_name);
    }

    public function isPdfProcessing(): bool
    {
        return in_array($this->pdf_status, ['pending', 'processing']);
    }

    public function isPdfCompleted(): bool
    {
        return $this->pdf_status === 'completed';
    }

    public function isPdfFailed(): bool
    {
        return $this->pdf_status === 'failed';
    }

    public function hasPdf(): bool
    {
        return ! empty($this->pdf_path) && ! empty($this->pdf_name);
    }
}
