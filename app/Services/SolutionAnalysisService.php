<?php

namespace App\Services;

use App\Models\SolutionAnalysisErpMapping;
use App\Models\SolutionAnalysisItem;
use App\Models\SolutionAnalysisSchedule;
use App\Models\SolutionAnalysisSyncLog;
use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Service jadwal, standar, dan sinkronisasi analisa larutan (FES-PLB-0-002).
 *
 * Sumber standar & hasil: database `project_epindo` (read-only).
 *  - Master standar : `analisa_dan_proses` (+ nama proses `proses_chemical`).
 *  - Hasil lab      : `hasil_analisa` + `item_hasil_analisa`.
 *  - Checksheet     : `checksheet_ph`, `monitor_temperatures`, `checksheet_ampere`
 *                     (kolom `id_analisa_proses` = `analisa_dan_proses.id`).
 *
 * Sinkronisasi standar memetakan setiap check point Excel ke satu atau beberapa
 * baris `analisa_dan_proses` sehingga min/max/satuan sama dengan checksheet.
 */
class SolutionAnalysisService
{
    /** Pemetaan kode line internal -> alias line pada database ERP. */
    private const LINE_ALIASES = [
        'PZ6' => ['PZ6'],
        'PZIR' => ['PZIR'],
        'PN1' => ['PN1', 'NIKEL'],
        'PBR' => ['PBR', 'BARREL'],
        'PHC' => ['PHC', 'PHC1'],
        'PEN' => ['PEN'],
    ];

