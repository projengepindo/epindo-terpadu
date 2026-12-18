<?php

namespace App\Services;

use App\Models\SolutionAnalysisItem;
use App\Models\SolutionAnalysisSchedule;
use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service pembuat data Report Analisa Harian (FES-PLB-2-008) terpisah per line produksi.
 *
 * Diekstrak dari SolutionAnalysisService agar logika laporan Excel terpisah dari
 * logika penjadwalan & sinkronisasi batch ERP.
 */
class SolutionAnalysisReportService
{
    /**
     * Daftar line produksi untuk Report Analisa Harian (FES-PLB-2-008).
     *
     * @var array<string, string>
     */
    public const REPORT_LINES = [
        'PN1' => 'NICKEL CHROME 1',
        'PZ6' => 'ALKALINE ZINC RACK 6',
        'PZIR' => 'ZINC IRON-ALKALI',
        'PBR' => 'ALKALINE ZINC BARREL',
        'PHC' => 'HARD CHROME 1',
        'PEN' => 'ELECTROLESS NICKEL',
    ];

    /**
     * Volume tangki default (Liter) per line & nama proses (diambil dari Excel FES-PLB-2-008 & proses_chemical).
     *
     * @var array<string, array<string, int>>
     */
    private const DEFAULT_TANK_VOLUMES = [
        'PN1' => [
            'degreasing' => 5100,
            'anodic1' => 2020,
            'cathodic' => 1840,
            'anodic2' => 1760,
            'activation' => 1320,
            'semibrightnickel' => 4500,
            'brightnickel' => 4500,
            'chrome' => 2180,
            'stripingjig' => 1320,
        ],
        'PZ6' => [
            'degreasing' => 1850,
            'anodic1' => 2300,
            'pickling1' => 740,
            'pickling2' => 1950,
            'cathodicanodic2' => 2300,
            'neutral' => 740,
            'zincplating' => 10850,
            'activation' => 740,
            'bluetrivalent' => 700,
            'yellowtrivalent' => 700,
            'blacktrivalent' => 700,
            'sealingblack' => 740,
        ],
        'PZIR' => [
            'degreasing' => 300,
            'pickling' => 250,
            'elektrodegreasing' => 300,
            'neutral' => 125,
            'zincplatingalkali' => 700,
            'zincplatingiron' => 950,
            'bluechromate' => 125,
            'yellowchromate' => 125,
            'blackchromate1' => 125,
            'blackchromate2' => 125,
            'sealingblack1' => 125,
            'sealingblack2' => 125,
            'chromateall' => 125,
        ],
        'PBR' => [
            'predegreasing' => 950,
            'degreasing' => 1270,
            'pickling' => 900,
            'elektrodegreasing' => 1270,
            'zincplating' => 6000,
            'activationautomanual' => 340,
            'bluetrivalent' => 674,
            'yellowtrivalent' => 674,
            'blacktrivalent' => 150,
            'sealingblack' => 150,
        ],
        'PHC' => [
            'striping' => 310,
            'pickling3' => 310,
            'degreasing6' => 150,
            'degreasing1' => 310,
            'pickling1' => 310,
            'pickling2' => 310,
            'degreasing2' => 310,
            'degreasing3' => 310,
            'degreasing4' => 150,
            'degreasing5' => 150,
            'hotanodic' => 1150,
            'etching' => 740,
            'hardchrome' => 4650,
        ],
        'PEN' => [
            'predegreasing' => 210,
            'degreasing1' => 210,
            'degreasing2' => 370,
            'degreasing3' => 450,
            'polishing' => 170,
            'anodicdegreasing' => 210,
            'pickling' => 170,
            'activation' => 170,
            'enplating1nimuden' => 420,
            'enplating2' => 420,
            'strippingjig' => 170,
            'passivation' => 170,
        ],
    ];

    /**
     * Sub-item additive Hullcell standar sesuai Excel FES-PLB-2-008 (PN1).
     *
     * @var array<string, array<string, list<string>>>
     */
    private const HULLCELL_SUB_ITEMS = [
        'PN1' => [
            'semibrightnickel' => ['M1901', 'M1902', 'NPA'],
            'brightnickel' => ['NPA', 'Supreme Plus Brightener', 'Nickel Carrier A-5', 'Nickel Additive SA-1'],
            'chrome' => ['Chromic Acid', 'CNC-1', 'H2SO4'],
        ],
    ];

