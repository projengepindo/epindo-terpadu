<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * Rencana / Jadwal Preventive Maintenance per mesin.
 *
 * Jadwal terjadwal digenerate dari `frequency_days` sehingga modul dapat
 * menghitung "PM terjadwal"vs "PM selesai" untuk KPI MNT-01.
 */
#[Fillable([
    'maintenance_machine_id',
    'name',
    'frequency',
    'frequency_days',
    'checklist',
    'pic_name',
    'pic_user_id',
    'estimated_hours',
    'notes',
    'schedule_overrides',
    'is_active',
])]
class MaintenancePmPlan extends Model
{
    public const FREQUENCIES = ['Harian', 'Mingguan', '2 Mingguan', 'Bulanan', 'Triwulan', 'Tahunan'];

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
            'schedule_overrides' => 'array',
            'frequency_days' => 'integer',
            'estimated_hours' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(MaintenanceMachine::class, 'maintenance_machine_id');
    }

    public function picUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(MaintenancePmSchedule::class);
    }

    public function executions(): HasMany
    {
        return $this->hasMany(MaintenancePmExecution::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaintenancePmPlanItem::class)->orderBy('sort_order');
    }

    /**
     * Sinkronkan baris checklist (format string) ke tabel ternormalisasi `maintenance_pm_plan_items`.
     *
     * @param  array<int, string>  $rawLines
     */
    public function syncChecklistItemsFromArray(array $rawLines): void
    {
        if (! Schema::hasTable('maintenance_pm_plan_items')) {
            return;
        }

        $this->items()->delete();
        foreach (array_values($rawLines) as $idx => $raw) {
            $parsed = MaintenancePmPlanItem::parseRawLine((string) $raw);
            if ($parsed['item_name'] === '') {
                continue;
            }
            $this->items()->create([
                'sort_order' => $idx + 1,
                'item_name' => $parsed['item_name'],
                'method' => $parsed['method'],
                'standard' => $parsed['standard'],
                'input_type' => $parsed['input_type'],
                'is_active' => true,
            ]);
        }
    }

    /**
     * Daftar tanggal PM terjadwal dalam rentang bulan tertentu (Senin–Sabtu, kecuali libur nasional).
     *
     * @return array<int, string>
     */
    public function scheduledDates(string $monthStart, string $monthEnd): array
    {
        $holidays = array_flip((array) config('epindo.national_holidays', []));
        $pmStart = Carbon::parse((string) config('epindo.pm_start_date', '2027-01-01'))->startOfDay();
        $pmEnd = Carbon::parse((string) config('epindo.pm_end_date', '2027-12-31'))->endOfDay();
        $dates = [];
        $cursor = Carbon::parse($monthStart)->startOfDay();
        if ($cursor->lt($pmStart)) {
            $cursor = $pmStart->copy();
        }
        $end = Carbon::parse($monthEnd)->endOfDay();
        if ($end->gt($pmEnd)) {
            $end = $pmEnd->copy();
        }
        $step = max(1, $this->frequency_days);

        while ($cursor->lessThanOrEqualTo($end)) {
            $d = $cursor->copy();
            while ($d->lessThanOrEqualTo($end) && ($d->isSunday() || isset($holidays[$d->format('Y-m-d')]))) {
                $d->addDay();
            }
            if ($d->lessThanOrEqualTo($end)) {
                $iso = $d->format('Y-m-d');
                if (! in_array($iso, $dates, true)) {
                    $dates[] = $iso;
                }
            }
            $cursor = $cursor->copy()->addDays($step);
        }

        return $dates;
    }
}
