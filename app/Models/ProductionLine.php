<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionLine extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'name', 'erp_code', 'erp_aliases', 'description', 'department_id', 'sort_order', 'is_active'];

    protected $casts = [
        'erp_aliases' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Normalisasi kode line dari database induk project_epindo ke kode kanonik aplikasi.
     * Database induk menulis line PHC sebagai PHC1.
     */
    public static function normalizeErpCode(?string $line): ?string
    {
        if ($line === null) {
            return null;
        }

        $value = strtoupper(trim($line));

        if ($value === '') {
            return null;
        }

        return $value === 'PHC1' ? 'PHC' : $value;
    }

    /**
     * Seluruh kode yang dipakai database induk untuk line ini.
     *
     * @return array<int, string>
     */
    public function erpLineCodes(): array
    {
        $codes = array_merge([(string) $this->erp_code], $this->erp_aliases ?? []);

        $codes = array_map(fn ($code) => strtoupper(trim((string) $code)), $codes);

        return array_values(array_unique(array_filter($codes)));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(Kpi::class)->orderBy('sort_order')->orderBy('code');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('code');
    }
}