    /**
     * Urutan tangki khusus PN1 agar sesuai persis dengan sheet Excel FES-PLB-2-008 (No. 1–9).
     *
     * @var array<string, int>
     */
    private const PN1_TANK_ORDER = [
        'degreasing' => 1,
        'anodic1' => 2,
        'cathodic' => 3,
        'anodic2' => 4,
        'activation' => 5,
        'semibrightnickel' => 6,
        'brightnickel' => 7,
        'chrome' => 8,
        'stripingjig' => 9,
    ];

    public function __construct(
        private readonly QaScheduleService $qaScheduleService,
        private readonly SolutionAnalysisService $solutionService,
    ) {}

    /**
     * Bangun data Report Analisa Harian (FES-PLB-2-008) terpisah per line untuk tanggal tertentu.
     *
     * @return array<string, array<string, mixed>>
     */
    public function buildDailyReportSheets(Carbon $date): array
    {
        $dayCode = $date->format('D');
        $isWorkingDay = $this->qaScheduleService->isWorkingDay($date);

        $hariId = [
            0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu',
            4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu',
        ];
        $bulanId = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $dateLabel = sprintf(
            '%s, %02d %s %d',
            $hariId[(int) $date->dayOfWeek] ?? $date->format('l'),
            (int) $date->day,
            $bulanId[(int) $date->month] ?? $date->format('F'),
            (int) $date->year
        );

        $allSchedules = SolutionAnalysisSchedule::query()
            ->where('is_active', true)
            ->with(['items' => function ($q) use ($date) {
                $q->whereDate('test_date', $date->toDateString())
                    ->with(['executedBy', 'verifiedBy', 'approvedBy'])
                    ->orderBy('id');
            }])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('line_code');

        $erpDataByLine = $this->fetchDailyErpReportDetails($date);

        $sheets = [];
        foreach (self::REPORT_LINES as $lineCode => $lineTitle) {
            $lineSchedules = ($allSchedules->get($lineCode) ?? collect());
            $erpLine = $erpDataByLine[$lineCode] ?? ['items' => collect(), 'signatories' => []];
            $erpItems = $erpLine['items'];
            $erpSign = $erpLine['signatories'];

            $notes = [];
            $analisName = $erpSign['analis'] ?? '';
            $kaLabName = $erpSign['ka_lab'] ?? '';
            $kaLineName = $erpSign['ka_line'] ?? '';

            // Kumpulkan catatan khusus & pisahkan baris CATATAN
            $groupedByProcess = [];
            foreach ($lineSchedules as $sched) {
                if (strcasecmp(trim((string) $sched->check_point), 'CATATAN') === 0) {
                    if (filled($sched->notes)) {
                        $notes[] = trim((string) $sched->notes);
                    }

                    continue;
                }
                $pKey = $this->solutionService->normalize((string) $sched->process_name);
                if (! isset($groupedByProcess[$pKey])) {
                    $groupedByProcess[$pKey] = [
                        'process_name' => (string) $sched->process_name,
                        'process_key' => $pKey,
                        'schedules' => [],
                    ];
                }
                $groupedByProcess[$pKey]['schedules'][] = $sched;
            }

            // Pada PN1, urutkan tangki sesuai Excel FES-PLB-2-008 (Degreasing -> ... -> Striping Jig)
            if ($lineCode === 'PN1') {
                uasort($groupedByProcess, function (array $a, array $b) {
                    $oa = self::PN1_TANK_ORDER[$a['process_key']] ?? 99;
                    $ob = self::PN1_TANK_ORDER[$b['process_key']] ?? 99;

                    return $oa <=> $ob;
                });
            }

            $tanks = [];
            $tankNo = 0;
            $totalItems = 0;
            $doneItems = 0;
            $failItems = 0;
            $scheduledTodayCount = 0;

            foreach ($groupedByProcess as $pGroup) {
                $tankNo++;
                $pName = $pGroup['process_name'];
                $pKey = $pGroup['process_key'];
                $schedList = $pGroup['schedules'];
                $volume = self::DEFAULT_TANK_VOLUMES[$lineCode][$pKey] ?? null;

                $rows = [];
                $paramEstimate = 0;
                foreach ($schedList as $sc) {
                    $paramEstimate += count($this->expandCheckPointParameters($sc));
                }
                $hasHeaderTankRow = $paramEstimate > 2
                    || (count($schedList) >= 2
                        && $this->solutionService->normalize($schedList[0]->check_point) !== $this->solutionService->normalize('S-102')
                        && $pKey !== 'degreasing'
                        && $pKey !== 'predegreasing'
                        && $pKey !== 'cathodic');

                if ($hasHeaderTankRow) {
                    $rows[] = [
                        'is_tank_header' => true,
                        'is_sub_item' => false,
                        'label' => $pName,
                        'frequency' => '',
                        'freq_rowspan' => 1,
                        'skip_freq_cell' => false,
                        'standard' => '',
                        'actual' => '',
                        'verdict' => null,
                        'status' => 'header',
                        'scheduled_today' => false,
                        'penambahan_rutin' => '',
                        'penambahan_ekstra' => '',
                        'pic' => '',
                        'hasil_akhir' => '',
                        'ket' => '',
                    ];
                }

                foreach ($schedList as $sIdx => $sc) {
                    $isScheduledToday = $isWorkingDay && $sc->isScheduledOn($dayCode);
                    $freqText = $this->formatExcelFrequency($sc);
                    $expandedParams = $this->expandCheckPointParameters($sc);
                    $itemsPool = $sc->items->values();
                    $usedItemIds = [];

                    foreach ($expandedParams as $pIdx => $paramDef) {
                        $matchedItem = $this->matchItemForParameter($itemsPool, $paramDef, $pIdx, $usedItemIds);
                        if ($matchedItem) {
                            $usedItemIds[] = $matchedItem->id;
                            $totalItems++;
                            if ($matchedItem->status === 'done') {
                                $doneItems++;
                            }
                            if ($matchedItem->verdict === 'fail') {
                                $failItems++;
                            }
                            if ($analisName === '' && $matchedItem->executedBy?->name) {
                                $analisName = $matchedItem->executedBy->name;
                            }
                            if ($kaLabName === '' && $matchedItem->verifiedBy?->name) {
                                $kaLabName = $matchedItem->verifiedBy->name;
                            }
                            if ($kaLineName === '' && $matchedItem->approvedBy?->name) {
                                $kaLineName = $matchedItem->approvedBy->name;
                            }
                            if (filled($matchedItem->notes)) {
                                $notes[] = "{$pName} ({$paramDef['label']}): ".trim((string) $matchedItem->notes);
                            }
                        }
                        if ($isScheduledToday) {
                            $scheduledTodayCount++;
                        }

                        $erpRow = $this->matchErpRowForParameter($erpItems, $paramDef, $matchedItem);

                        $actualVal = $matchedItem?->actual_value;
                        if ($actualVal === null && $erpRow && is_numeric($erpRow->hasil_analisa ?? null)) {
                            $actualVal = (float) $erpRow->hasil_analisa;
                        }
                        $actualText = $actualVal !== null
                            ? rtrim(rtrim(number_format((float) $actualVal, 2, '.', ''), '0'), '.')
                            : '';

                        $unitAdd = trim((string) ($erpRow->unit ?? ''));
                        $rutinText = ($erpRow && is_numeric($erpRow->penambahan_harian ?? null) && (float) $erpRow->penambahan_harian != 0.0)
                            ? trim(rtrim(rtrim(number_format((float) $erpRow->penambahan_harian, 2, '.', ''), '0'), '.').' '.$unitAdd)
                            : '';
                        $ekstraText = ($erpRow && is_numeric($erpRow->penambahan_extra ?? null) && (float) $erpRow->penambahan_extra != 0.0)
                            ? trim(rtrim(rtrim(number_format((float) $erpRow->penambahan_extra, 2, '.', ''), '0'), '.').' '.$unitAdd)
                            : '';
                        $hasilAkhirText = ($erpRow && is_numeric($erpRow->hasil_akhir ?? null) && (float) $erpRow->hasil_akhir != 0.0)
                            ? rtrim(rtrim(number_format((float) $erpRow->hasil_akhir, 2, '.', ''), '0'), '.')
                            : '';
                        $picText = trim((string) ($erpRow->pic_nama ?? $matchedItem?->executedBy?->name ?? ''));
                        $ketText = trim((string) ($matchedItem?->notes ?? $erpRow->keterangan ?? ''));

                        $isFirstRowOfTank = ! $hasHeaderTankRow && $sIdx === 0 && $pIdx === 0;
                        if ($isFirstRowOfTank) {
                            $rowLabel = "{$pName} ({$paramDef['label']})";
                        } elseif (! $hasHeaderTankRow && strcasecmp($paramDef['label'], 'Oil Content') === 0) {
                            $rowLabel = 'Kadar Minyak';
                        } else {
                            $rowLabel = '* '.$paramDef['label'];
                        }

                        $isHullcell = stripos($paramDef['label'], 'hullcell') !== false;
                        $hullSubs = $isHullcell ? (self::HULLCELL_SUB_ITEMS[$lineCode][$pKey] ?? []) : [];
                        $freqRowspan = 1 + count($hullSubs);

                        $rows[] = [
                            'is_tank_header' => false,
                            'is_sub_item' => false,
                            'label' => $isHullcell && $hullSubs !== [] ? '* Hullcell test :' : $rowLabel,
                            'frequency' => $freqText,
                            'freq_rowspan' => $freqRowspan,
                            'skip_freq_cell' => false,
                            'standard' => $isHullcell ? 'Sesuai master' : $paramDef['standard'],
                            'actual' => $actualText,
                            'verdict' => $matchedItem?->verdict,
                            'status' => $matchedItem?->status ?? ($isScheduledToday ? 'pending' : 'off'),
                            'scheduled_today' => $isScheduledToday,
                            'penambahan_rutin' => $rutinText,
                            'penambahan_ekstra' => $ekstraText,
                            'pic' => $picText,
                            'hasil_akhir' => $hasilAkhirText,
                            'ket' => $ketText,
                        ];

                        foreach ($hullSubs as $subName) {
                            $rows[] = [
                                'is_tank_header' => false,
                                'is_sub_item' => true,
                                'label' => '* '.$subName,
                                'frequency' => '',
                                'freq_rowspan' => 1,
                                'skip_freq_cell' => true,
                                'standard' => '',
                                'actual' => '',
                                'verdict' => null,
                                'status' => 'sub',
                                'scheduled_today' => $isScheduledToday,
                                'penambahan_rutin' => '',
                                'penambahan_ekstra' => '',
                                'pic' => '',
                                'hasil_akhir' => '',
                                'ket' => '',
                            ];
                        }
                    }
                }

                if ($rows !== []) {
                    $tanks[] = [
                        'no' => $tankNo,
                        'name' => $pName,
                        'volume' => $volume,
                        'rows' => $rows,
                    ];
                }
            }

            $sheets[$lineCode] = [
                'line_code' => $lineCode,
                'line_title' => $lineTitle,
                'date_label' => $dateLabel,
                'date_iso' => $date->format('Y-m-d'),
                'tanks' => $tanks,
                'notes' => array_values(array_unique($notes)),
                'signatories' => [
                    'ka_line' => $kaLineName,
                    'ka_lab' => $kaLabName,
                    'analis' => $analisName,
                ],
                'stats' => [
                    'total_items' => $totalItems,
                    'done_items' => $doneItems,
                    'fail_items' => $failItems,
                    'scheduled_today' => $scheduledTodayCount,
                    'tank_count' => count($tanks),
                ],
            ];
        }

        return $sheets;
    }

