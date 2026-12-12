<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class ProductionLineSupervisor extends Model
{
    protected $table = 'production_line_supervisors';

    protected $fillable = [
        'line', 'supervisor_name', 'supervisor_user_id',
        'supervisor_email', 'supervisor_nik', 'is_active', 'notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'supervisor_user_id');
    }

    /**
     * Get supervisor name for a line (cached).
     */
    public static function getSupervisor(string $line): ?string
    {
        $line = strtoupper($line);
        return cache()->remember("line_supervisor:{$line}", 3600, function () use ($line) {
            return self::where('line', $line)
                ->where('is_active', true)
                ->value('supervisor_name');
        });
    }

    /**
     * Get full supervisor record for a line.
     */
    public static function getRecord(string $line): ?self
    {
        $line = strtoupper($line);
        return self::where('line', $line)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Sync from loading_shifts leader_name (latest).
     */
    public static function syncFromLoadingShifts(): int
    {
        $shifts = DB::table('loading_shifts')
            ->whereNotNull('leader_name')
            ->where('leader_name', '!=', '')
            ->select('line', 'leader_name', 'shift_date')
            ->orderBy('shift_date', 'desc')
            ->get();

        $updated = 0;
        foreach ($shifts as $s) {
            $line = strtoupper($s->line);
            $names = array_map('trim', explode(',', $s->leader_name));
            $primary = $names[0]; // ambil nama pertama sebagai supervisor utama

            $existing = self::where('line', $line)->first();
            if (! $existing || $existing->supervisor_name !== $primary) {
                self::updateOrCreate(
                    ['line' => $line],
                    [
                        'supervisor_name' => $primary,
                        'is_active' => true,
                        'notes' => 'Auto-synced from loading_shifts ' . now()->format('Y-m-d H:i'),
                    ]
                );
                cache()->forget("line_supervisor:{$line}");
                $updated++;
            }
        }

        return $updated;
    }
}
