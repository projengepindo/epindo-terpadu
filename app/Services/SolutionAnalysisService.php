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
    public const LINE_ALIASES = [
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
            ->groupBy(fn ($r) => strtoupper(trim((string) $r->line)));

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
     * Sinkronisasi massal seluruh hasil analisa laboratorium & checksheet ERP untuk satu tahun penuh.
     *
     * @param  array{line?:string|null, sync_standards?:bool, force?:bool, refresh_synced?:bool, progress?:callable|null}  $options
     * @return array<string, mixed>
     */
    public function syncYear(int $year, array $options = []): array
    {
        $from = Carbon::create($year, 1, 1)->startOfDay();
        $to = Carbon::create($year, 12, 31)->startOfDay();

        return $this->syncRange($from, $to, $options);
    }

    /**
     * Sinkronisasi massal (batch query) hasil analisa lab (`hasil_analisa` + `item_hasil_analisa`)
     * dan checksheet (`checksheet_ph`, `monitor_temperatures`, `checksheet_ampere`) dari ERP
     * `project_epindo` untuk rentang tanggal tertentu.
     *
     * Mengambil data ERP per rentang (bukan query per hari) serta membungkus penulisan lokal
     * per bulan dalam transaksi DB agar sinkronisasi 1 tahun penuh selesai dalam hitungan detik.
     *
     * @param  array{line?:string|null, sync_standards?:bool, force?:bool, refresh_synced?:bool, progress?:callable|null}  $options
     * @return array<string, mixed>
     */
    public function syncRange(Carbon $from, Carbon $to, array $options = []): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        $lineFilter = ! empty($options['line']) ? strtoupper(trim((string) $options['line'])) : null;
        $syncStandards = (bool) ($options['sync_standards'] ?? true);
        $force = (bool) ($options['force'] ?? false);
        $refreshSynced = (bool) ($options['refresh_synced'] ?? true);
        $progress = isset($options['progress']) && is_callable($options['progress']) ? $options['progress'] : null;

        $summary = [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'erp_available' => false,
            'standards' => ['matched' => 0, 'unmatched' => 0, 'parameters' => 0, 'lines' => []],
            'dates_processed' => 0,
            'lab_read' => 0,
            'lab_created' => 0,
            'lab_synced' => 0,
            'lab_updated' => 0,
            'lab_skipped_locked' => 0,
            'lab_skipped_manual' => 0,
            'checksheet_read' => 0,
            'checksheet_synced' => 0,
            'by_line' => [],
            'by_month' => [],
            'failed' => 0,
            'error' => null,
        ];

        if (! $this->erpAvailable()) {
            $summary['error'] = 'Koneksi database ERP project_epindo tidak tersedia.';
            $this->writeLog(null, 'item_hasil_analisa', $lineFilter ?: 'ALL', $to, 'failed', 0, 0, 1, [
                'reason' => $summary['error'],
                'range' => "{$summary['from']}..{$summary['to']}",
            ]);

            return $summary;
        }

        $summary['erp_available'] = true;

        if ($syncStandards) {
            $summary['standards'] = $this->syncStandardsFromErp();
        }

        // Peta alias ERP -> kode line internal (PHC1 -> PHC, NIKEL -> PN1, BARREL -> PBR, dst.)
        $aliasToLine = [];
        $allowedAliases = [];
        foreach (self::LINE_ALIASES as $internalLine => $aliases) {
            if ($lineFilter && $internalLine !== $lineFilter) {
                continue;
            }
            $summary['by_line'][$internalLine] = [
                'lab_read' => 0,
                'lab_synced' => 0,
                'lab_created' => 0,
                'checksheet_read' => 0,
                'checksheet_synced' => 0,
            ];
            foreach ($aliases as $alias) {
                $upper = strtoupper($alias);
                $aliasToLine[$upper] = $internalLine;
                $allowedAliases[] = $upper;
            }
        }

        if ($allowedAliases === []) {
            return $summary;
        }

        $schedulesQuery = SolutionAnalysisSchedule::query()
            ->where('is_active', true)
            ->when($lineFilter, fn ($q) => $q->where('line_code', $lineFilter))
            ->orderBy('sort_order')
            ->orderBy('id');

        $allSchedules = $schedulesQuery->get();
        if ($allSchedules->isEmpty()) {
            return $summary;
        }

        $schedulesByLine = $allSchedules->groupBy('line_code');

        // Indeks cepat: analisa_id -> daftar [schedule, parameter_def]
        $schedulesByAnalisaId = [];
        foreach ($allSchedules as $sched) {
            foreach ((array) ($sched->standard_parameters ?? []) as $sp) {
                $aid = isset($sp['analisa_id']) && is_numeric($sp['analisa_id']) ? (int) $sp['analisa_id'] : 0;
                if ($aid > 0) {
                    $schedulesByAnalisaId[$sched->line_code][$aid][] = [
                        'schedule' => $sched,
                        'param' => $sp,
                    ];
                }
            }
        }

        $connection = DB::connection('epindo_master');
        $processedDates = [];

        // -----------------------------------------------------------------
        // 1. BATCH SYNC HASIL LAB (`hasil_analisa` + `item_hasil_analisa`)
        // -----------------------------------------------------------------
        try {
            $erpLabRows = $connection->table('hasil_analisa as h')
                ->join('item_hasil_analisa as i', 'i.id_hasil_analisa', '=', 'h.id')
                ->whereIn(DB::raw('UPPER(h.line)'), $allowedAliases)
                ->whereBetween('h.tgl', [$from->toDateString(), $to->toDateString()])
                ->orderBy('h.tgl')
                ->orderBy('h.id')
                ->orderBy('i.id')
                ->get([
                    'h.tgl',
                    'h.line',
                    'h.created_at as session_created_at',
                    'i.id as item_row_id',
                    'i.id_analisa',
                    'i.chemical',
                    'i.satuan',
                    'i.std_min',
                    'i.std_max',
                    'i.hasil_analisa',
                    'i.hasil_akhir',
                    'i.keterangan',
                    'i.created_at as item_created_at',
                ]);

            // Kelompokkan berdasarkan bulan (YYYY-MM) -> tanggal (YYYY-MM-DD) -> line internal
            $groupedByMonth = [];
            foreach ($erpLabRows as $r) {
                $rawLine = strtoupper(trim((string) $r->line));
                $lineCode = $aliasToLine[$rawLine] ?? null;
                if ($lineCode === null) {
                    continue;
                }

                $val = is_numeric($r->hasil_analisa)
                    ? (float) $r->hasil_analisa
                    : (is_numeric($r->hasil_akhir) ? (float) $r->hasil_akhir : null);

                if ($val === null) {
                    continue;
                }

                $dateIso = substr((string) $r->tgl, 0, 10);
                if (strlen($dateIso) !== 10) {
                    continue;
                }
                $ym = substr($dateIso, 0, 7);

                $groupedByMonth[$ym][$dateIso][$lineCode][] = [
                    'analisa_id' => $r->id_analisa !== null ? (int) $r->id_analisa : null,
                    'chemical' => trim((string) ($r->chemical ?? '')),
                    'value' => $val,
                    'hasil_akhir' => is_numeric($r->hasil_akhir) ? (float) $r->hasil_akhir : null,
                    'min' => is_numeric($r->std_min) ? (float) $r->std_min : null,
                    'max' => is_numeric($r->std_max) && (float) $r->std_max > 0 ? (float) $r->std_max : null,
                    'unit' => trim((string) ($r->satuan ?? '')),
                    'keterangan' => trim((string) ($r->keterangan ?? '')),
                    'executed_at' => $r->item_created_at ?: ($r->session_created_at ?: $dateIso.' 12:00:00'),
                ];

                $summary['lab_read']++;
                $summary['by_line'][$lineCode]['lab_read']++;
            }

            ksort($groupedByMonth);

            foreach ($groupedByMonth as $ym => $datesMap) {
                $monthSynced = 0;
                ksort($datesMap);

                DB::transaction(function () use (
                    $datesMap,
                    $schedulesByLine,
                    $schedulesByAnalisaId,
                    $force,
                    $refreshSynced,
                    &$summary,
                    &$processedDates,
                    &$monthSynced
                ) {
                    foreach ($datesMap as $dateIso => $linesMap) {
                        $date = Carbon::parse($dateIso)->startOfDay();
                        $dayCode = $date->format('D');
                        $processedDates[$dateIso] = true;

                        foreach ($linesMap as $lineCode => $rawRows) {
                            $rows = collect($rawRows);
                            $lineSchedules = $schedulesByLine->get($lineCode) ?? collect();

                            // Kumpulkan schedule yang punya kecocokan analisa_id langsung pada tanggal ini
                            $directScheduleIds = [];
                            foreach ($rawRows as $rr) {
                                $aid = $rr['analisa_id'];
                                if ($aid && isset($schedulesByAnalisaId[$lineCode][$aid])) {
                                    foreach ($schedulesByAnalisaId[$lineCode][$aid] as $entry) {
                                        $directScheduleIds[$entry['schedule']->id] = true;
                                    }
                                }
                            }

                            foreach ($lineSchedules as $schedule) {
                                $isDirectMatch = isset($directScheduleIds[$schedule->id]);
                                $isScheduled = $schedule->testCountOn($dayCode) > 0;

                                if (! $isScheduled && ! $isDirectMatch) {
                                    continue;
                                }

                                // Pastikan slot item tersedia: sesuai jadwal normal, atau buat slot khusus
                                // untuk parameter ERP yang memang benar-benar diuji pada tanggal tersebut.
                                if ($isScheduled) {
                                    $createdCount = $this->ensureItemsForDate($schedule, $date, $dayCode);
                                } else {
                                    $createdCount = $this->ensureErpMatchedItemsForDate($schedule, $date, $rows);
                                }

                                $summary['lab_created'] += $createdCount;
                                $summary['by_line'][$lineCode]['lab_created'] += $createdCount;

                                $applyStats = $this->applyRowsDetailed($schedule, $date, $rows, $force, $refreshSynced);
                                $summary['lab_synced'] += $applyStats['synced'];
                                $summary['lab_updated'] += $applyStats['updated'];
                                $summary['lab_skipped_locked'] += $applyStats['skipped_locked'];
                                $summary['lab_skipped_manual'] += $applyStats['skipped_manual'];
                                $summary['by_line'][$lineCode]['lab_synced'] += $applyStats['synced'];
                                $monthSynced += $applyStats['synced'];
                            }
                        }
                    }
                });

                $summary['by_month'][$ym] = ($summary['by_month'][$ym] ?? 0) + $monthSynced;

                if ($progress) {
                    $progress("Lab {$ym}: {$monthSynced} item tersinkron");
                }
            }

            foreach ($summary['by_line'] as $lc => $lineStat) {
                if ($lineStat['lab_read'] > 0 || $lineStat['lab_synced'] > 0) {
                    $this->writeLog(null, 'item_hasil_analisa', $lc, $to, 'success', $lineStat['lab_read'], $lineStat['lab_synced'], 0, [
                        'range' => "{$summary['from']}..{$summary['to']}",
                    ]);
                }
            }
        } catch (Throwable $e) {
            $summary['failed']++;
            $summary['error'] = $e->getMessage();
            Log::warning("SolutionAnalysis: syncRange lab gagal: {$e->getMessage()}");
            $this->writeLog(null, 'item_hasil_analisa', $lineFilter ?: 'ALL', $to, 'failed', 0, 0, 1, [
                'reason' => $e->getMessage(),
                'range' => "{$summary['from']}..{$summary['to']}",
            ]);
        }

        // -----------------------------------------------------------------
        // 2. BATCH SYNC CHECKSHEET (pH, Temperature, Ampere)
        // -----------------------------------------------------------------
        foreach (self::CHECKSHEET_SOURCES as $source) {
            try {
                $csRows = $connection->table($source['table'].' as t')
                    ->leftJoin('analisa_dan_proses as a', 'a.id', '=', 't.id_analisa_proses')
                    ->whereIn(DB::raw('UPPER(t.line)'), $allowedAliases)
                    ->whereDate('t.shift', '>=', $from->toDateString())
                    ->whereDate('t.shift', '<=', $to->toDateString())
                    ->whereNull('t.deleted_at')
                    ->orderBy('t.shift')
                    ->get([
                        't.line',
                        't.shift',
                        DB::raw('t.'.$source['value_column'].' as nilai'),
                        't.std_min',
                        't.std_max',
                        't.id_analisa_proses',
                        'a.chemical',
                    ]);

                $csByDateLine = [];
                foreach ($csRows as $r) {
                    if (! is_numeric($r->nilai)) {
                        continue;
                    }
                    $lineCode = $aliasToLine[strtoupper(trim((string) $r->line))] ?? null;
                    if ($lineCode === null) {
                        continue;
                    }
                    $dateIso = substr((string) $r->shift, 0, 10);
                    if (strlen($dateIso) !== 10) {
                        continue;
                    }

                    $csByDateLine[$dateIso][$lineCode][] = [
                        'analisa_id' => $r->id_analisa_proses !== null ? (int) $r->id_analisa_proses : null,
                        'chemical' => trim((string) ($r->chemical ?: $source['value_column'])),
                        'value' => (float) $r->nilai,
                        'hasil_akhir' => null,
                        'min' => is_numeric($r->std_min) ? (float) $r->std_min : null,
                        'max' => is_numeric($r->std_max) && (float) $r->std_max > 0 ? (float) $r->std_max : null,
                        'unit' => '',
                        'keterangan' => '',
                        'executed_at' => (string) $r->shift,
                    ];

                    $summary['checksheet_read']++;
                    $summary['by_line'][$lineCode]['checksheet_read']++;
                }

                if ($csByDateLine !== []) {
                    DB::transaction(function () use ($csByDateLine, $schedulesByLine, $source, $force, $refreshSynced, &$summary, &$processedDates) {
                        foreach ($csByDateLine as $dateIso => $linesMap) {
                            $date = Carbon::parse($dateIso)->startOfDay();
                            $dayCode = $date->format('D');
                            $processedDates[$dateIso] = true;

                            foreach ($linesMap as $lineCode => $rawRows) {
                                $rows = collect($rawRows);
                                $lineSchedules = ($schedulesByLine->get($lineCode) ?? collect())
                                    ->filter(fn (SolutionAnalysisSchedule $s) => $this->matchesKeyword((string) $s->check_point, $source['keywords']));

                                foreach ($lineSchedules as $schedule) {
                                    if ($schedule->testCountOn($dayCode) > 0) {
                                        $this->ensureItemsForDate($schedule, $date, $dayCode);
                                    }
                                    $st = $this->applyRowsDetailed($schedule, $date, $rows, $force, $refreshSynced);
                                    $summary['checksheet_synced'] += $st['synced'];
                                    $summary['by_line'][$lineCode]['checksheet_synced'] += $st['synced'];
                                }
                            }
                        }
                    });
                }
            } catch (Throwable $e) {
                $summary['failed']++;
                Log::warning("SolutionAnalysis: syncRange {$source['table']} gagal: {$e->getMessage()}");
            }
        }

        $summary['dates_processed'] = count($processedDates);

        return $summary;
    }

    /**
     * Pastikan item tersedia pada tanggal non-jadwal ketika ERP memiliki data uji real
     * untuk `erp_analisa_id` milik schedule ini (mis. pergeseran jadwal karena hari libur).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function ensureErpMatchedItemsForDate(SolutionAnalysisSchedule $schedule, Carbon $date, Collection $rows): int
    {
        $parameters = collect($schedule->standard_parameters ?? []);
        if ($parameters->isEmpty()) {
            return 0;
        }

        $matchedParams = $parameters->filter(function (array $p) use ($rows) {
            $aid = isset($p['analisa_id']) && is_numeric($p['analisa_id']) ? (int) $p['analisa_id'] : 0;

            return $aid > 0 && $rows->contains(fn (array $r) => (int) ($r['analisa_id'] ?? 0) === $aid);
        })->values();

        if ($matchedParams->isEmpty()) {
            return 0;
        }

        $created = 0;
        $total = $matchedParams->count();

        foreach ($matchedParams as $idx => $param) {
            $aid = (int) ($param['analisa_id'] ?? 0);
            $exists = SolutionAnalysisItem::query()
                ->where('solution_analysis_schedule_id', $schedule->id)
                ->whereDate('test_date', $date->toDateString())
                ->where('erp_analisa_id', $aid)
                ->exists();

            if ($exists) {
                continue;
            }

            $shift = $total === 1 ? 'Harian' : 'Tes '.($idx + 1);
            // Hindari bentrok label shift bila sudah dipakai parameter lain pada hari yang sama
            if (SolutionAnalysisItem::query()
                ->where('solution_analysis_schedule_id', $schedule->id)
                ->whereDate('test_date', $date->toDateString())
                ->where('shift', $shift)
                ->exists()) {
                $shift = 'Tes '.($idx + 1).' (ERP)';
            }

            SolutionAnalysisItem::create([
                'solution_analysis_schedule_id' => $schedule->id,
                'test_date' => $date->toDateString(),
                'shift' => $shift,
                'parameter' => $param['chemical'] ?? null,
                'erp_analisa_id' => $aid,
                'status' => 'pending',
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Terapkan baris ERP ke item pada tanggal tertentu dengan dukungan multi-pembacaan harian,
     * perlindungan dokumen terkunci/manual, dan idempotensi sinkronisasi ulang.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{synced:int, updated:int, skipped_locked:int, skipped_manual:int}
     */
    private function applyRowsDetailed(
        SolutionAnalysisSchedule $schedule,
        Carbon $date,
        Collection $rows,
        bool $force = false,
        bool $refreshSynced = true
    ): array {
        $result = ['synced' => 0, 'updated' => 0, 'skipped_locked' => 0, 'skipped_manual' => 0];

        if ($rows->isEmpty()) {
            return $result;
        }

        $items = $schedule->items()
            ->whereDate('test_date', $date->toDateString())
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            return $result;
        }

        $usedRowIndices = [];

        foreach ($items as $item) {
            if ($item->isApprovedLocked()) {
                $result['skipped_locked']++;

                continue;
            }

            $isPending = in_array($item->status, ['pending', 'overdue'], true);
            $isPreviouslyErpSynced = $item->status === 'done'
                && $item->executed_by === null
                && str_contains((string) ($item->notes ?? ''), 'Sinkron ERP:');

            if (! $isPending) {
                if ($isPreviouslyErpSynced && $refreshSynced) {
                    // Boleh disegarkan ulang dari ERP
                } elseif ($force) {
                    // Dipaksa timpa (non-locked)
                } else {
                    if ($item->executed_by !== null) {
                        $result['skipped_manual']++;
                    }

                    continue;
                }
            }

            [$matchedIdx, $row] = $this->pickErpRowForItem($schedule, $item, $rows, $usedRowIndices);
            if ($row === null) {
                continue;
            }
            if ($matchedIdx !== null) {
                $usedRowIndices[$matchedIdx] = true;
            }

            $min = $row['min'] ?? $this->standardForItem($item, 'min') ?? $schedule->min_value;
            $max = $row['max'] ?? $this->standardForItem($item, 'max') ?? $schedule->max_value;
            $newValue = (float) $row['value'];
            $newVerdict = $this->computeVerdict(
                $newValue,
                $min !== null ? (float) $min : null,
                $max !== null ? (float) $max : null
            );

            $erpNote = 'Sinkron ERP: '.$row['chemical'].' (analisa#'.$row['analisa_id'].')';
            if (! empty($row['hasil_akhir']) && abs((float) $row['hasil_akhir'] - $newValue) > 0.0001) {
                $erpNote .= ' | Hasil akhir: '.rtrim(rtrim(number_format((float) $row['hasil_akhir'], 2, '.', ''), '0'), '.');
            }
            if (! empty($row['keterangan'])) {
                $erpNote .= ' | Ket: '.$row['keterangan'];
            }
            $erpNote = mb_substr($erpNote, 0, 1000);

            // Jika sudah pernah disinkronkan dan nilainya identik, tidak perlu menulis ulang
            if ($isPreviouslyErpSynced
                && $item->actual_value !== null
                && abs((float) $item->actual_value - $newValue) < 0.0001
                && $item->verdict === $newVerdict
                && (string) $item->notes === $erpNote) {
                continue;
            }

            $executedAt = $date->copy()->setTime(12, 0, 0);
            if (! empty($row['executed_at']) && ! str_starts_with((string) $row['executed_at'], '0000-00-00')) {
                try {
                    $executedAt = Carbon::parse((string) $row['executed_at']);
                } catch (Throwable) {
                    $executedAt = $date->copy()->setTime(12, 0, 0);
                }
            }

            $item->update([
                'status' => 'done',
                'actual_value' => $newValue,
                'verdict' => $newVerdict,
                'notes' => $isPreviouslyErpSynced ? $erpNote : mb_substr(trim(($item->notes && ! str_contains((string) $item->notes, 'Sinkron ERP:') ? $item->notes."\n" : '').$erpNote), 0, 1000),
                'executed_at' => $executedAt,
            ]);

            $result['synced']++;
            if (! $isPending) {
                $result['updated']++;
            }
        }

        return $result;
    }

    /**
     * Pilih baris ERP terbaik untuk satu item, memprioritaskan baris yang belum terpakai
     * agar tes berulang pada hari yang sama (Tes 1, Tes 2) mendapat nilai masing-masing.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<int, bool>  $usedRowIndices
     * @return array{0: int|null, 1: array<string, mixed>|null}
     */
    private function pickErpRowForItem(
        SolutionAnalysisSchedule $schedule,
        SolutionAnalysisItem $item,
        Collection $rows,
        array $usedRowIndices
    ): array {
        $matchers = [];

        if ($item->erp_analisa_id !== null) {
            $aid = (int) $item->erp_analisa_id;
            $matchers[] = fn (array $r) => (int) ($r['analisa_id'] ?? 0) === $aid;
        }
        if ($item->parameter) {
            $param = (string) $item->parameter;
            $matchers[] = fn (array $r) => $this->chemicalMatches((string) $r['chemical'], $param) > 0;
        }
        $cp = (string) $schedule->check_point;
        $matchers[] = fn (array $r) => $this->chemicalMatches((string) $r['chemical'], $cp) > 0;

        foreach ($matchers as $matcher) {
            // Pass 1: cari baris yang belum digunakan item lain hari itu
            foreach ($rows as $idx => $r) {
                if (! isset($usedRowIndices[$idx]) && $matcher($r)) {
                    return [(int) $idx, $r];
                }
            }
            // Pass 2: bila hanya ada 1 baris ERP sementara jadwal meminta 2 tes, pakai baris cocok pertama
            foreach ($rows as $idx => $r) {
                if ($matcher($r)) {
                    return [(int) $idx, $r];
                }
            }
        }

        return [null, null];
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
    public function checkPointTokens(string $checkPoint): array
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
    public function chemicalMatches(string $chemical, string $checkPoint): int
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

    public function normalize(string $value): string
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
     * Daftar line produksi untuk Report Analisa Harian (FES-PLB-2-008).
     *
     * @var array<string, string>
     */
    public const REPORT_LINES = SolutionAnalysisReportService::REPORT_LINES;

    /**
     * Bangun data Report Analisa Harian (FES-PLB-2-008) terpisah per line untuk tanggal tertentu.
     * Didelegasikan ke SolutionAnalysisReportService.
     *
     * @return array<string, array<string, mixed>>
     */
    public function buildDailyReportSheets(Carbon $date): array
    {
        return app(SolutionAnalysisReportService::class)->buildDailyReportSheets($date);
    }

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