    /**
     * Pecah satu schedule menjadi daftar parameter (label + standar) untuk baris tabel Excel.
     *
     * @return list<array{label: string, chemical: string, analisa_id: int|null, standard: string}>
     */
    private function expandCheckPointParameters(SolutionAnalysisSchedule $schedule): array
    {
        $stdParams = is_array($schedule->standard_parameters) ? $schedule->standard_parameters : [];
        if ($stdParams !== []) {
            $out = [];
            foreach ($stdParams as $sp) {
                $chem = trim((string) ($sp['chemical'] ?? $schedule->check_point));
                $min = $sp['min'] ?? null;
                $max = $sp['max'] ?? null;
                $unit = trim((string) ($sp['unit'] ?? $schedule->unit ?? ''));
                $out[] = [
                    'label' => $chem,
                    'chemical' => $chem,
                    'analisa_id' => isset($sp['analisa_id']) ? (int) $sp['analisa_id'] : null,
                    'standard' => $this->formatRangeStandard($min, $max, $unit, $chem),
                ];
            }

            return $out;
        }

        $tokens = $this->solutionService->checkPointTokens((string) $schedule->check_point);
        if (count($tokens) <= 1) {
            $label = trim((string) $schedule->check_point);

            return [[
                'label' => $label,
                'chemical' => $label,
                'analisa_id' => null,
                'standard' => $this->formatRangeStandard($schedule->min_value, $schedule->max_value, (string) ($schedule->unit ?? ''), $label),
            ]];
        }

        $out = [];
        foreach ($tokens as $tok) {
            $out[] = [
                'label' => $tok,
                'chemical' => $tok,
                'analisa_id' => null,
                'standard' => $this->formatRangeStandard($schedule->min_value, $schedule->max_value, (string) ($schedule->unit ?? ''), $tok),
            ];
        }

        return $out;
    }

