<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErpMetricMapping extends Model
{
    use HasFactory;

    protected $fillable = [
        'kpi_id', 'source_type', 'code', 'description', 'unit', 'numerator', 'denominator',
        'api_endpoint', 'api_scope', 'api_line', 'api_field', 'api_aggregate',
        'result_type', 'result_multiplier', 'result_divisor', 'is_active',
        'last_synced_at', 'last_value', 'last_error',
    ];

    protected $casts = [
        'numerator' => 'array',
        'denominator' => 'array',
        'result_multiplier' => 'decimal:6',
        'result_divisor' => 'decimal:6',
        'is_active' => 'boolean',
        'last_synced_at' => 'datetime',
        'last_value' => 'decimal:4',
    ];

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(Kpi::class);
    }

    public function isApi(): bool
    {
        return $this->source_type === 'api';
    }

    /**
     * Tabel/endpoint asal data untuk ditampilkan pada halaman Integrasi.
     *
     * @return array<int, string>
     */
    public function sourceTables(): array
    {
        if ($this->isApi()) {
            return $this->api_endpoint ? ['API: '.$this->api_endpoint] : [];
        }

        $tables = [];

        foreach ([$this->numerator, $this->denominator] as $spec) {
            if (! is_array($spec)) {
                continue;
            }

            if (! empty($spec['table'])) {
                $tables[] = (string) $spec['table'];
            }

            foreach ($spec['joins'] ?? [] as $join) {
                if (! empty($join['table'])) {
                    $tables[] = (string) $join['table'];
                }
            }
        }

        return array_values(array_unique($tables));
    }

    public function sourceLabel(): string
    {
        return $this->isApi() ? 'API EPINDO' : 'Database ERP';
    }

    public function resultTypeLabel(): string
    {
        return match ($this->result_type) {
            'percent' => 'Persentase (%)',
            'ppm' => 'PPM',
            'ratio' => 'Rasio',
            default => 'Nilai langsung',
        };
    }
}
