<?php

namespace App\Services;

use App\Models\MarketingNewPart;
use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Layanan Form Trial Report (FES-AMK-1-004) & Form QCPC (Form 4.2-1D-4)
 * sesuai line produksi (PZ6, PZIR, PN1, PBR, PHC, PEN) dengan penarikan
 * data aktual langsung dari database `project_epindo` (replika lokal)
 * berdasarkan tanggal trial.
 */
class NewPartEngineeringService
{
    public const LINE_LABELS = [
        'PZ6' => 'LINE ZINC RACK 6',
        'PZIR' => 'LINE ZINC IRON RACK',
        'PN1' => 'LINE NICKEL CHROME (PN1)',
        'PBR' => 'LINE ZINC BARREL (PBR)',
        'PHC' => 'LINE HARD CHROME (PHC)',
        'PEN' => 'LINE ELECTROLESS NICKEL (PEN)',
    ];

    public const LINE_ALIASES = [
        'PZ6' => ['PZ6'],
        'PZIR' => ['PZIR'],
        'PN1' => ['PN1', 'NIKEL'],
        'PBR' => ['PBR', 'BARREL'],
        'PHC' => ['PHC', 'PHC1'],
        'PEN' => ['PEN'],
    ];

    public function storagePath(int $newPartId): string
    {
        return storage_path("app/new-part-engineering/np-{$newPartId}.json");
    }

    public function jigRequestStoragePath(int $newPartId): string
    {
        return storage_path("app/new-part-jig-request/np-{$newPartId}.json");
    }