    private function formatRangeStandard(mixed $min, mixed $max, string $unit, string $label): string
    {
        $hasMin = $min !== null && $min !== '';
        $hasMax = $max !== null && $max !== '' && (float) $max > 0;
        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        if ($hasMin && $hasMax) {
            return trim($fmt($min).' - '.$fmt($max).' '.$unit);
        }
        if ($hasMax && ! $hasMin) {
            return trim('max '.$fmt($max).($unit !== '' ? ' '.$unit : '%'));
        }
        if ($hasMin) {
            return trim('min '.$fmt($min).' '.$unit);
        }
        if (stripos($label, 'oil') !== false || stripos($label, 'minyak') !== false) {
            return 'max 5%';
        }

        return '';
    }

    private function formatExcelFrequency(SolutionAnalysisSchedule $schedule): string
    {
        $days = array_filter(is_array($schedule->schedule_days) ? $schedule->schedule_days : []);
        $count = count($days);
        if ($count >= 5) {
            return 'Setiap hari';
        }
        if ($count > 0) {
            return "{$count}x/ minggu";
        }

        return (string) ($schedule->frequency_label ?: '');
    }

    private function matchItemForParameter(Collection $itemsPool, array $paramDef, int $paramIndex, array $usedIds): ?SolutionAnalysisItem
    {
        $available = $itemsPool->reject(fn ($it) => in_array($it->id, $usedIds, true));
        if ($available->isEmpty()) {
            return null;
        }

        if (! empty($paramDef['analisa_id'])) {
            $byId = $available->first(fn ($it) => (int) $it->erp_analisa_id === (int) $paramDef['analisa_id']);
            if ($byId) {
                return $byId;
            }
        }

        $byChem = $available->first(fn ($it) => $it->parameter && $this->solutionService->chemicalMatches((string) $it->parameter, (string) $paramDef['chemical']) > 0);
        if ($byChem) {
            return $byChem;
        }

        return $available->values()->get($paramIndex) ?? $available->first();
    }

