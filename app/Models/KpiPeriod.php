<?php

namespace App\Models;

use App\Enums\PeriodStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiPeriod extends Model
{
    use HasFactory;

    protected $fillable = ['year', 'month', 'status', 'note'];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'status' => PeriodStatus::class,
    ];

    public function targets(): HasMany
    {
        return $this->hasMany(KpiTarget::class);
    }

    public function actuals(): HasMany
    {
        return $this->hasMany(KpiActual::class);
    }

    public function scopeOrdered($query)
    {
        return $query->orderByDesc('year')->orderByDesc('month');
    }

    public static function forDate(int $year, int $month): self
    {
        return self::firstOrCreate(
            ['year' => $year, 'month' => $month],
            ['status' => PeriodStatus::Open],
        );
    }

    /**
     * Ambil periode berdasarkan ID, atau periode terbuka terbaru, atau yang terakhir ada.
     */
    public static function resolve(?int $id = null): ?self
    {
        if ($id && ($period = self::find($id))) {
            return $period;
        }

        return self::where('status', PeriodStatus::Open)
            ->orderByDesc('year')->orderByDesc('month')->first()
            ?? self::ordered()->first();
    }

    public function getLabelAttribute(): string
    {
        return CarbonImmutable::createFromDate($this->year, $this->month, 1)
            ->locale('id')
            ->translatedFormat('F Y');
    }

    public function getShortLabelAttribute(): string
    {
        return CarbonImmutable::createFromDate($this->year, $this->month, 1)
            ->locale('id')
            ->translatedFormat('M Y');
    }

    public function previous(): ?self
    {
        $date = CarbonImmutable::createFromDate($this->year, $this->month, 1)->subMonth();

        return self::where('year', $date->year)->where('month', $date->month)->first();
    }

    public function allowsInput(): bool
    {
        return $this->status->allowsInput();
    }
}
