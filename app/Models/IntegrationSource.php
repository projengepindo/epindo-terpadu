<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class IntegrationSource extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'type', 'base_url', 'auth_type', 'credentials', 'token_hash',
        'mapping', 'is_active', 'last_synced_at',
    ];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'mapping' => 'array',
        'is_active' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    protected $hidden = ['token_hash', 'credentials'];

    protected static function booted(): void
    {
        static::creating(function (self $source) {
            if (blank($source->slug)) {
                $source->slug = static::generateUniqueSlug((string) $source->name);
            }
        });
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'source';
        $slug = $base;
        $suffix = 2;

        while (static::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getRouteKey(): mixed
    {
        return $this->slug ?: $this->getKey();
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where('slug', $value)->first()
            ?? $this->where($this->getKeyName(), $value)->first();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(IntegrationLog::class)->latest();
    }

    /**
     * Terbitkan token baru untuk endpoint ingest. Plain token hanya
     * dikembalikan sekali saat pembuatan / rotasi.
     */
    public function issueToken(): string
    {
        $plain = 'kpi_'.Str::random(40);
        $this->forceFill(['token_hash' => hash('sha256', $plain)])->save();

        return $plain;
    }

    public static function findByPlainToken(string $plain): ?self
    {
        return self::where('token_hash', hash('sha256', $plain))->where('is_active', true)->first();
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'erp' => 'ERP / Sistem Internal',
            'machine' => 'Mesin / PLC',
            'csv' => 'Import CSV',
            'api' => 'REST API',
            default => ucfirst($this->type),
        };
    }
}