    private function matchErpRowForParameter(Collection $erpItems, array $paramDef, ?SolutionAnalysisItem $item): ?object
    {
        if ($erpItems->isEmpty()) {
            return null;
        }

        $analisaId = $item?->erp_analisa_id ?? $paramDef['analisa_id'] ?? null;
        if ($analisaId) {
            $found = $erpItems->first(fn ($r) => (int) ($r->id_analisa ?? 0) === (int) $analisaId);
            if ($found) {
                return $found;
            }
        }

        return $erpItems->first(fn ($r) => $this->solutionService->chemicalMatches((string) ($r->chemical ?? ''), (string) $paramDef['chemical']) > 0);
    }

    /**
     * Ambil detail tambahan (penambahan rutin/ekstra, PIC, hasil akhir, penandatangan) dari ERP project_epindo.
     *
     * @return array<string, array{items: Collection, signatories: array<string, string>}>
     */
    private function fetchDailyErpReportDetails(Carbon $date): array
    {
        if (! MasterReplica::isAvailable()) {
            return [];
        }

        $result = [];
        try {
            $conn = MasterReplica::connection();
            foreach (SolutionAnalysisService::LINE_ALIASES as $lineCode => $aliases) {
                $sessions = $conn->table('hasil_analisa as h')
                    ->leftJoin('karyawan_all as k_pic', 'k_pic.id', '=', 'h.pic_lab')
                    ->leftJoin('karyawan_all as k_lab', 'k_lab.id', '=', 'h.ka_lab')
                    ->leftJoin('karyawan_all as k_line', 'k_line.id', '=', 'h.ka_line')
                    ->whereIn(DB::raw('UPPER(h.line)'), $aliases)
                    ->whereDate('h.tgl', $date->toDateString())
                    ->get([
                        'h.id',
                        'k_pic.nama as analis_nama',
                        'k_lab.nama as ka_lab_nama',
                        'k_line.nama as ka_line_nama',
                    ]);

                if ($sessions->isEmpty()) {
                    continue;
                }

                $first = $sessions->first();
                $items = $conn->table('item_hasil_analisa as ih')
                    ->leftJoin('karyawan_all as kp', 'kp.id', '=', 'ih.id_pic')
                    ->whereIn('ih.id_hasil_analisa', $sessions->pluck('id')->all())
                    ->get([
                        'ih.id_analisa',
                        'ih.chemical',
                        'ih.hasil_analisa',
                        'ih.penambahan_harian',
                        'ih.penambahan_extra',
                        'ih.unit',
                        'ih.hasil_akhir',
                        'ih.keterangan',
                        'kp.nama as pic_nama',
                    ]);

                $result[$lineCode] = [
                    'items' => $items,
                    'signatories' => [
                        'analis' => trim((string) ($first->analis_nama ?? '')),
                        'ka_lab' => trim((string) ($first->ka_lab_nama ?? '')),
                        'ka_line' => trim((string) ($first->ka_line_nama ?? '')),
                    ],
                ];
            }
        } catch (Throwable) {
            return [];
        }

        return $result;
    }
}