    /**
     * Pemetaan nama proses jadwal (Excel) -> nama proses pada `proses_chemical`.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const PROCESS_MAP = [
        'PBR' => [
            'predegreasing' => ['Pre Degreasing'],
            'degreasing' => ['Degreasing'],
            'pickling' => ['Pickling'],
            'elektrodegreasing' => ['Elektro Degreasing'],
            'zincplating' => ['Zinc Plating'],
            'activationautomanual' => ['Activasi'],
            'bluetrivalent' => ['Cr Blue3+'],
            'yellowtrivalent' => ['Cr Yellow3+'],
            'blacktrivalent' => ['Cr Black3+'],
            'sealingblack' => ['Sealer Black'],
        ],
        'PEN' => [
            'predegreasing' => ['Pre Degreasing'],
            'degreasing1' => ['Degreasing 1'],
            'degreasing2' => ['Degreasing 2'],
            'degreasing3' => ['Degreasing 3'],
            'polishing' => ['Pickling 1'],
            'anodicdegreasing' => ['Elektro Degreasing'],
            'pickling' => ['Pickling 2'],
            'activation' => ['Activasi'],
            'enplating1nimuden' => ['Plating Nimuden'],
            'enplating2' => ['Plating Indokem'],
            'strippingjig' => ['Striping'],
            // Passivation (Ni2+ / HNO3) memakai larutan yang sama dengan tanki striping jig.
            'passivation' => ['Striping'],
        ],
        'PHC' => [
            'striping' => ['Stripping'],
            'pickling3' => ['Pickling 3'],
            'degreasing6' => ['Degreasing 6'],
            'degreasing1' => ['Degreasing 1'],
            'pickling1' => ['Pickling 1'],
            'pickling2' => ['Pickling 2'],
            'degreasing2' => ['Degreasing 2'],
            'degreasing3' => ['Degreasing 3'],
            'degreasing4' => ['Degreasing 4'],
            'degreasing5' => ['Degreasing 5'],
            'hotanodic' => ['Hot Anodic'],
            'etching' => ['Etching'],
            'hardchrome' => ['Plating'],
        ],
        'PN1' => [
            'stripingjig' => ['Stripping jig'],
            'degreasing' => ['Degresing'],
            'anodic1' => ['Anodic 1'],
            'cathodic' => ['Cathodic'],
            'anodic2' => ['Anodic 2'],
            'activation' => ['Activasi'],
            'semibrightnickel' => ['Semi Bright'],
            'brightnickel' => ['Bright Nickel'],
            'chrome' => ['Chrome'],
        ],
        'PZ6' => [
            'degreasing' => ['Degresing'],
            'anodic1' => ['Anodic 1'],
            'pickling1' => ['Pickling 1'],
            'pickling2' => ['Pickling 2'],
            'cathodicanodic2' => ['Cathodic (Anodic 2)'],
            'neutral' => ['Neutral HCL', 'Neutral NaOH'],
            'zincplating' => ['Plating'],
            'activation' => ['Activation'],
            'bluetrivalent' => ['Blue Chromating'],
            'yellowtrivalent' => ['Yellow Chromating'],
            'blacktrivalent' => ['Black Chromating'],
            'sealingblack' => ['Sealer Black'],
        ],
        'PZIR' => [
            'degreasing' => ['Degreasing'],
            'pickling' => ['Pickling'],
            'elektrodegreasing' => ['Elektro Degreasing'],
            'neutral' => ['Neutral HCL', 'Neutral NaOH'],
            'zincplatingalkali' => ['Plating Zinc Alkaline'],
            'zincplatingiron' => ['Plating Zinc Iron'],
            'bluechromate' => ['Cr Blue3+'],
            'yellowchromate' => ['Cr Yellow3+'],
            'blackchromate1' => ['Cr Black3+ Iron'],
            'blackchromate2' => ['Cr Black3+ Alkaline'],
            // Check point gabungan Fe2+ untuk semua tabung chromate.
            'chromateall' => ['Cr Blue3+', 'Cr Yellow3+', 'Cr Black3+ Iron', 'Cr Black3+ Alkaline'],
            'sealingblack1' => ['Sealer Black 1'],
            'sealingblack2' => ['Sealer Black 2'],
        ],
    ];

    /**
     * Grup sinonim bahan kimia antara check point Excel dan `analisa_dan_proses.chemical`.
     *
     * @var list<list<string>>
     */
    private const CHEM_GROUPS = [
        ['zn', 'zinc', 'zincmetal', 'zincanode', 'zinc2', 'zn2', 'zincmetalsirkulasi', 'zinccontent', 'zinccontentsirkulasi'],
        ['naoh', 'causticsoda', 'causticsodanaoh'],
        ['hcl', 'hydrochloricacid', 'hydrochloricacidhcl'],
        ['h2so4', 'sulfuricacid', 'asamsulphate', 'asamsulphatesl'],
        ['hno3', 'nitricacid'],
        ['ni', 'ni2', 'nickel', 'nickelcontent', 'nickelmetal'],
        ['niso4', 'nickelsulphate'],
        ['nicl2', 'nickelchloride'],
        ['h3bo3', 'boricacid'],
        ['cro3', 'chromicacid', 'chromicacidelementis', 'chromicacidelementisturki'],
        ['cr3', 'chrometrivalent'],
        ['cr6', 'chromicacid', 'chromicacidelementis', 'chromicacidelementisturki'],
        ['fe2', 'ironcontent', 'iron'],
        ['oilcontent', 'kadarminyak', 'oil'],
        ['s102', 'atpreps102', 'atprep'],
        ['e202', 'atprepe202'],
        ['e201', 'atprepe201'],
        ['u291', 'uniclean291'],
        ['u157', 'uniclean157', 'u157'],
        ['u501', 'uniclean501', 'uniclean501part1', 'uniclean501part2'],
        ['ds13', 'dipsolds13a', 'dipsolds13'],
        ['as30', 'unicleanas30'],
        ['v3', 'dipsolv3'],
        ['atstripe24', 'atstripracke24'],
        ['postdip195', 'postdip195', 'postdip200', 'postdip'],
        ['dipsolztb118', 'dipsolztb118', 'dipsolztb'],
    ];

    /** Tabel checksheet tambahan: [tabel, kolom nilai, kata kunci check point]. */
    private const CHECKSHEET_SOURCES = [
        ['table' => 'checksheet_ph', 'value_column' => 'pH', 'keywords' => ['ph']],
        ['table' => 'monitor_temperatures', 'value_column' => 'temperature', 'keywords' => ['temperature', 'suhu', 'temp']],
        ['table' => 'checksheet_ampere', 'value_column' => 'ampere', 'keywords' => ['ampere', 'arus', 'amp']],
    ];

    public function __construct(private readonly QaScheduleService $qaScheduleService)
    {
    }

