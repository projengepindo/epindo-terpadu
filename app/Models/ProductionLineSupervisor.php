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
     * Sinkronkan Supervisor (= Kepala Line Produksi = Kepala Line) dari HRD `project_epindo.karyawan_all`.
     * Prioritas jabatan per line: SUPERVISOR -> LEADER -> SENIOR OPERATOR -> OPERATOR (NIK terkecil).
     *
     * @param  \Illuminate\Support\Collection<int, object>|null  $employees
     * @return array<string, array{name: string, nik: string|null, jabatan: string}>
     */
    public static function syncFromHrd($employees = null): array
    {
        if ($employees === null) {
            $employees = DB::connection('epindo_master')
                ->table('karyawan_all')
                ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                ->orderBy('nik')
                ->get(['id', 'nik', 'nama', 'divisi', 'jabatan', 'lane']);
        }

        $lineMap = [
            'PZ6' => ['PZ6'],
            'PZIR' => ['PZIR'],
            'PN1' => ['PN1', 'NIKEL'],
            'PBR' => ['PBR', 'BARREL'],
            'PHC' => ['PHC1', 'PHC'],
            'PEN' => ['PEN'],
        ];

        $rankJabatan = static function (string $jabatan): int {
            $j = strtoupper(trim($jabatan));

            return match (true) {
                str_contains($j, 'SUPERVISOR') => 1,
                str_contains($j, 'SENIOR LEADER') => 2,
                str_contains($j, 'LEADER') => 3,
                str_contains($j, 'SENIOR OPERATOR') => 4,
                default => 5,
            };
        };

        $synced = [];
        foreach ($lineMap as $lineCode => $aliases) {
            $candidates = $employees->filter(function ($e) use ($aliases) {
                $lane = strtoupper(trim((string) ($e->lane ?? '')));

                return in_array($lane, $aliases, true);
            });

            if ($candidates->isEmpty()) {
                continue;
            }

            $best = $candidates->sort(function ($a, $b) use ($rankJabatan) {
                $rc = $rankJabatan((string) ($a->jabatan ?? '')) <=> $rankJabatan((string) ($b->jabatan ?? ''));

                return $rc !== 0 ? $rc : ((int) ($a->nik ?? 999999) <=> (int) ($b->nik ?? 999999));
            })->first();

            $name = trim((string) $best->nama);
            $nik = isset($best->nik) ? (string) $best->nik : null;
            $jabatan = trim((string) ($best->jabatan ?? 'SUPERVISOR'));

            self::updateOrCreate(
                ['line' => $lineCode],
                [
                    'supervisor_name' => $name,
                    'supervisor_nik' => $nik,
                    'is_active' => true,
                    'notes' => "Synced from HRD karyawan_all ({$jabatan} = Kepala Line) ".now()->format('Y-m-d H:i'),
                ]
            );
            cache()->forget("line_supervisor:{$lineCode}");

            $synced[$lineCode] = [
                'name' => $name,
                'nik' => $nik,
                'jabatan' => $jabatan,
            ];
        }

        return $synced;
    }

    /**
     * Sync from HRD karyawan_all (prioritas utama), fallback ke loading_shifts jika HRD offline.
     */
    public static function syncFromLoadingShifts(): int
    {
        try {
            if ((bool) config('epindo_master.enabled', false)) {
                $hrd = self::syncFromHrd();
                if ($hrd !== []) {
                    return count($hrd);
                }
            }
        } catch (\Throwable) {
            // Fallback ke loading_shifts lokal
        }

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