    /** @return array<string, mixed> */
    public function loadJigRequest(MarketingNewPart $newPart): array
    {
        $jigPath = $this->jigRequestStoragePath($newPart->id);
        if (is_file($jigPath)) {
            $decoded = json_decode((string) @file_get_contents($jigPath), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        // Fallback untuk data lama yang masih tersimpan di file engineering JSON
        $engPath = $this->storagePath($newPart->id);
        if (is_file($engPath)) {
            $eng = json_decode((string) @file_get_contents($engPath), true);
            if (is_array($eng['jig_request'] ?? null)) {
                return $eng['jig_request'];
            }
        }

        return [];
    }

    /** @param array<string, mixed> $jigRequest */
    public function saveJigRequest(MarketingNewPart $newPart, array $jigRequest): void
    {
        $path = $this->jigRequestStoragePath($newPart->id);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        file_put_contents($path, json_encode($jigRequest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * Ambil paket data Engineering (Trial + QCPC + status approval Ka.Eng).
     * Jika belum ada, bangun default sesuai line produksi & tarik data ERP.
     *
     * @return array<string, mixed>
     */
    public function loadOrInitialize(MarketingNewPart $newPart, ?string $trialDate = null, bool $forceSyncErp = false): array
    {
        $path = $this->storagePath($newPart->id);
        $line = strtoupper((string) ($newPart->standar_line ?: 'PZ6'));
        $dateStr = $trialDate ?: ($newPart->tgl_trial?->toDateString() ?? now()->toDateString());

        $data = null;
        if (is_file($path)) {
            $raw = @file_get_contents($path);
            $decoded = $raw ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }

        if (! $data || ($data['line'] ?? '') !== $line) {
            $data = $this->buildDefaultPayload($newPart, $line, $dateStr);
            $forceSyncErp = true;
        } elseif ($trialDate && ($data['trial']['date'] ?? '') !== $dateStr) {
            $data['trial']['date'] = $dateStr;
            $forceSyncErp = true;
        }

        // Pastikan standar LOADING mengikuti perhitungan CBD bila masih memakai placeholder lama
        if (isset($data['trial']['flow_rows']) && is_array($data['trial']['flow_rows'])) {
            $cbdStd = $this->computeCbdLoadingStandard(
                $line,
                (float) ($newPart->luas_dm2 ?: 0),
                (float) ($newPart->mikron ?: 8)
            );
            foreach ($data['trial']['flow_rows'] as &$frow) {
                $pName = strtoupper((string) ($frow['proses'] ?? ''));
                $item = strtolower((string) ($frow['item_check'] ?? ''));
                if (str_contains($pName, 'LOADING')) {
                    if (str_contains($item, 'quantity') && in_array($frow['standar'] ?? '', ['500 Pcs/Hgr', 'As Standard Loading', ''], true)) {
                        $frow['standar'] = $cbdStd['qty_std'];
                    } elseif (str_contains($item, 'dm') && in_array($frow['standar'] ?? '', ['140,5 dm²/Hgr', '140 - 150 dm²/Hgr', ''], true)) {
                        $frow['standar'] = $cbdStd['dm2_std'];
                    }
                }
            }
            unset($frow);
        }

        // Pastikan qcpc.cover selalu tersedia untuk file lama
        if (empty($data['qcpc']['cover'])) {
            $data['qcpc']['cover'] = $this->defaultQcpcCover($newPart, $line, $dateStr);
        }

        // Sinkronkan PROCESS NAME di QCPC mengikuti kolom Proses di Trial Report (sekali untuk data lama, atau selama QCPC belum disimpan manual)
        if ((empty($data['qcpc']['saved']) || empty($data['qcpc']['synced_from_trial'])) && ! empty($data['trial']['flow_rows'])) {
            $data['qcpc']['rows'] = $this->buildQcpcRowsFromTrialFlow(
                $data['trial']['flow_rows'],
                $line,
                $data['line_label'] ?? (self::LINE_LABELS[$line] ?? "LINE {$line}"),
                (string) ($newPart->warna ?: ($data['qcpc']['variant'] ?? 'Blue')),
                $data['qcpc']['rows'] ?? []
            );
            $data['qcpc']['synced_from_trial'] = true;
        }

        if ($forceSyncErp) {
            $erp = $this->fetchErpMeasurements($line, $dateStr);
            $data = $this->applyErpToPayload($data, $erp, $dateStr);
        }

        return $data;
    }

    /**
     * Ringkasan status untuk ditampilkan di kartu pipeline Marketing & CSO.
     *
     * @return array{has_trial:bool, has_qcpc:bool, trial_approved:bool, qcpc_approved:bool, quality_signed:bool, quality_judgement:?string, quality_signer:?string, quality_signed_at:?string, fully_approved:bool, ka_eng_name:?string, ka_eng_at:?string, trial_date:?string, judgement:?string}
     */
    public function getSummary(MarketingNewPart $newPart): array
    {
        $path = $this->storagePath($newPart->id);
        $jigReqData = $this->loadJigRequest($newPart);
        if (! is_file($path)) {
            return [
                'has_trial' => false,
                'has_qcpc' => false,
                'trial_approved' => false,
                'qcpc_approved' => false,
                'quality_signed' => false,
                'quality_judgement' => null,
                'quality_signer' => null,
                'quality_signed_at' => null,
                'fully_approved' => false,
                'ka_eng_name' => null,
                'ka_eng_at' => null,
                'trial_date' => $newPart->tgl_trial?->toDateString(),
                'judgement' => null,
                'drawing_image' => null,
                'cbd_meta' => null,
                'jig_request' => ! empty($jigReqData) ? $jigReqData : null,
            ];
        }

        $decoded = json_decode((string) @file_get_contents($path), true) ?: [];
        $approval = $decoded['approvals'] ?? [];
        $trialApp = ! empty($approval['ka_eng_trial']['approved']);
        $qcpcApp = ! empty($approval['ka_eng_qcpc']['approved']);
        $qcSigned = ! empty($approval['spv_quality']['signed']);
        $qcJudge = $qcSigned ? strtoupper((string) ($approval['spv_quality']['judgement'] ?? $decoded['trial']['quality']['final_judgement'] ?? '')) : null;

        return [
            'has_trial' => ! empty($decoded['trial']['saved']),
            'has_qcpc' => ! empty($decoded['qcpc']['saved']),
            'trial_approved' => $trialApp,
            'qcpc_approved' => $qcpcApp,
            'quality_signed' => $qcSigned,
            'quality_judgement' => $qcJudge ?: null,
            'quality_signer' => $approval['spv_quality']['name'] ?? null,
            'quality_signed_at' => $approval['spv_quality']['signed_at'] ?? null,
            'fully_approved' => $trialApp && $qcpcApp,
            'ka_eng_name' => $approval['ka_eng_trial']['name'] ?? $approval['ka_eng_qcpc']['name'] ?? null,
            'ka_eng_at' => $approval['ka_eng_trial']['approved_at'] ?? $approval['ka_eng_qcpc']['approved_at'] ?? null,
            'trial_date' => $decoded['trial']['date'] ?? $newPart->tgl_trial?->toDateString(),
            'judgement' => $decoded['trial']['quality']['final_judgement'] ?? null,
            'drawing_image' => $decoded['trial']['drawing_image'] ?? null,
            'cbd_meta' => is_array($decoded['cbd_meta'] ?? null) ? $decoded['cbd_meta'] : null,
            'jig_request' => ! empty($jigReqData) ? $jigReqData : (is_array($decoded['jig_request'] ?? null) ? $decoded['jig_request'] : null),
        ];
    }

    /**
     * Simpan payload ke storage lokal.
     *
     * @param  array<string, mixed>  $payload
     */
    public function save(MarketingNewPart $newPart, array $payload): void
    {
        $path = $this->storagePath($newPart->id);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * Hitung standar LOADING sesuai rumus CBD Calculator (`calcAutoQtyMax`).
     *
     * @return array{qty_max:int, dm2_total:float, unit:string, qty_std:string, dm2_std:string}
     */
    public function computeCbdLoadingStandard(
        string $line,
        float $area,
        float $micron = 8,
        float $weightGr = 0,
        ?int $overrideQtyMax = null
    ): array {
        $lineUpper = strtoupper($line);
        $unit = $lineUpper === 'PBR' ? 'Barrel' : 'Hgr';
        $maxWeightKg = $lineUpper === 'PBR' ? 40 : 50;
        $maxArea = $lineUpper === 'PBR'
            ? ($micron <= 5 ? 400.0 : ($micron <= 8 ? 320.0 : 280.0))
            : 150.0;

        if ($overrideQtyMax !== null && $overrideQtyMax > 0) {
            $qtyMax = $overrideQtyMax;
        } elseif ($area > 0) {
            $byArea = (int) floor($maxArea / $area);
            $byWeight = $weightGr > 0 ? (int) floor(($maxWeightKg * 1000) / $weightGr) : 9999999;
            $qtyMax = max(1, min($byArea, $byWeight));
        } else {
            $qtyMax = 100;
        }

        $dm2Total = $area > 0 ? round($qtyMax * $area, 1) : $maxArea;

        return [
            'qty_max' => $qtyMax,
            'dm2_total' => $dm2Total,
            'unit' => $unit,
            'qty_std' => number_format($qtyMax, 0, ',', '.')." Pcs/{$unit}",
            'dm2_std' => number_format($dm2Total, 1, ',', '.')." dm²/{$unit}",
        ];
    }

    /**
     * Sinkronkan standar LOADING & berat part dari CBD Calculator ke Trial Report.
     *
     * @param  array{qty_max?:int|null, weight_gr?:float|null, area?:float|null, micron?:float|null}  $cbd
     */
    public function syncCbdLoading(MarketingNewPart $newPart, array $cbd): void
    {
        $payload = $this->loadOrInitialize($newPart);
        $line = strtoupper((string) ($newPart->standar_line ?: 'PZ6'));
        $area = isset($cbd['area']) && (float) $cbd['area'] > 0 ? (float) $cbd['area'] : (float) ($newPart->luas_dm2 ?: 0);
        $micron = isset($cbd['micron']) && (float) $cbd['micron'] > 0 ? (float) $cbd['micron'] : (float) ($newPart->mikron ?: 8);
        $weightGr = isset($cbd['weight_gr']) && (float) $cbd['weight_gr'] > 0 ? (float) $cbd['weight_gr'] : 0.0;
        $overrideQty = isset($cbd['qty_max']) && (int) $cbd['qty_max'] > 0 ? (int) $cbd['qty_max'] : null;

        $cbdStd = $this->computeCbdLoadingStandard($line, $area, $micron, $weightGr, $overrideQty);

        if ($weightGr > 0) {
            $payload['trial']['weight'] = number_format($weightGr, 1, ',', '.').' gr';
        }

        foreach ($payload['trial']['flow_rows'] as &$frow) {
            $pName = strtoupper((string) ($frow['proses'] ?? ''));
            $item = strtolower((string) ($frow['item_check'] ?? ''));
            if (str_contains($pName, 'LOADING')) {
                if (str_contains($item, 'quantity') || str_contains($item, 'qty')) {
                    $frow['standar'] = $cbdStd['qty_std'];
                } elseif (str_contains($item, 'dm')) {
                    $frow['standar'] = $cbdStd['dm2_std'];
                }
            }
        }
        unset($frow);

        $existingMeta = is_array($payload['cbd_meta'] ?? null) ? $payload['cbd_meta'] : [];
        $payload['cbd_meta'] = array_merge($existingMeta, array_filter([
            'jig_need' => $cbd['jig_need'] ?? null,
            'jig_owner' => $cbd['jig_owner'] ?? null,
            'jig_qty' => isset($cbd['jig_qty']) ? (int) $cbd['jig_qty'] : null,
            'total_jigs' => isset($cbd['total_jigs']) ? (int) $cbd['total_jigs'] : null,
            'target_masspro' => isset($cbd['target_masspro']) ? (int) $cbd['target_masspro'] : null,
            'forecast_bln' => isset($cbd['forecast_bln']) ? (int) $cbd['forecast_bln'] : null,
            'updated_at' => now()->toDateTimeString(),
        ], fn ($v) => $v !== null));

        $this->save($newPart, $payload);
    }

    /**
     * Bangun struktur default Trial Report (FES-AMK-1-004) & QCPC (Form 4.2-1D-4)
     * sesuai line produksi.
     *
     * @return array<string, mixed>
     */
    private function buildDefaultPayload(MarketingNewPart $newPart, string $line, string $dateStr): array
    {
        $lineLabel = self::LINE_LABELS[$line] ?? "LINE {$line}";
        $mikron = (float) ($newPart->mikron ?: 8);
        $area = (float) ($newPart->luas_dm2 ?: 0);
        $warna = trim((string) ($newPart->warna ?: 'Blue'));
        $spec = trim((string) ($newPart->spesifikasi ?: ($warna ? "{$warna} {$mikron} µm" : "Min. {$mikron} µm")));

        $flowRows = $this->defaultTrialFlowRows($line, $warna, $area, $mikron);

        return [
            'new_part_id' => $newPart->id,
            'code' => $newPart->code,
            'line' => $line,
            'line_label' => $lineLabel,
            'erp_meta' => [
                'connected' => false,
                'requested_date' => $dateStr,
                'lab_date' => null,
                'checksheet_date' => null,
                'matched_count' => 0,
            ],
            'trial' => [
                'saved' => false,
                'doc_no' => 'FES-AMK-1-004',
                'revision' => '00',
                'reason' => 'New Part',
                'date' => $dateStr,
                'quantity' => '40 pcs',
                'model' => $newPart->customer_code ?: '-',
                'weight' => '-',
                'remarks' => '-',
                'req_cust' => '-',
                'spec' => $spec,
                'drawing_image' => (is_string($newPart->drawing_ref) && str_starts_with($newPart->drawing_ref, 'uploads/')) ? $newPart->drawing_ref : null,
                'flow_rows' => $flowRows,
                'quality' => [
                    'appearance_ok' => '',
                    'appearance_ng' => '',
                    'appearance_remarks' => '',
                    'appearance_pic' => '',
                    'thickness_std' => "Min. {$mikron} micron",
                    'thickness_actual' => '',
                    'thickness_actual_2' => '',
                    'thickness_remarks' => '',
                    'thickness_pic' => '',
                    'sst_wr_std' => 'WR : 72 hours',
                    'sst_wr_actual' => '',
                    'sst_rr_std' => 'RR : 240 hours',
                    'sst_rr_actual' => '',
                    'sst_remarks' => '',
                    'sst_pic' => '',
                    'cass_std' => 'RR : -',
                    'cass_actual' => '',
                    'cass_actual_2' => '',
                    'cass_remarks' => '',
                    'cass_pic' => '',
                    'extra1_no' => '',
                    'extra1_item' => '',
                    'extra1_method' => '',
                    'extra1_std' => '',
                    'extra1_actual' => '',
                    'extra2_no' => '',
                    'extra2_item' => '',
                    'extra2_method' => '',
                    'extra2_std' => '',
                    'extra2_actual' => '',
                    'final_judgement' => '',
                    'comment' => '',
                ],
            ],
            'qcpc' => [
                'saved' => false,
                'doc_no' => 'Form 4.2-1D-4',
                'variant' => $warna ?: 'Standard',
                'cover' => $this->defaultQcpcCover($newPart, $line, $dateStr),
                'rows' => $this->buildQcpcRowsFromTrialFlow($flowRows, $line, $lineLabel, $warna),
            ],
            'approvals' => [
                'dibuat' => ['name' => null, 'approved_at' => null],
                'ka_eng_trial' => ['approved' => false, 'name' => null, 'role' => null, 'approved_at' => null, 'notes' => null],
                'ka_eng_qcpc' => ['approved' => false, 'name' => null, 'role' => null, 'approved_at' => null, 'notes' => null],
                'spv_quality' => ['signed' => false, 'name' => null, 'role' => null, 'judgement' => null, 'signature_image' => null, 'signature_hash' => null, 'signed_at' => null, 'notes' => null],
                'ka_qa' => ['name' => null, 'approved_at' => null],
                'ka_marketing' => ['name' => null, 'approved_at' => null],
            ],
        ];
    }

    /**
     * Tarik data aktual lab (`hasil_analisa` + `item_hasil_analisa`) dan checksheet
     * (`monitor_temperatures`, `checksheet_ampere`, `checksheet_ph`) dari `project_epindo`
     * pada tanggal trial (atau tanggal terdekat <= tanggal trial dalam 7 hari terakhir).
     *
     * @return array<string, mixed>
     */
    public function fetchErpMeasurements(string $line, string $dateStr): array
    {
        $result = [
            'connected' => false,
            'requested_date' => $dateStr,
            'lab_date' => null,
            'checksheet_date' => null,
            'lab_rows' => [],
            'temps' => [],
            'amperes' => [],
            'phs' => [],
            'raw_count' => 0,
        ];

        $aliases = self::LINE_ALIASES[strtoupper($line)] ?? [strtoupper($line)];

        try {
            $conn = MasterReplica::connection();
            $conn->getPdo();
            $result['connected'] = true;
        } catch (Throwable $e) {
            Log::warning("NewPartEngineeringService: koneksi replika master gagal: {$e->getMessage()}");

            return $result;
        }

        $targetDate = Carbon::parse($dateStr)->toDateString();
        $minLookback = Carbon::parse($dateStr)->subDays(7)->toDateString();

        // 1. Hasil Analisa Lab (hasil_analisa + item_hasil_analisa + proses_chemical)
        try {
            $labDate = $conn->table('hasil_analisa')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->whereDate('tgl', '<=', $targetDate)
                ->whereDate('tgl', '>=', $minLookback)
                ->max('tgl');

            if ($labDate) {
                $result['lab_date'] = Carbon::parse((string) $labDate)->toDateString();
                $sessionIds = $conn->table('hasil_analisa')
                    ->whereIn(DB::raw('UPPER(line)'), $aliases)
                    ->whereDate('tgl', $result['lab_date'])
                    ->pluck('id');

                if ($sessionIds->isNotEmpty()) {
                    $rows = $conn->table('item_hasil_analisa as i')
                        ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'i.id_proses')
                        ->whereIn('i.id_hasil_analisa', $sessionIds)
                        ->get([
                            'pc.nama_proses',
                            'i.chemical',
                            'i.satuan',
                            'i.std_min',
                            'i.std_max',
                            'i.hasil_analisa',
                        ]);

                    foreach ($rows as $r) {
                        if ($r->hasil_analisa === null || $r->hasil_analisa === '') {
                            continue;
                        }
                        $result['lab_rows'][] = [
                            'process' => (string) ($r->nama_proses ?? ''),
                            'chemical' => (string) ($r->chemical ?? ''),
                            'value' => (string) $r->hasil_analisa,
                            'unit' => (string) ($r->satuan ?? ''),
                            'std_min' => $r->std_min,
                            'std_max' => $r->std_max,
                        ];
                    }
                    $result['raw_count'] += count($result['lab_rows']);
                }
            }
        } catch (Throwable $e) {
            Log::warning("NewPartEngineeringService: query lab {$line} gagal: {$e->getMessage()}");
        }

        // 2. Checksheets (Temperature, Ampere, pH)
        $sources = [
            ['key' => 'temps', 'table' => 'monitor_temperatures', 'col' => 'temperature', 'unit' => '°C'],
            ['key' => 'amperes', 'table' => 'checksheet_ampere', 'col' => 'ampere', 'unit' => 'Ampere'],
            ['key' => 'phs', 'table' => 'checksheet_ph', 'col' => 'pH', 'unit' => ''],
        ];

        foreach ($sources as $src) {
            try {
                $csDate = $conn->table($src['table'])
                    ->whereIn(DB::raw('UPPER(line)'), $aliases)
                    ->whereNull('deleted_at')
                    ->whereDate('shift', '<=', $targetDate)
                    ->whereDate('shift', '>=', $minLookback)
                    ->max('shift');

                if (! $csDate) {
                    continue;
                }

                $csDateStr = Carbon::parse((string) $csDate)->toDateString();
                if (! $result['checksheet_date'] || $csDateStr > $result['checksheet_date']) {
                    $result['checksheet_date'] = $csDateStr;
                }

                $rows = $conn->table($src['table'].' as t')
                    ->leftJoin('analisa_dan_proses as a', 'a.id', '=', 't.id_analisa_proses')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'a.id_proses')
                    ->whereIn(DB::raw('UPPER(t.line)'), $aliases)
                    ->whereNull('t.deleted_at')
                    ->whereDate('t.shift', $csDateStr)
                    ->get([
                        DB::raw("t.{$src['col']} as nilai"),
                        'pc.nama_proses',
                        'a.chemical',
                    ]);

                foreach ($rows as $r) {
                    if ($r->nilai === null || $r->nilai === '') {
                        continue;
                    }
                    $result[$src['key']][] = [
                        'process' => (string) ($r->nama_proses ?? ''),
                        'chemical' => (string) ($r->chemical ?? ''),
                        'value' => (string) $r->nilai,
                        'unit' => $src['unit'],
                    ];
                }
                $result['raw_count'] += count($result[$src['key']]);
            } catch (Throwable $e) {
                Log::warning("NewPartEngineeringService: query {$src['table']} {$line} gagal: {$e->getMessage()}");
            }
        }

        return $result;
    }

    /**
     * Pasangkan hasil pengukuran ERP ke baris Trial Report & QCPC.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $erp
     * @return array<string, mixed>
     */
    private function applyErpToPayload(array $payload, array $erp, string $dateStr): array
    {
        $matched = 0;

        foreach ($payload['trial']['flow_rows'] as &$row) {
            $val = $this->findErpMatch($row['proses'] ?? '', $row['item_check'] ?? '', $erp);
            if ($val !== null) {
                $row['aktual'] = $val;
                $row['erp_source'] = $erp['lab_date'] ?: $erp['checksheet_date'] ?: $dateStr;
                $matched++;
            }
        }
        unset($row);

        foreach ($payload['qcpc']['rows'] as &$qrow) {
            $val = $this->findErpMatch($qrow['process_name'] ?? '', $qrow['process_control'] ?? '', $erp);
            if ($val !== null) {
                $qrow['actual_erp'] = $val;
                $matched++;
            }
        }
        unset($qrow);

        $payload['erp_meta'] = [
            'connected' => $erp['connected'],
            'requested_date' => $dateStr,
            'lab_date' => $erp['lab_date'],
            'checksheet_date' => $erp['checksheet_date'],
            'matched_count' => $matched,
            'raw_count' => $erp['raw_count'],
        ];

        return $payload;
    }

    /**
     * Pencocokan fuzzy nama proses + item check dengan hasil ERP.
     *
     * @param  array<string, mixed>  $erp
     */
    private function findErpMatch(string $processName, string $itemCheck, array $erp): ?string
    {
        $procNorm = $this->norm($processName);
        $itemNorm = $this->norm($itemCheck);

        // Temperature
        if (str_contains($itemNorm, 'temp') || str_contains($itemNorm, 'suhu')) {
            return $this->pickFromList($erp['temps'] ?? [], $procNorm, '');
        }

        // Ampere / Current Density
        if (str_contains($itemNorm, 'current') || str_contains($itemNorm, 'ampere') || str_contains($itemNorm, 'dencity')) {
            return $this->pickFromList($erp['amperes'] ?? [], $procNorm, '');
        }

        // pH
        if ($itemNorm === 'ph' || str_contains($itemNorm, 'ph')) {
            return $this->pickFromList($erp['phs'] ?? [], $procNorm, '');
        }

        // Chemical concentrations / Metal content from Lab
        if (
            str_contains($itemNorm, 'conc') ||
            str_contains($itemNorm, 'zinc') ||
            str_contains($itemNorm, 'zn') ||
            str_contains($itemNorm, 'fe') ||
            str_contains($itemNorm, 'ni') ||
            str_contains($itemNorm, 'naoh') ||
            str_contains($itemNorm, 'hcl') ||
            str_contains($itemNorm, 'cro3') ||
            str_contains($itemNorm, 'boric') ||
            str_contains($itemNorm, 'oil')
        ) {
            return $this->pickFromList($erp['lab_rows'] ?? [], $procNorm, $itemNorm);
        }

        return null;
    }

    /**
     * @param  list<array{process:string,chemical:string,value:string,unit:string}>  $list
     */
    private function pickFromList(array $list, string $procNorm, string $itemNorm): ?string
    {
        if (empty($list)) {
            return null;
        }

        $best = null;
        $bestScore = 0;

        foreach ($list as $entry) {
            $ep = $this->norm($entry['process']);
            $ec = $this->norm($entry['chemical']);
            $score = 0;

            if ($ep !== '' && $procNorm !== '') {
                if ($ep === $procNorm) {
                    $score += 10;
                } elseif (str_contains($procNorm, $ep) || str_contains($ep, $procNorm)) {
                    $score += 6;
                } else {
                    foreach (['degreas', 'anodic1', 'anodic2', 'anodic', 'cathodic', 'pickling1', 'pickling2', 'pickling', 'neutralhcl', 'neutralnaoh', 'plating', 'zinc', 'nickel', 'chrome', 'activ', 'black', 'blue', 'yellow', 'seal', 'oven', 'strip', 'etch'] as $kw) {
                        if (str_contains($procNorm, $kw) && (str_contains($ep, $kw) || str_contains($ec, $kw))) {
                            $score += 5;
                            break;
                        }
                    }
                }
            }

            if ($itemNorm !== '' && $ec !== '') {
                if (str_contains($itemNorm, 'zn') || str_contains($itemNorm, 'zinc')) {
                    if (str_contains($ec, 'zn') || str_contains($ec, 'zinc')) {
                        $score += 6;
                    }
                } elseif (str_contains($itemNorm, 'fe')) {
                    if (str_contains($ec, 'fe') || str_contains($ec, 'iron')) {
                        $score += 6;
                    }
                } elseif (str_contains($itemNorm, 'naoh')) {
                    if (str_contains($ec, 'naoh') || str_contains($ec, 'caustic')) {
                        $score += 6;
                    }
                } elseif (str_contains($itemNorm, 'ni')) {
                    if (str_contains($ec, 'ni') || str_contains($ec, 'nickel')) {
                        $score += 6;
                    }
                } elseif (str_contains($itemNorm, 'oil')) {
                    if (str_contains($ec, 'oil') || str_contains($ec, 'minyak')) {
                        $score += 6;
                    }
                } elseif (str_contains($itemNorm, 'conc')) {
                    $score += 2;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $entry;
            }
        }

        if (! $best || $bestScore < 5) {
            return null;
        }

        $unit = trim($best['unit']);

        return trim($best['value'].($unit !== '' ? ' '.$unit : ''));
    }

    private function norm(string $text): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($text)) ?? '';
    }

    /**
     * Template Flow Part Process (Hal 1/2 FES-AMK-1-004) sesuai line produksi.
     *
     * @return list<array{no:int,proses:string,item_check:string,standar:string,aktual:string,keterangan:string,erp_source:?string}>
     */
    private function defaultTrialFlowRows(string $line, string $warna, float $area, float $micron = 8): array
    {
        $chromateTitle = match (true) {
            str_contains(strtolower($warna), 'black') => 'CHROMATE BLACK TRIVALENT',
            str_contains(strtolower($warna), 'yellow') => 'CHROMATE YELLOW TRIVALENT',
            default => 'CHROMATE BLUE TRIVALENT',
        };

        $r = fn (int $no, string $proses, string $item, string $std, string $akt = '', string $ket = '') => [
            'no' => $no,
            'proses' => $proses,
            'item_check' => $item,
            'standar' => $std,
            'aktual' => $akt,
            'keterangan' => $ket,
            'erp_source' => null,
        ];

        $cbdStd = $this->computeCbdLoadingStandard($line, $area, $micron);
        $stdQty = $cbdStd['qty_std'];
        $stdDm = $cbdStd['dm2_std'];
        $aktDm = $area > 0 ? number_format(min(150, max(10, $area * 40)), 1, ',', '.').' dm²/Hgr' : '';

        if ($line === 'PN1') {
            return [
                $r(1, 'LOADING', '- Quantity/Hgr', $stdQty, ''),
                $r(1, 'LOADING', '- Dm²/Hgr', $stdDm, $aktDm),
                $r(2, 'DEGREASING', '- Time', '4,5 - 5,5 minutes', '5,0 minutes'),
                $r(2, 'DEGREASING', '- Temperature', '50 - 70 °C', ''),
                $r(2, 'DEGREASING', '- Conc. Chemical', '60 - 80 g/L', ''),
                $r(3, 'ANODIC 1', '- Time', '4,5 - 5,5 minutes', '5,0 minutes'),
                $r(3, 'ANODIC 1', '- Temperature', '50 - 70 °C', ''),
                $r(3, 'ANODIC 1', '- Current Density', '400 - 500 A/Hgr', ''),
                $r(4, 'CATHODIC', '- Time', '2,0 - 3,0 minutes', '2,5 minutes'),
                $r(4, 'CATHODIC', '- Temperature', '50 - 70 °C', ''),
                $r(4, 'CATHODIC', '- Current Density', '350 - 450 A/Hgr', ''),
                $r(5, 'ANODIC 2', '- Time', '2,0 - 3,0 minutes', '2,5 minutes'),
                $r(5, 'ANODIC 2', '- Current Density', '400 - 500 A/Hgr', ''),
                $r(6, 'ACTIVATION', '- Time', '30 - 60 seconds', '45 seconds'),
                $r(6, 'ACTIVATION', '- Conc. Chemical (H2SO4)', '40 - 60 mL/L', ''),
                $r(7, 'SEMI BRIGHT NICKEL', '- Time', '15 - 20 minutes', '18 minutes'),
                $r(7, 'SEMI BRIGHT NICKEL', '- Temperature', '50 - 55 °C', ''),
                $r(7, 'SEMI BRIGHT NICKEL', '- pH', '3,8 - 4,4', ''),
                $r(7, 'SEMI BRIGHT NICKEL', '- Ni2+ Content', '70 - 85 g/L', ''),
                $r(8, 'BRIGHT NICKEL', '- Time', '15 - 20 minutes', '18 minutes'),
                $r(8, 'BRIGHT NICKEL', '- Temperature', '50 - 55 °C', ''),
                $r(8, 'BRIGHT NICKEL', '- pH', '3,8 - 4,4', ''),
                $r(8, 'BRIGHT NICKEL', '- Ni2+ Content', '70 - 85 g/L', ''),
                $r(9, 'CHROME PLATING', '- Time', '2 - 4 minutes', '3 minutes'),
                $r(9, 'CHROME PLATING', '- Temperature', '40 - 45 °C', ''),
                $r(9, 'CHROME PLATING', '- Conc. CrO3', '230 - 260 g/L', ''),
                $r(10, 'OVEN / BAKING', '- Temperature', '70 - 90 °C', ''),
                $r(10, 'OVEN / BAKING', '- Time', '10 - 15 minutes', '13 minutes'),
            ];
        }

        if ($line === 'PBR') {
            return [
                $r(1, 'LOADING BARREL', '- Quantity/Barrel', $stdQty, ''),
                $r(1, 'LOADING BARREL', '- Dm²/Barrel', $stdDm, ''),
                $r(2, 'PRE DEGREASING', '- Temperature', '50 - 70 °C', ''),
                $r(2, 'PRE DEGREASING', '- Conc. Chemical', '60 - 90 g/L', ''),
                $r(3, 'DEGREASING', '- Time', '8 - 10 minutes', '9 minutes'),
                $r(3, 'DEGREASING', '- Temperature', '50 - 70 °C', ''),
                $r(3, 'DEGREASING', '- Conc. Chemical', '70 - 90 g/L', ''),
                $r(4, 'PICKLING', '- Time', '8 - 12 minutes', '10 minutes'),
                $r(4, 'PICKLING', '- Conc. Chemical (HCl)', '350 - 500 mL/L', ''),
                $r(5, 'ELEKTRO DEGREASING', '- Temperature', '50 - 70 °C', ''),
                $r(5, 'ELEKTRO DEGREASING', '- Conc. Chemical', '70 - 90 g/L', ''),
                $r(5, 'ELEKTRO DEGREASING', '- Current Density', '350 - 500 A/Barrel', ''),
                $r(6, 'ZINC PLATING', '- Time', '35 - 45 minutes', '40 minutes'),
                $r(6, 'ZINC PLATING', '- Temperature', '26 - 32 °C', ''),
                $r(6, 'ZINC PLATING', '- Conc. NaOH', '120 - 140 g/L', ''),
                $r(6, 'ZINC PLATING', '- Zinc Metal', '10 - 13 g/L', ''),
                $r(7, 'ACTIVASI', '- Conc. HNO3', '5 - 10 mL/L', ''),
                $r(8, $chromateTitle, '- Time', '40 - 90 seconds', '50 seconds'),
                $r(8, $chromateTitle, '- pH', '1,8 - 2,4', ''),
                $r(8, $chromateTitle, '- Zn2+ Content', 'Maks. 10 g/L', ''),
                $r(9, 'SEALING', '- pH', '3,7 - 4,8', ''),
                $r(10, 'SPIN DRYER / OVEN', '- Temperature', '60 - 80 °C', ''),
            ];
        }

        if ($line === 'PHC') {
            return [
                $r(1, 'LOADING', '- Quantity/Jig', 'As Standard Loading', ''),
                $r(2, 'DEGREASING', '- Temperature', '50 - 70 °C', ''),
                $r(2, 'DEGREASING', '- Conc. Chemical', '60 - 90 g/L', ''),
                $r(3, 'PICKLING', '- Conc. Chemical', '300 - 450 mL/L', ''),
                $r(4, 'HOT ANODIC', '- Temperature', '50 - 65 °C', ''),
                $r(4, 'HOT ANODIC', '- Current Density', 'As Standard', ''),
                $r(5, 'ETCHING', '- Time', '2 - 5 minutes', '3 minutes'),
                $r(5, 'ETCHING', '- Conc. CrO3', '200 - 260 g/L', ''),
                $r(6, 'HARD CHROME PLATING', '- Time', 'As Target Micron', ''),
                $r(6, 'HARD CHROME PLATING', '- Temperature', '50 - 55 °C', ''),
                $r(6, 'HARD CHROME PLATING', '- Conc. CrO3', '240 - 260 g/L', ''),
                $r(6, 'HARD CHROME PLATING', '- Current Density', '30 - 50 A/dm²', ''),
                $r(7, 'BAKING / OVEN', '- Temperature', '180 - 200 °C', ''),
            ];
        }

        if ($line === 'PEN') {
            return [
                $r(1, 'LOADING', '- Quantity/Rack', 'As Standard Loading', ''),
                $r(2, 'DEGREASING 1-3', '- Temperature', '50 - 70 °C', ''),
                $r(2, 'DEGREASING 1-3', '- Conc. Chemical', '60 - 80 g/L', ''),
                $r(3, 'ANODIC DEGREASING', '- Temperature', '50 - 70 °C', ''),
                $r(3, 'ANODIC DEGREASING', '- Current Density', 'As Standard', ''),
                $r(4, 'PICKLING', '- Conc. Chemical', '300 - 450 mL/L', ''),
                $r(5, 'ACTIVATION', '- Time', '30 - 60 seconds', '45 seconds'),
                $r(6, 'EN PLATING', '- Temperature', '85 - 92 °C', ''),
                $r(6, 'EN PLATING', '- pH', '4,5 - 5,0', ''),
                $r(6, 'EN PLATING', '- Ni2+ Content', '5,0 - 6,5 g/L', ''),
                $r(7, 'PASSIVATION', '- Time', '1 - 2 minutes', '1,5 minutes'),
                $r(8, 'OVEN / DRYING', '- Temperature', '70 - 90 °C', ''),
            ];
        }

        // Default: PZ6 (dan PZIR) mengikuti template Excel resmi FES-AMK-1-004 Line Zinc Rack 6
        return [
            $r(1, 'LOADING', '- Quantity/Hgr', $stdQty, ''),
            $r(1, 'LOADING', '- Dm²/Hgr', $stdDm, $aktDm),
            $r(2, 'DEGREASING', '- Time', '4,5 - 5,5 minutes', '5,0 minutes'),
            $r(2, 'DEGREASING', '- Temperature', '50 - 70 °C', ''),
            $r(2, 'DEGREASING', '- Conc. Chemical', '70 - 90 g/L', ''),
            $r(3, 'ANODIC 1', '- Time', '4,5 - 5,5 minutes', '5,0 minutes'),
            $r(3, 'ANODIC 1', '- Temperature', '50 - 70 °C', ''),
            $r(3, 'ANODIC 1', '- Conc. Chemical', '70 - 90 g/L', ''),
            $r(3, 'ANODIC 1', '- Current Density', '450 - 550 A/Hgr', ''),
            $r(4, 'PICKLING 1', '- Time', '2,0 - 3,0 minutes', '2,5 minutes'),
            $r(4, 'PICKLING 1', '- Conc. Chemical', '400 - 500 mL/L', ''),
            $r(5, 'PICKLING 2', '- Time', '4,5 - 5,5 minutes', '5,0 minutes'),
            $r(5, 'PICKLING 2', '- Conc. Chemical', '400 - 500 mL/L', ''),
            $r(6, 'CATHODIC', '- Time', '2,0 - 3,0 minutes', '2,5 minutes'),
            $r(6, 'CATHODIC', '- Temperature', '50 - 70 °C', ''),
            $r(6, 'CATHODIC', '- Conc. Chemical', '70 - 90 g/L', ''),
            $r(6, 'CATHODIC', '- Current Density', '350 - 450 A/Hgr', ''),
            $r(7, 'ANODIC 2', '- Time', '2,0 - 3,0 minutes', '2,5 minutes'),
            $r(7, 'ANODIC 2', '- Temperature', '50 - 70 °C', ''),
            $r(7, 'ANODIC 2', '- Conc. Chemical', '70 - 90 g/L', ''),
            $r(7, 'ANODIC 2', '- Current Density', '450 - 550 A/Hgr', ''),
            $r(8, 'NEUTRAL (HCL)', '- Time', '10 - 30 seconds', '15 seconds'),
            $r(8, 'NEUTRAL (HCL)', '- Conc. Chemical', '60 - 90 mL/L', ''),
            $r(9, 'ULTRASONIC 1', '- Time', '2,0 - 3,0 minutes', '2,5 minutes'),
            $r(9, 'ULTRASONIC 1', '- Frequency', '26,6 - 29,4 kHz', '28 kHz'),
            $r(10, 'NEUTRAL (NaOH)', '- Time', '10 - 30 seconds', '15 seconds'),
            $r(10, 'NEUTRAL (NaOH)', '- Conc. Chemical', '30 - 50 g/L', ''),
            $r(11, 'ZINC PLATING', '- Time', '25,0 - 27,0 minutes', '26 minutes'),
            $r(11, 'ZINC PLATING', '- Current Density', '1,0 - 2,5 A/dm²', ''),
            $r(11, 'ZINC PLATING', '- Temperature', '26 - 32 °C', ''),
            $r(11, 'ZINC PLATING', '- Conc. Chemical (NaOH)', '126 - 138 g/L', ''),
            $r(11, 'ZINC PLATING', '- Zinc Metal', '10,5 - 11,5 g/L', ''),
            $r(12, 'ULTRASONIC 2', '- Time', '2,0 - 3,0 minutes', '2,5 minutes'),
            $r(12, 'ULTRASONIC 2', '- Frequency', '26,6 - 29,4 kHz', '28 kHz'),
            $r(13, 'ACTIVASI', '- Time', '10 - 20 seconds', '15 seconds'),
            $r(13, 'ACTIVASI', '- Conc. Chemical (HNO3)', '5 - 10 mL/L', ''),
            $r(14, $chromateTitle, '- Time', '40 - 90 seconds', '50 seconds'),
            $r(14, $chromateTitle, '- Conc. Chemical', '90 - 150 mL/L', ''),
            $r(14, $chromateTitle, '- pH', '1,8 - 2,3', ''),
            $r(14, $chromateTitle, '- Zn2+ Content', 'Maks. 10 g/L', ''),
            $r(14, $chromateTitle, '- Fe2+ Content', 'Maks. 500 ppm', ''),
            $r(15, 'SEALING', '- Time', '10 - 20 seconds', '15 seconds'),
            $r(15, 'SEALING', '- Conc. Chemical', '75 - 200 mL/L', ''),
            $r(15, 'SEALING', '- pH', '3,7 - 4,8', ''),
            $r(16, 'DEWATERING', '- Time', '2,0 - 3,0 minutes', '2,5 minutes'),
            $r(16, 'DEWATERING', '- Air Blower', 'Fan On', 'On'),
            $r(17, 'OVEN', '- Time', '10 - 15 minutes', '13 minutes'),
            $r(17, 'OVEN', '- Temperature', '60 - 80 °C', ''),
            $r(17, 'OVEN', '- Air Blower', 'Fan On', 'On'),
        ];
    }

    /**
     * Default data Sampul QCPC (Cover — Form 4.2-1D-4) sesuai part yang ditrial.
     *
     * @return array<string, mixed>
     */
    public function defaultQcpcCover(MarketingNewPart $newPart, string $line, string $dateStr): array
    {
        return [
            'title' => 'DRAFT QUALITY CONTROL PROCESS CHART',
            'validation_date' => Carbon::parse($dateStr)->format('l, F j, Y'),
            'document_number' => "ESOS-{$line}-7.5-28-2-001",
            'page_label' => '1 of 5',
            'contacts' => [
                'Marketing' => '',
                'Quality Assurance' => '',
                'Cust. Service Officer' => '',
                'Production' => '',
                'Engineering' => '',
            ],
            'revisions' => [
                [
                    'rev' => '00',
                    'content' => "New Part Trial: {$newPart->part_name} ({$newPart->code})",
                    'date' => $dateStr,
                    'approval' => '',
                ],
                ['rev' => '', 'content' => '', 'date' => '', 'approval' => ''],
                ['rev' => '', 'content' => '', 'date' => '', 'approval' => ''],
                ['rev' => '', 'content' => '', 'date' => '', 'approval' => ''],
                ['rev' => '', 'content' => '', 'date' => '', 'approval' => ''],
            ],
        ];
    }

    /**
     * Bangun baris QCPC dengan PROCESS NAME yang mengikuti persis urutan & nama kolom Proses pada Trial Report.
     *
     * @param  list<array<string, mixed>>  $trialFlowRows
     * @param  list<array<string, mixed>>  $existingQcpcRows
     * @return list<array<string, mixed>>
     */
    public function buildQcpcRowsFromTrialFlow(
        array $trialFlowRows,
        string $line,
        string $lineLabel,
        string $warna,
        array $existingQcpcRows = []
    ): array {
        $templateRows = $this->defaultQcpcRows($line, $lineLabel, $warna);
        $pool = ! empty($existingQcpcRows) ? array_merge($existingQcpcRows, $templateRows) : $templateRows;

        $findTemplateMeta = function (string $procName, string $itemCheck) use ($pool): ?array {
            $pNorm = $this->norm($procName);
            $iNorm = $this->norm($itemCheck);
            $best = null;
            $bestScore = 0;

            foreach ($pool as $cand) {
                $cp = $this->norm((string) ($cand['process_name'] ?? ''));
                $ci = $this->norm((string) ($cand['process_control'] ?? ''));
                $score = 0;

                if ($cp === $pNorm && $pNorm !== '') {
                    $score += 12;
                } elseif ($cp !== '' && $pNorm !== '' && (str_contains($cp, $pNorm) || str_contains($pNorm, $cp))) {
                    $score += 7;
                } else {
                    foreach (['loading', 'degreas', 'anodic1', 'anodic2', 'anodic', 'pickling', 'cathodic', 'neutralhcl', 'neutralnaoh', 'neutral', 'ultrasonic', 'zincplating', 'nickel', 'chrome', 'activ', 'chromate', 'seal', 'dewater', 'oven'] as $kw) {
                        if (str_contains($pNorm, $kw) && str_contains($cp, $kw)) {
                            $score += 5;
                            break;
                        }
                    }
                }

                if ($score > 0 && $iNorm !== '' && $ci !== '') {
                    if ($ci === $iNorm || str_contains($ci, $iNorm) || str_contains($iNorm, $ci)) {
                        $score += 6;
                    } else {
                        foreach (['time', 'temp', 'conc', 'current', 'ampere', 'ph', 'zn', 'zinc', 'fe', 'ni', 'freq', 'blower', 'qty', 'quantity', 'dm'] as $ikw) {
                            if (str_contains($iNorm, $ikw) && str_contains($ci, $ikw)) {
                                $score += 4;
                                break;
                            }
                        }
                    }
                }

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $cand;
                }
            }

            return $bestScore >= 5 ? $best : null;
        };

        $out = [];
        $stepNo = 0;

        // 1. Incoming Part Inspection di awal (jika belum ada di Trial Flow)
        $hasIncoming = collect($trialFlowRows)->contains(fn ($r) => str_contains(strtoupper((string) ($r['proses'] ?? '')), 'INCOMING'));
        if (! $hasIncoming) {
            $stepNo++;
            $out[] = [
                'no' => $stepNo,
                'process_name' => 'INCOMING PART INSPECTION',
                'equipment' => '-',
                'product_control' => 'Quantity & Quality',
                'process_control' => 'No Rusty / No Dented',
                'standard' => 'Standard/box · Visual OK',
                'actual_erp' => '',
                'frequency' => 'Once/box · 5-10 pcs/lot',
                'inspector' => 'Opr. QC Inc.',
                'record_sheet' => 'EAISY Program',
                'instrument' => 'Digital scales / Visual',
                'action_method' => 'Conf. / Return to cust.',
                'responsibility' => 'Incoming & QA Spv.',
                'remarks' => 'C: Confirmation & Return',
            ];
        }

        // 2. Semua proses mengikuti persis urutan & nama kolom Proses dari Trial Report
        $grouped = [];
        foreach ($trialFlowRows as $r) {
            $pName = trim((string) ($r['proses'] ?? ''));
            if ($pName === '') {
                continue;
            }
            $gKey = ($r['no'] ?? '').'|'.$pName;
            if (! isset($grouped[$gKey])) {
                $grouped[$gKey] = ['proses' => $pName, 'items' => []];
            }
            $grouped[$gKey]['items'][] = $r;
        }

        foreach ($grouped as $grp) {
            $stepNo++;
            $pName = $grp['proses'];
            $isLoading = str_contains(strtoupper($pName), 'LOADING');
            foreach ($grp['items'] as $r) {
                $itemLabel = (string) ($r['item_check'] ?? '-');
                $stdVal = (string) ($r['standar'] ?? '');
                $meta = $findTemplateMeta($pName, $itemLabel);

                $out[] = [
                    'no' => $stepNo,
                    'process_name' => $pName,
                    'equipment' => $lineLabel,
                    'product_control' => $isLoading ? 'Qty/Jig & Quality' : ($meta['product_control'] ?? '-'),
                    'process_control' => $itemLabel,
                    'standard' => $stdVal !== '' ? $stdVal : ($meta['standard'] ?? '-'),
                    'actual_erp' => '',
                    'frequency' => $meta['frequency'] ?? 'Once/shift',
                    'inspector' => $meta['inspector'] ?? 'Line Leader',
                    'record_sheet' => $meta['record_sheet'] ?? 'CS. '.ucwords(strtolower($pName)),
                    'instrument' => $meta['instrument'] ?? 'Visual / Gauge',
                    'action_method' => $meta['action_method'] ?? 'Adjustment',
                    'responsibility' => $meta['responsibility'] ?? 'Line Spv.',
                    'remarks' => $meta['remarks'] ?? "ESOS-{$line}",
                ];
            }
        }

        // 3. Unloading & Final Inspection di akhir (jika belum ada di Trial Flow)
        $hasUnloading = collect($trialFlowRows)->contains(fn ($r) => str_contains(strtoupper((string) ($r['proses'] ?? '')), 'UNLOADING'));
        if (! $hasUnloading) {
            $stepNo++;
            $out[] = [
                'no' => $stepNo,
                'process_name' => 'UNLOADING',
                'equipment' => $lineLabel,
                'product_control' => 'Quality',
                'process_control' => 'Parts Handling',
                'standard' => 'Use Clean Gloves · No Fall',
                'actual_erp' => '',
                'frequency' => 'Once/4hours',
                'inspector' => 'Line Leader',
                'record_sheet' => 'CS. Unloading',
                'instrument' => 'Visual',
                'action_method' => 'Warning',
                'responsibility' => 'Line Spv.',
                'remarks' => '',
            ];
        }

        $hasFinal = collect($trialFlowRows)->contains(fn ($r) => str_contains(strtoupper((string) ($r['proses'] ?? '')), 'INSPECTION') && ! str_contains(strtoupper((string) ($r['proses'] ?? '')), 'INCOMING'));
        if (! $hasFinal) {
            $stepNo++;
            $out[] = [
                'no' => $stepNo,
                'process_name' => 'FINAL INSPECTION',
                'equipment' => 'INSPECTION',
                'product_control' => 'Appearance, Thickness, SST',
                'process_control' => 'Ref. Std Customer',
                'standard' => 'As Inspection Std / SST',
                'actual_erp' => '',
                'frequency' => 'Each part / Once per lot',
                'inspector' => 'Insp. Leader / QA',
                'record_sheet' => 'EAISY / Thick. / SST Report',
                'instrument' => 'Visual / Thick. Meter / SST',
                'action_method' => 'Conf. to Prod. / Replating',
                'responsibility' => 'QC & QA Spv.',
                'remarks' => 'n = 3 pcs · R: Replating',
            ];
        }

        return $out;
    }

    /**
     * Template QCPC (Form 4.2-1D-4) sesuai line produksi.
     *
     * @return list<array<string, mixed>>
     */
    private function defaultQcpcRows(string $line, string $lineLabel, string $warna): array
    {
        $q = fn (
            int $no,
            string $proc,
            string $equip,
            string $prodCtrl,
            string $procCtrl,
            string $std,
            string $freq,
            string $insp,
            string $rec,
            string $inst,
            string $act,
            string $resp,
            string $rem = ''
        ) => [
            'no' => $no,
            'process_name' => $proc,
            'equipment' => $equip,
            'product_control' => $prodCtrl,
            'process_control' => $procCtrl,
            'standard' => $std,
            'actual_erp' => '',
            'frequency' => $freq,
            'inspector' => $insp,
            'record_sheet' => $rec,
            'instrument' => $inst,
            'action_method' => $act,
            'responsibility' => $resp,
            'remarks' => $rem,
        ];

        $isBlackChromate = str_contains(strtolower($warna), 'black');
        $isYellowChromate = str_contains(strtolower($warna), 'yellow');
        $chromateName = match (true) {
            $isBlackChromate => 'BLACK CHROMATING (Volume : 900 liter)',
            $isYellowChromate => 'YELLOW CHROMATING (Volume : 900 liter)',
            default => 'BLUE CHROMATING (Volume : 900 liter)',
        };
        $chromatePhStd = $isBlackChromate ? '1,8 - 2,3' : ($isYellowChromate ? '1,8 - 2,4' : '2,0 - 2,5');
        $chromateZnStd = $isBlackChromate ? 'Maximum 10 gr/ltr' : 'Maximum 15 gr/ltr';
        $chromateFeStd = $isBlackChromate ? 'Maximum 500 ppm' : 'Maximum 150 ppm';

        $platingStep = match ($line) {
            'PN1' => [
                $q(10, 'SEMI BRIGHT & BRIGHT NICKEL', $lineLabel, '-', 'Temperature', '50 - 55 °C', 'Once/4hours', 'Line Leader', 'CS. Plating', 'Thermometer', 'Adjustment', 'Line Spv.', "ESOS-{$line}"),
                $q(10, 'SEMI BRIGHT & BRIGHT NICKEL', $lineLabel, '-', 'pH', '3,8 - 4,4', 'Once/4hours', 'Line Leader', 'CS. Plating', 'pH Display', 'Adjustment', 'Line Spv.'),
                $q(10, 'SEMI BRIGHT & BRIGHT NICKEL', $lineLabel, '-', 'Conc. Ni2+', '70 - 85 g/L', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
                $q(11, 'CHROME PLATING', $lineLabel, '-', 'Conc. CrO3', '230 - 260 g/L', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
            ],
            'PHC' => [
                $q(10, 'HARD CHROME PLATING', $lineLabel, '-', 'Temperature', '50 - 55 °C', 'Once/4hours', 'Line Leader', 'CS. Plating', 'Thermometer', 'Adjustment', 'Line Spv.', "ESOS-{$line}"),
                $q(10, 'HARD CHROME PLATING', $lineLabel, '-', 'Conc. CrO3', '240 - 260 g/L', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
                $q(10, 'HARD CHROME PLATING', $lineLabel, '-', 'Current Density', '30 - 50 A/dm²', 'Once/4hours', 'Line Leader', 'CS. Plating', 'Ampere Display', 'Adjustment', 'Line Spv.'),
            ],
            'PEN' => [
                $q(10, 'ELECTROLESS NICKEL PLATING', $lineLabel, '-', 'Temperature', '85 - 92 °C', 'Once/4hours', 'Line Leader', 'CS. Plating', 'Thermometer', 'Adjustment', 'Line Spv.', "ESOS-{$line}"),
                $q(10, 'ELECTROLESS NICKEL PLATING', $lineLabel, '-', 'pH', '4,5 - 5,0', 'Once/4hours', 'Line Leader', 'CS. Plating', 'pH Display', 'Adjustment', 'Line Spv.'),
                $q(10, 'ELECTROLESS NICKEL PLATING', $lineLabel, '-', 'Conc. Ni2+', '5,0 - 6,5 g/L', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
            ],
            default => array_merge([
                $q(10, 'ZINC PLATING (Volume : 10.850 liter)', $lineLabel, '-', '- Time', '26,0 - 28,6 minutes', 'Once/month', 'Mtc Opr.', 'Verification report', 'Stop Watch', 'Adjustment', 'Dept. Head', "ESOS-{$line}"),
                $q(10, 'ZINC PLATING (Volume : 10.850 liter)', $lineLabel, '-', '- Current Density', '442 - 488 A/Hgr', 'Once/4hours', 'Line Leader', 'CS. Plating', 'Ampere Display', 'Adjustment', 'Line Spv.'),
                $q(10, 'ZINC PLATING (Volume : 10.850 liter)', $lineLabel, '-', '- Temperature', '26 - 32 °C', 'Once/4hours', 'Line Leader', 'CS. Plating', 'Thermometer', 'Adjustment', 'Line Spv.'),
                $q(10, 'ZINC PLATING (Volume : 10.850 liter)', $lineLabel, '-', '- Conc. Zn2+', '11 - 13 gr/l', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
                $q(10, 'ZINC PLATING (Volume : 10.850 liter)', $lineLabel, '-', '- Conc. NaOH', '130 - 140 gr/l', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
                $q(11, 'ACTIVATION (Volume : 740 liter)', $lineLabel, '-', '- Conc. Solution (HNO3)', '5 - 15 ml/ltr', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
                $q(12, $chromateName, $lineLabel, '-', '- Time', $isBlackChromate ? '40 - 90 seconds' : '35 - 45 seconds', 'Once/month', 'Mtc Opr.', 'Verification report', 'Stop Watch', 'Adjustment', 'Dept. Head', "ESOS-{$line}"),
                $q(12, $chromateName, $lineLabel, '-', '- pH', $chromatePhStd, 'Once/4hours', 'Line Leader', 'CS. Chromating', 'pH Display', 'Adjustment', 'Line Spv.'),
                $q(12, $chromateName, $lineLabel, '-', '- Content Zn2+', $chromateZnStd, 'Once/week', 'Analyst', 'Report Analysis', 'Titration', 'Renewal', 'Lab. & Line Spv.'),
                $q(12, $chromateName, $lineLabel, '-', '- Content Fe2+', $chromateFeStd, 'Once/week', 'Analyst', 'Report Analysis', 'Fe paper', 'Renewal', 'Lab. & Line Spv.'),
            ], $isBlackChromate ? [
                $q(13, 'SEALING (Post Dip Black)', $lineLabel, '-', '- Time', '10 - 20 seconds', 'Once/month', 'Mtc Opr.', 'Verification report', 'Stop Watch', 'Adjustment', 'Dept. Head', "ESOS-{$line}"),
                $q(13, 'SEALING (Post Dip Black)', $lineLabel, '-', '- Conc. Solution', '75 - 200 ml/ltr', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
                $q(13, 'SEALING (Post Dip Black)', $lineLabel, '-', '- pH', '3,7 - 4,8', 'Once/4hours', 'Line Leader', 'CS. Sealing', 'pH Display', 'Adjustment', 'Line Spv.'),
            ] : []),
        };

        return array_merge([
            $q(1, 'INCOMING PART INSPECTION', '-', 'Quantity & Quality', 'No Rusty / No Dented', 'Standard/box · Visual OK', 'Once/box · 5-10 pcs/lot', 'Opr. QC Inc.', 'EAISY Program', 'Digital scales / Visual', 'Conf. / Return to cust.', 'Incoming & QA Spv.', 'C: Confirmation & Return'),
            $q(2, 'LOADING', $lineLabel, 'Qty/Jig & Quality', 'Jig Coating & Hook', 'As Standard Loading', 'Once/shift', 'Operator', 'EAISY / CS. Jig', 'Manual Count / Visual', 'Count Again / Change Over', 'Line Leader', "ESOS-{$line}"),
            $q(3, 'DEGREASING (Vol. 1.740 L)', $lineLabel, '-', 'Time', '4,5 - 5,5 minutes', 'Once/month', 'Mtc Opr.', 'Verification report', 'Stop Watch', 'Adjustment', 'Dept. Head', "ESOS-{$line}"),
            $q(3, 'DEGREASING (Vol. 1.740 L)', $lineLabel, '-', 'Temperature', '50 - 70 °C', 'Once/4hours', 'Line Leader', 'CS. Degreasing', 'Thermometer', 'Adjustment', 'Line Spv.'),
            $q(3, 'DEGREASING (Vol. 1.740 L)', $lineLabel, '-', 'Conc. Solution', '70 - 90 gr/L', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
            $q(3, 'DEGREASING (Vol. 1.740 L)', $lineLabel, '-', 'Conc. Oil Content', 'Maks. 5%', 'Once/week', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
            $q(4, 'ANODIC 1 (Vol. 2.200 L)', $lineLabel, '-', 'Temperature', '50 - 70 °C', 'Once/4hours', 'Line Leader', 'CS. Anodic 1', 'Thermometer', 'Adjustment', 'Line Spv.', "ESOS-{$line}"),
            $q(4, 'ANODIC 1 (Vol. 2.200 L)', $lineLabel, '-', 'Current Density', '428 - 473 A/Hgr', 'Once/4hours', 'Line Leader', 'CS. Anodic 1', 'Ampere Display', 'Adjustment', 'Line Spv.'),
            $q(4, 'ANODIC 1 (Vol. 2.200 L)', $lineLabel, '-', 'Conc. Solution', '70 - 90 gr/L', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
            $q(5, 'PICKLING (Vol. 1.950 L)', $lineLabel, '-', 'Conc. Solution (HCl)', '350 - 450 mL/L', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.', "ESOS-{$line}"),
            $q(6, 'CATHODIC (Vol. 1.950 L)', $lineLabel, '-', 'Temperature', '50 - 70 °C', 'Once/4hours', 'Line Leader', 'CS. Cathodic', 'Thermometer', 'Adjustment', 'Line Spv.'),
            $q(6, 'CATHODIC (Vol. 1.950 L)', $lineLabel, '-', 'Current Density', '428 - 473 A/Hgr', 'Once/4hours', 'Line Leader', 'CS. Cathodic', 'Ampere Display', 'Adjustment', 'Line Spv.'),
            $q(7, 'ANODIC 2 (Vol. 1.950 L)', $lineLabel, '-', 'Temperature', '50 - 70 °C', 'Once/4hours', 'Line Leader', 'CS. Anodic 2', 'Thermometer', 'Adjustment', 'Line Spv.'),
            $q(7, 'ANODIC 2 (Vol. 1.950 L)', $lineLabel, '-', 'Current Density', '428 - 473 A/Hgr', 'Once/4hours', 'Line Leader', 'CS. Anodic 2', 'Ampere Display', 'Adjustment', 'Line Spv.'),
            $q(8, 'NEUTRAL HCL & NaOH', $lineLabel, '-', 'Conc. Solution', 'HCl 60-90 mL/L · NaOH 30-90 g/L', 'Once/2day', 'Analyst', 'Report Analysis', 'Titration', 'Adjustment', 'Lab. & Line Spv.'),
            $q(9, 'ULTRASONIC 1 & 2', $lineLabel, '-', 'Frequency', '26,6 - 29,4 kHz', 'Once/shift', 'Line Leader', 'CS. Ultrasonic', 'Visual', 'Adjustment', 'Line Spv.'),
        ], $platingStep, [
            $q(13, 'DEWATERING', $lineLabel, '-', 'Air Blower', 'Fan On · Area Clean', 'Once/shift', 'Line Leader', 'CS. Dewatering', 'Visual', 'Adjustment', 'Line Spv.'),
            $q(14, 'OVEN / DRYING', $lineLabel, '-', 'Temperature', '70 - 90 °C', 'Once/4hours', 'Line Leader', 'CS. Drying', 'Temp. Display', 'Adjustment', 'Mtc & Line Spv.'),
            $q(15, 'UNLOADING', $lineLabel, 'Quality', 'Parts Handling', 'Use Clean Gloves · No Fall', 'Once/4hours', 'Line Leader', 'CS. Unloading', 'Visual', 'Warning', 'Line Spv.'),
            $q(16, 'FINAL INSPECTION', 'INSPECTION', 'Appearance, Thickness, SST', 'Ref. Std Customer', 'As Inspection Std / SST', 'Each part / Once per lot', 'Insp. Leader / QA', 'EAISY / Thick. / SST Report', 'Visual / Thick. Meter / SST', 'Conf. to Prod. / Replating', 'QC & QA Spv.', 'n = 3 pcs · R: Replating'),
        ]);
    }
}
