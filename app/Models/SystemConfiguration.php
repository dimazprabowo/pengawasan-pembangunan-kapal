<?php

namespace App\Models;

use App\Enums\ConfigCategory;
use App\Enums\ConfigDataType;
use App\Traits\HasUserStamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemConfiguration extends Model
{
    use HasFactory;
    use HasUserStamps;

    protected $fillable = [
        'key',
        'category',
        'value',
        'data_type',
        'description',
        'is_editable',
        'is_active',
    ];

    protected $casts = [
        'category' => ConfigCategory::class,
        'data_type' => ConfigDataType::class,
        'is_editable' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByCategory($query, ConfigCategory $category)
    {
        return $query->where('category', $category);
    }

    public function scopeEditable($query)
    {
        return $query->where('is_editable', true);
    }

    // Accessors
    public function getParsedValueAttribute()
    {
        return $this->data_type->cast($this->value);
    }

    // Static Methods
    public static function get(string $key, $default = null)
    {
        // Guard: tabel belum ada (mis. saat test tanpa migrasi/early boot)
        if (! Schema::hasTable('system_configurations')) {
            return $default;
        }

        // Cache nilai mentah (string + data_type) — cache.serialization=json
        // melarang objek, jadi cast (mis. Carbon untuk datetime) dilakukan
        // setelah data keluar dari cache.
        $resolve = function () use ($key) {
            $config = self::where('key', $key)->where('is_active', true)->first();

            return $config
                ? ['value' => $config->value, 'data_type' => $config->getRawOriginal('data_type')]
                : false;
        };

        $raw = Cache::get("config.{$key}");

        // Format cache lama (parsed value langsung) dianggap stale — recompute.
        if ($raw !== false && ! is_array($raw)) {
            Cache::forget("config.{$key}");
            $raw = null;
        }

        $raw ??= Cache::remember("config.{$key}", 3600, $resolve);

        if ($raw === false) {
            return $default;
        }

        return ConfigDataType::from($raw['data_type'])->cast((string) $raw['value']);
    }

    public static function set(string $key, $value, string $category = 'general', string $dataType = 'string'): self
    {
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
            $dataType = 'json';
        } elseif (is_bool($value)) {
            $value = $value ? '1' : '0';
            $dataType = 'boolean';
        } elseif (is_int($value)) {
            $dataType = 'integer';
        }

        $config = self::updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'category' => $category,
                'data_type' => $dataType,
                'is_active' => true,
            ]
        );

        Cache::forget("config.{$key}");

        return $config;
    }

    // Boot
    protected static function boot()
    {
        parent::boot();

        static::saved(function ($config) {
            Cache::forget("config.{$config->key}");
        });

        static::deleted(function ($config) {
            Cache::forget("config.{$config->key}");
        });
    }
}
