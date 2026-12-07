<?php

namespace App\Models;

use App\Enums\LaporanExternalKategori;
use App\Traits\HasUserStamps;
use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class LaporanExternal extends Model
{
    use HasFactory, HasUserStamps, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('laporan_external')
            ->logOnly(['laporan_harian_id', 'laporan_mingguan_id', 'laporan_bulanan_id', 'kategori', 'judul', 'deskripsi', 'tanggal_terbit', 'tanggal_kadaluarsa', 'tempat', 'nomor_dokumen', 'file_path', 'file_status'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    protected $table = 'laporan_external';

    protected $fillable = [
        'laporan_harian_id',
        'laporan_mingguan_id',
        'laporan_bulanan_id',
        'kategori',
        'judul',
        'deskripsi',
        'tanggal_terbit',
        'tanggal_kadaluarsa',
        'tempat',
        'nomor_dokumen',
        'file_path',
        'file_name',
        'file_size',
        'file_status',
        'file_error',
        'rendered_pages',
        'file_processed_at',
    ];

    protected $casts = [
        'kategori' => LaporanExternalKategori::class,
        'tanggal_terbit' => 'date',
        'tanggal_kadaluarsa' => 'date',
        'file_size' => 'integer',
        'rendered_pages' => 'array',
        'file_processed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function laporanHarian(): BelongsTo
    {
        return $this->belongsTo(LaporanHarian::class);
    }

    public function laporanMingguan(): BelongsTo
    {
        return $this->belongsTo(LaporanMingguan::class);
    }

    public function laporanBulanan(): BelongsTo
    {
        return $this->belongsTo(LaporanBulanan::class);
    }

    public function isSertifikat(): bool
    {
        return $this->kategori === LaporanExternalKategori::Sertifikat;
    }

    public function sertifikatMeta(): string
    {
        return collect([
            'No. Dokumen' => $this->nomor_dokumen,
            'Tempat' => $this->tempat,
            'Terbit' => $this->tanggal_terbit?->translatedFormat('d F Y'),
            'Berlaku s.d.' => $this->tanggal_kadaluarsa?->translatedFormat('d F Y') ?? 'Seumur hidup',
        ])->filter()->map(fn ($v, $k) => "{$k}: {$v}")->implode(' | ');
    }

    public static function kategoriSortOrder(): array
    {
        return array_flip(LaporanExternalKategori::values());
    }

    public static function sortedByKategori(Collection $externals): Collection
    {
        return $externals
            ->sortBy(fn (self $e) => self::kategoriSortOrder()[$e->kategori?->value ?? LaporanExternalKategori::Lainnya->value] ?? 99)
            ->values();
    }

    public static function sertifikatValidationRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value) || ($value['kategori'] ?? null) !== LaporanExternalKategori::Sertifikat->value) {
                return;
            }
            foreach ([
                'tanggal_terbit' => 'tanggal terbit',
                'tempat' => 'tempat/kota',
                'nomor_dokumen' => 'nomor sertifikat/dokumen',
            ] as $field => $label) {
                if (blank($value[$field] ?? null)) {
                    $fail("{$label} wajib diisi untuk kategori Sertifikat dan Dokumen Kapal.");
                }
            }
            $terbit = $value['tanggal_terbit'] ?? null;
            $kadaluarsa = $value['tanggal_kadaluarsa'] ?? null;
            if ($terbit && $kadaluarsa && strtotime($kadaluarsa) < strtotime($terbit)) {
                $fail('Tanggal kadaluarsa tidak boleh sebelum tanggal terbit.');
            }
        };
    }

    public static function sertifikatAttributes(array $row): array
    {
        $isSertifikat = ($row['kategori'] ?? null) === LaporanExternalKategori::Sertifikat->value;

        return [
            'tanggal_terbit' => $isSertifikat ? ($row['tanggal_terbit'] ?? null) ?: null : null,
            'tanggal_kadaluarsa' => $isSertifikat ? ($row['tanggal_kadaluarsa'] ?? null) ?: null : null,
            'tempat' => $isSertifikat ? (trim($row['tempat'] ?? '') ?: null) : null,
            'nomor_dokumen' => $isSertifikat ? (trim($row['nomor_dokumen'] ?? '') ?: null) : null,
        ];
    }

    public function isFileProcessing(): bool
    {
        return in_array($this->file_status, ['pending', 'processing']);
    }

    public function isFileCompleted(): bool
    {
        return $this->file_status === 'completed';
    }

    public function isFileFailed(): bool
    {
        return $this->file_status === 'failed';
    }

    public function hasFile(): bool
    {
        return ! empty($this->file_path) && ! empty($this->file_name);
    }

    public function getFileExtensionAttribute(): ?string
    {
        if (! $this->file_name) {
            return null;
        }

        return strtolower(pathinfo($this->file_name, PATHINFO_EXTENSION));
    }

    public function isImage(): bool
    {
        return in_array($this->file_extension ?? '', ['jpg', 'jpeg', 'png', 'webp']);
    }

    public function isPdf(): bool
    {
        return $this->file_extension === 'pdf';
    }

    public function isPreviewable(): bool
    {
        return $this->isImage() || $this->isPdf();
    }
}