    /**
     * Apakah koneksi database ERP project_epindo dapat dibaca.
     */
    public function erpAvailable(): bool
    {
        try {
            DB::connection('epindo_master')->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Sinkronkan standar (min/max/satuan/parameter) dari `analisa_dan_proses`.
     *
     * @return array{matched:int, unmatched:int, parameters:int, lines:array<string,int>}
     */
    public function syncStandardsFromErp(): array
    {
        $summary = ['matched' => 0, 'unmatched' => 0, 'parameters' => 0, 'lines' => []];

        if (! $this->erpAvailable()) {
            return $summary;
        }

        $connection = DB::connection('epindo_master');

        $rows = $connection->table('analisa_dan_proses as a')
            ->leftJoin('proses_chemical as p', 'p.id', '=', 'a.id_proses')
            ->select([
                'a.id', 'a.line', 'a.frekuensi', 'a.chemical', 'a.satuan',
                'a.std_min', 'a.std_median', 'a.std_max', 'a.jenis', 'a.aktif',
                'p.nama_proses',
            ])
            ->where('a.aktif', 1)
            ->orderBy('a.id')
            ->get()
            ->groupBy('line');

        $schedules = SolutionAnalysisSchedule::query()->where('is_active', true)->get();

        foreach ($schedules as $schedule) {
            $lineRows = collect();

            foreach (self::LINE_ALIASES[$schedule->line_code] ?? [$schedule->line_code] as $alias) {
                $lineRows = $lineRows->merge($rows->get($alias) ?? collect());
            }

            if ($lineRows->isEmpty()) {
                $summary['unmatched']++;

                continue;
            }

            $selected = $this->selectStandardRows($schedule, $lineRows);

            if ($selected->isEmpty()) {
                $summary['unmatched']++;

                continue;
            }

            $parameters = $selected->map(fn ($row) => [
                'analisa_id' => (int) $row->id,
                'chemical' => (string) $row->chemical,
                'min' => is_numeric($row->std_min) ? (float) $row->std_min : null,
                'max' => is_numeric($row->std_max) && (float) $row->std_max > 0 ? (float) $row->std_max : null,
                'unit' => (string) ($row->satuan ?: ''),
            ])->values()->all();

            $primary = $parameters[0];

            $schedule->forceFill([
                'standard_parameters' => $parameters,
                'min_value' => $primary['min'],
                'max_value' => $primary['max'],
                'unit' => $primary['unit'] ?: $schedule->unit,
                'method' => (string) ($selected->first()->frekuensi ?: $schedule->method),
                'standard_ref' => 'ERP#'.$primary['analisa_id'],
            ])->save();

            // Simpan pemetaan eksplisit ke tabel mapping.
            // Bersihkan dulu mapping bahan kimia lama yang tidak lagi dipakai
            // agar tidak menyisakan standar berlebih dari sinkronisasi sebelumnya.
            $chemicals = $selected->map(fn ($row) => (string) $row->chemical)->all();

            SolutionAnalysisErpMapping::query()
                ->where('solution_analysis_schedule_id', $schedule->id)
                ->where('erp_table', 'item_hasil_analisa')
                ->whereNotIn('erp_column', $chemicals)
                ->delete();

            foreach ($selected as $index => $row) {
                SolutionAnalysisErpMapping::updateOrCreate(
                    [
                        'solution_analysis_schedule_id' => $schedule->id,
                        'erp_table' => 'item_hasil_analisa',
                        'erp_column' => (string) $row->chemical,
                    ],
                    [
                        'erp_line_code' => $schedule->line_code,
                        'transform_type' => 'direct',
                        'transform_expression' => 'analisa_id='.$row->id,
                        'is_primary' => $index === 0,
                        'notes' => 'Standar checksheet: '.$this->formatStandard($row),
                    ]
                );
            }

            $summary['matched']++;
            $summary['parameters'] += count($parameters);
            $summary['lines'][$schedule->line_code] = ($summary['lines'][$schedule->line_code] ?? 0) + 1;
        }

        return $summary;
    }

    /**
     * Generate item analisa untuk satu tanggal.
     *
     * Jumlah item mengikuti jumlah parameter standar hasil sinkronisasi
     * checksheet; bila belum ada, memakai kode frekuensi Excel (O/OO/...).
     *
     * @return int Jumlah item baru yang dibuat
     */
    public function generateDaily(?Carbon $date = null): int
    {
        $date = ($date ?? today())->copy()->startOfDay();

        if (! $this->qaScheduleService->isWorkingDay($date)) {
            return 0;
        }

        $dayCode = $date->format('D');
        $schedules = SolutionAnalysisSchedule::query()
            ->where('is_active', true)
            ->get();

        $created = 0;

        foreach ($schedules as $schedule) {
            $created += $this->ensureItemsForDate($schedule, $date, $dayCode);
        }

        return $created;
    }

    /**
     * Generate item untuk rentang tanggal (inklusif).
     */
    public function generateRange(Carbon $from, Carbon $to): int
    {
        $created = 0;
        $cursor = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $created += $this->generateDaily($cursor);
            $cursor->addDay();
        }

        return $created;
    }

    /**
     * Pastikan item tanggal tersebut tersedia dan sudah membawa parameter ERP.
     */
    public function ensureItemsForDate(SolutionAnalysisSchedule $schedule, Carbon $date, ?string $dayCode = null): int
    {
        $dayCode = $dayCode ?? $date->format('D');
        $parameters = collect($schedule->standard_parameters ?? []);
        $scheduledCount = $schedule->testCountOn($dayCode);

        // Hanya generate pada hari yang memang dijadwalkan menurut Excel.
        if ($scheduledCount < 1) {
            return 0;
        }

        // Satu item per parameter standar checksheet; bila standar belum tersedia
        // (mis. Hullcell/manual), pakai jumlah dari kode O/OO/OOO.
        // Jumlah item minimal mengikuti kode O (mis. CrO3 2x/hari) dan diulang
        // secara siklik bila parameter lebih sedikit.
        $count = $parameters->isNotEmpty()
            ? max($scheduledCount, $parameters->count())
            : $scheduledCount;

        $created = 0;

        for ($index = 0; $index < $count; $index++) {
            $shift = $count === 1 ? 'Harian' : 'Tes '.($index + 1);
            $parameter = $parameters->isEmpty()
                ? null
                : $parameters->get($index % $parameters->count());

            $item = SolutionAnalysisItem::query()
                ->where('solution_analysis_schedule_id', $schedule->id)
                ->whereDate('test_date', $date->toDateString())
                ->where('shift', $shift)
                ->first();

            if ($item) {
                // Sinkronkan parameter item lama agar sesuai standar checksheet terbaru.
                if ($parameter && (
                    (int) $item->erp_analisa_id !== (int) ($parameter['analisa_id'] ?? 0)
                    || (string) $item->parameter !== (string) ($parameter['chemical'] ?? '')
                )) {
                    $item->update([
                        'parameter' => $parameter['chemical'] ?? null,
                        'erp_analisa_id' => $parameter['analisa_id'] ?? null,
                    ]);
                }

                continue;
            }

            SolutionAnalysisItem::create([
                'solution_analysis_schedule_id' => $schedule->id,
                'test_date' => $date->toDateString(),
                'shift' => $shift,
                'parameter' => $parameter['chemical'] ?? null,
                'erp_analisa_id' => $parameter['analisa_id'] ?? null,
                'status' => 'pending',
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Hitung verdict berdasarkan batas min/max.
     */
    public function computeVerdict(?float $value, ?float $min, ?float $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $hasMax = $max !== null && $max > 0;

        if ($min === null && ! $hasMax) {
            return null;
        }

        if (($min !== null && $value < $min) || ($hasMax && $value > $max)) {
            return 'fail';
        }

        if ($min !== null && $hasMax && $max > $min) {
            $margin = ($max - $min) * 0.05;

            if ($value <= $min + $margin || $value >= $max - $margin) {
                return 'warning';
            }
        }

        return 'pass';
    }

    /**
     * Simpan hasil pengukuran manual pada satu item.
     */
    public function saveResult(SolutionAnalysisItem $item, array $data, ?int $userId = null): SolutionAnalysisItem
    {
        $schedule = $item->schedule;

        $min = $this->standardForItem($item, 'min') ?? ($schedule?->min_value !== null ? (float) $schedule->min_value : null);
        $max = $this->standardForItem($item, 'max') ?? ($schedule?->max_value !== null ? (float) $schedule->max_value : null);

        $value = isset($data['actual_value']) && $data['actual_value'] !== ''
            ? (float) $data['actual_value']
            : null;

        $item->fill([
            'status' => 'done',
            'actual_value' => $value,
            'verdict' => $this->computeVerdict($value, $min, $max),
            'notes' => $data['notes'] ?? $item->notes,
            'executed_at' => now(),
            'executed_by' => $userId,
        ])->save();

        return $item;
    }

    public function skip(SolutionAnalysisItem $item, ?string $reason = null): SolutionAnalysisItem
    {
        $item->update([
            'status' => 'skipped',
            'notes' => $reason ?: $item->notes,
        ]);

        return $item;
    }

    /**
     * Sinkronisasi hasil lab dari `hasil_analisa` + `item_hasil_analisa`.
     *
     * @return array{read:int, synced:int, failed:int, lines:array<string,int>}
     */
    public function syncFromLab(?Carbon $date = null): array
    {
        $date = ($date ?? today())->copy()->startOfDay();
        $summary = ['read' => 0, 'synced' => 0, 'failed' => 0, 'lines' => []];

        if (! $this->erpAvailable()) {
            $this->writeLog(null, 'item_hasil_analisa', 'ALL', $date, 'failed', 0, 0, 0, [
                'reason' => 'Koneksi database ERP project_epindo tidak tersedia.',
            ]);

            return $summary;
        }

        $connection = DB::connection('epindo_master');

        foreach (self::LINE_ALIASES as $lineCode => $aliases) {
            $schedules = SolutionAnalysisSchedule::query()
                ->where('line_code', $lineCode)
                ->where('is_active', true)
                ->get();

            if ($schedules->isEmpty()) {
                continue;
            }

            try {
                $sessionIds = $connection->table('hasil_analisa')
                    ->whereIn(DB::raw('UPPER(line)'), $aliases)
                    ->whereDate('tgl', $date->toDateString())
                    ->pluck('id');

                if ($sessionIds->isEmpty()) {
                    continue;
                }

                $rows = $connection->table('item_hasil_analisa')
                    ->whereIn('id_hasil_analisa', $sessionIds)
                    ->get(['id', 'id_analisa', 'id_proses', 'chemical', 'satuan', 'std_min', 'std_max', 'hasil_analisa'])
                    ->map(fn ($row) => [
                        'analisa_id' => $row->id_analisa !== null ? (int) $row->id_analisa : null,
                        'chemical' => (string) $row->chemical,
                        'value' => is_numeric($row->hasil_analisa) ? (float) $row->hasil_analisa : null,
                        'min' => is_numeric($row->std_min) ? (float) $row->std_min : null,
                        'max' => is_numeric($row->std_max) && (float) $row->std_max > 0 ? (float) $row->std_max : null,
                        'unit' => (string) ($row->satuan ?: ''),
                    ])
                    ->filter(fn ($row) => $row['value'] !== null)
                    ->values();

                $summary['read'] += $rows->count();

                foreach ($schedules as $schedule) {
                    $this->ensureItemsForDate($schedule, $date);
                    $summary['synced'] += $this->applyRows($schedule, $date, $rows);
                }

                $summary['lines'][$lineCode] = $rows->count();

                $this->writeLog(null, 'item_hasil_analisa', $lineCode, $date, 'success', $rows->count(), $rows->count(), 0, null);
            } catch (Throwable $e) {
                $summary['failed']++;
                Log::warning("SolutionAnalysis: sync lab {$lineCode} gagal: {$e->getMessage()}");
                $this->writeLog(null, 'item_hasil_analisa', $lineCode, $date, 'failed', 0, 0, 0, [
                    'reason' => $e->getMessage(),
                ]);
            }
        }

        return $summary;
    }

    /**
     * Sinkronisasi hasil dari checksheet pH / suhu / ampere.
     *
     * @return array{read:int, synced:int, failed:int}
     */
    public function syncFromChecksheets(?Carbon $date = null): array
    {
        $date = ($date ?? today())->copy()->startOfDay();
        $summary = ['read' => 0, 'synced' => 0, 'failed' => 0];

        if (! $this->erpAvailable()) {
            return $summary;
        }

        $connection = DB::connection('epindo_master');

        foreach (self::CHECKSHEET_SOURCES as $source) {
            foreach (self::LINE_ALIASES as $lineCode => $aliases) {
                $schedules = SolutionAnalysisSchedule::query()
                    ->where('line_code', $lineCode)
                    ->where('is_active', true)
                    ->get()
                    ->filter(fn (SolutionAnalysisSchedule $schedule) => $this->matchesKeyword(
                        (string) $schedule->check_point,
                        $source['keywords']
                    ));

                if ($schedules->isEmpty()) {
                    continue;
                }

                try {
                    $rows = $connection->table($source['table'].' as t')
                        ->leftJoin('analisa_dan_proses as a', 'a.id', '=', 't.id_analisa_proses')
                        ->whereIn(DB::raw('UPPER(t.line)'), $aliases)
                        ->whereDate('t.shift', $date->toDateString())
                        ->whereNull('t.deleted_at')
                        ->get([
                            DB::raw('t.'.$source['value_column'].' as nilai'),
                            't.std_min',
                            't.std_max',
                            't.id_analisa_proses',
                            'a.chemical',
                        ])
                        ->map(fn ($row) => [
                            'analisa_id' => $row->id_analisa_proses !== null ? (int) $row->id_analisa_proses : null,
                            'chemical' => (string) ($row->chemical ?: ''),
                            'value' => is_numeric($row->nilai) ? (float) $row->nilai : null,
                            'min' => is_numeric($row->std_min) ? (float) $row->std_min : null,
                            'max' => is_numeric($row->std_max) && (float) $row->std_max > 0 ? (float) $row->std_max : null,
                            'unit' => '',
                        ])
                        ->filter(fn ($row) => $row['value'] !== null)
                        ->values();

                    $summary['read'] += $rows->count();

                    foreach ($schedules as $schedule) {
                        $this->ensureItemsForDate($schedule, $date);
                        $summary['synced'] += $this->applyRows($schedule, $date, $rows);
                    }

                    $this->writeLog(null, $source['table'], $lineCode, $date, 'success', $rows->count(), $rows->count(), 0, null);
                } catch (Throwable $e) {
                    $summary['failed']++;
                    Log::warning("SolutionAnalysis: sync {$source['table']} {$lineCode} gagal: {$e->getMessage()}");
                    $this->writeLog(null, $source['table'], $lineCode, $date, 'failed', 0, 0, 0, [
                        'reason' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $summary;
    }

    /**
     * Sinkronisasi seluruh sumber ERP untuk satu tanggal.
     *
     * @return array{lab:array, checksheet:array}
     */
    public function syncAll(?Carbon $date = null): array
    {
        return [
            'lab' => $this->syncFromLab($date),
            'checksheet' => $this->syncFromChecksheets($date),
        ];
    }

    /**
     * Terapkan baris ERP ke item pending pada tanggal tertentu.
     *
     * Prioritas: `erp_analisa_id` (hasil sinkronisasi checksheet) -> nama chemical.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function applyRows(SolutionAnalysisSchedule $schedule, Carbon $date, Collection $rows): int
    {
        if ($rows->isEmpty()) {
            return 0;
        }

        $items = $schedule->items()
            ->whereDate('test_date', $date->toDateString())
            ->whereIn('status', ['pending', 'overdue'])
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            return 0;
        }

        $updated = 0;

        foreach ($items as $item) {
            $row = null;

            if ($item->erp_analisa_id !== null) {
                $row = $rows->firstWhere('analisa_id', (int) $item->erp_analisa_id);
            }

            if (! $row && $item->parameter) {
                $row = $rows->first(fn (array $r) => $this->chemicalMatches((string) $r['chemical'], (string) $item->parameter) > 0);
            }

            if (! $row) {
                $row = $rows->first(fn (array $r) => $this->chemicalMatches((string) $r['chemical'], (string) $schedule->check_point) > 0);
            }

            if (! $row) {
                continue;
            }

            $min = $row['min'] ?? $this->standardForItem($item, 'min') ?? $schedule->min_value;
            $max = $row['max'] ?? $this->standardForItem($item, 'max') ?? $schedule->max_value;

            $item->update([
                'status' => 'done',
                'actual_value' => $row['value'],
                'verdict' => $this->computeVerdict(
                    (float) $row['value'],
                    $min !== null ? (float) $min : null,
                    $max !== null ? (float) $max : null
                ),
                'notes' => trim(($item->notes ? $item->notes."\n" : '').'Sinkron ERP: '.$row['chemical'].' (analisa#'.$row['analisa_id'].')'),
                'executed_at' => now(),
            ]);

            $updated++;
        }

        return $updated;
    }

    /**
     * Pilih baris `analisa_dan_proses` yang menjadi standar check point.
     *
     * @param  Collection<int, object>  $lineRows
     * @return Collection<int, object>
     */
    private function selectStandardRows(SolutionAnalysisSchedule $schedule, Collection $lineRows): Collection
    {
        $checkPoint = (string) $schedule->check_point;

        // Check point manual / visual tidak memiliki standar numerik.
        if ($this->isManualCheckPoint($checkPoint)) {
            return collect();
        }

        $processKey = $this->normalize((string) $schedule->process_name);
        $processTargets = self::PROCESS_MAP[$schedule->line_code][$processKey] ?? null;

        if ($processTargets === null) {
            // Fallback fuzzy untuk proses yang tidak dipetakan.
            $processRows = $lineRows->filter(fn ($row) => $this->processMatches($schedule->process_name, (string) $row->nama_proses));
        } else {
            $targets = array_map(fn ($v) => $this->normalize($v), $processTargets);
            $processRows = $lineRows->filter(fn ($row) => in_array($this->normalize((string) $row->nama_proses), $targets, true));
        }

        if ($processRows->isEmpty()) {
            return collect();
        }

        $processRows = $processRows
            ->reject(fn ($row) => $this->isUnrequestedVariant($schedule, (string) $row->chemical))
            ->values();

        if ($processRows->isEmpty()) {
            return collect();
        }

        $selected = collect();
        $usedIds = [];
        $unmatched = [];

        // Pass 1: satu baris terbaik per bahan kimia pada check point.
        // Bila proses menaungi beberapa tabung (mis. "Chromate All"), ambil satu
        // baris terbaik per tabung.
        foreach ($this->checkPointTokens($checkPoint) as $token) {
            $matches = $processRows
                ->reject(fn ($row) => in_array((int) $row->id, $usedIds, true))
                ->map(fn ($row) => [
                    'row' => $row,
                    'score' => $this->chemicalMatches((string) $row->chemical, $token),
                ])
                ->filter(fn (array $match) => $match['score'] > 0)
                ->sortBy([['score', 'desc'], ['row.id', 'asc']])
                ->values();

            if ($matches->isEmpty()) {
                $unmatched[] = $token;

                continue;
            }

            foreach ($matches->groupBy(fn ($match) => $this->normalize((string) $match['row']->nama_proses)) as $group) {
                $row = $group->first()['row'];

                if (in_array((int) $row->id, $usedIds, true)) {
                    continue;
                }

                $selected->push($row);
                $usedIds[] = (int) $row->id;
            }
        }

        // Pass 2: token tanpa padanan persis diisi baris numerik tersisa.
        foreach ($unmatched as $token) {
            $fallback = $processRows
                ->reject(fn ($row) => in_array((int) $row->id, $usedIds, true))
                ->filter(fn ($row) => $this->hasNumericStandard($row) && ! $this->isUnrequestedFallback($row, $token))
                ->sortBy('id')
                ->first();

            if ($fallback) {
                $selected->push($fallback);
                $usedIds[] = (int) $fallback->id;
            }
        }

        // Jika tidak ada token yang cocok sama sekali, ambil baris numerik pertama.
        if ($selected->isEmpty()) {
            $fallback = $processRows
                ->filter(fn ($row) => $this->hasNumericStandard($row) && ! $this->isUnrequestedFallback($row, $this->normalize($checkPoint)))
                ->sortBy('id')
                ->first();

            if ($fallback) {
                $selected->push($fallback);
            }
        }

        return $selected->values();
    }

    /**
     * Pecah check point menjadi token bahan kimia (mis. "Zn2+ / NaOH" -> [zn2, naoh]).
     *
     * @return list<string>
     */
    private function checkPointTokens(string $checkPoint): array
    {
        $parts = preg_split('/[\/,&+]|\s+dan\s+/i', $checkPoint) ?: [$checkPoint];
        $tokens = [];

        foreach ($parts as $part) {
            $token = $this->normalize($part);

            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        if ($tokens === []) {
            $tokens[] = $this->normalize($checkPoint);
        }

        return array_values(array_unique(array_filter($tokens)));
    }

    /**
     * Apakah baris ERP punya batas standar numerik.
     */
    private function hasNumericStandard(object $row): bool
    {
        $min = is_numeric($row->std_min) ? (float) $row->std_min : null;
        $max = is_numeric($row->std_max) && (float) $row->std_max > 0 ? (float) $row->std_max : null;

        return $min !== null || $max !== null;
    }

    /**
     * Buang varian seperti "Zinc Content Sirkulasi" / "Ratio" yang tidak diminta check point.
     */
    private function isUnrequestedVariant(SolutionAnalysisSchedule $schedule, string $chemical): bool
    {
        $c = $this->normalize($chemical);
        $checkPoint = $this->normalize((string) $schedule->check_point);

        if (str_contains($c, 'sirkulasi') && ! str_contains($checkPoint, 'sirkulasi')) {
            return true;
        }

        if (in_array($c, ['ratio', 'rasio'], true)) {
            return true;
        }

        return false;
    }

    /**
     * Hindari fallback mengambil pH / Fe2+ yang tidak diminta token.
     */
    private function isUnrequestedFallback(object $row, string $token): bool
    {
        $chemical = $this->normalize((string) $row->chemical);
        $token = $this->normalize($token);

        if ($chemical === 'ph' && ! str_contains($token, 'ph')) {
            return true;
        }

        if (in_array($chemical, ['fe2', 'ironcontent'], true) && ! str_contains($token, 'fe2')) {
            return true;
        }

        return false;
    }

    /**
     * Skor kecocokan chemical ERP dengan check point jadwal.
     */
    private function chemicalMatches(string $chemical, string $checkPoint): int
    {
        $chemical = $this->normalize($chemical);
        $checkPoint = $this->normalize($checkPoint);

        if ($chemical === '' || $checkPoint === '') {
            return 0;
        }

        $tokens = $this->tokens($checkPoint);

        foreach ($tokens as $token) {
            if ($token === $chemical) {
                return 12;
            }

            foreach (self::CHEM_GROUPS as $group) {
                if (in_array($token, $group, true) && in_array($chemical, $group, true)) {
                    return 10;
                }

                // Varian angka: ni vs ni2, cr vs cr3, dst.
                foreach ($group as $base) {
                    if (strlen($base) < 2) {
                        continue;
                    }

                    if (str_starts_with($token, $base) && str_starts_with($chemical, $base)) {
                        $tokenSuffix = substr($token, strlen($base));
                        $chemSuffix = substr($chemical, strlen($base));

                        if (preg_match('/^\d*$/', $tokenSuffix) && preg_match('/^\d*$/', $chemSuffix)) {
                            return 8;
                        }
                    }
                }
            }

            if (strlen($chemical) >= 3 && str_contains($checkPoint, $chemical)) {
                return 5;
            }
        }

        return 0;
    }

    /**
     * @return list<string>
     */
    private function tokens(string $value): array
    {
        $normalized = $this->normalize($value);
        $parts = preg_split('/[\/,&]|\s+dan\s+/i', $value) ?: [];
        $tokens = [$normalized];

        foreach ($parts as $part) {
            $token = $this->normalize($part);

            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        return array_values(array_unique(array_filter($tokens)));
    }

    private function normalize(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', strtolower($value));
    }

    private function processMatches(string $scheduleProcess, string $erpProcess): bool
    {
        $a = $this->normalize($scheduleProcess);
        $b = $this->normalize($erpProcess);

        if ($a === '' || $b === '') {
            return false;
        }

        return $a === $b || str_contains($a, $b) || str_contains($b, $a);
    }

    private function isManualCheckPoint(string $checkPoint): bool
    {
        $normalized = strtolower($checkPoint);

        foreach (['hullcell', 'catatan', 'visual', 'bau', 'warna'] as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function formatStandard(object $row): string
    {
        $unit = (string) ($row->satuan ?: '');
        $min = $row->std_min ?? '-';
        $max = $row->std_max ?? '-';

        return trim("{$row->chemical}: {$min} - {$max} {$unit}");
    }

    /**
     * Ambil standar parameter item (min/max) dari `standard_parameters`.
     */
    private function standardForItem(SolutionAnalysisItem $item, string $key): ?float
    {
        $parameters = $item->schedule?->standard_parameters ?? [];

        foreach ($parameters as $parameter) {
            if ((int) ($parameter['analisa_id'] ?? 0) === (int) $item->erp_analisa_id) {
                $value = $parameter[$key] ?? null;

                return is_numeric($value) ? (float) $value : null;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function matchesKeyword(string $value, array $keywords): bool
    {
        $normalized = $this->normalize($value);

        foreach ($keywords as $keyword) {
            if ($keyword !== '' && str_contains($normalized, $this->normalize($keyword))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $errorDetails
     */
    private function writeLog(
        ?int $scheduleId,
        string $table,
        string $lineCode,
        Carbon $date,
        string $status,
        int $read,
        int $synced,
        int $failed,
        ?array $errorDetails
    ): void {
        try {
            SolutionAnalysisSyncLog::create([
                'solution_analysis_schedule_id' => $scheduleId,
                'erp_table' => $table,
                'erp_line_code' => $lineCode,
                'data_date' => $date->toDateString(),
                'status' => $status,
                'records_read' => $read,
                'records_synced' => $synced,
                'records_failed' => $failed,
                'error_details' => $errorDetails,
                'synced_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning("SolutionAnalysis: gagal menulis sync log: {$e->getMessage()}");
        }
    }
}
