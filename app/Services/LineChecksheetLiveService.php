<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Live read-only reader untuk 7 modul checksheet & proses produksi
 * dari database induk `project_epindo` (koneksi `epindo_master`):
 *
 *  1. Monitor Temperature     (`monitor_temperatures`)
 *  2. Checksheet pH           (`checksheet_ph`)
 *  3. Checksheet Ampere       (`checksheet_ampere`)
 *  4. Laporan Pemagnetan      (`laporan_pemagnetan` + `part_pemagnetan`)
 *  5. Autonomous Maintenance  (`checksheet_autonomous_mtc` + `autonomous_mtc_line`)
 *  6. Penambahan Chemical     (`penambahan_chemical` + `pemakaian_chemical_line` + `chemical_line_sync`)
 *  7. Verifikasi Dozing Pump  (`verifikasi_dozing_pump`)
 */
class LineChecksheetLiveService
{
    public function fetchForLine(string $lineCode, int $year, int $month): array
    {
        $empty = [
            'connected' => false,
            'error' => null,
            'counts' => [
                'temperature' => 0,
                'ph' => 0,
                'ampere' => 0,
                'pemagnetan' => 0,
                'autonomous_mtc' => 0,
                'penambahan_chemical' => 0,
                'dozing_pump' => 0,
            ],
            'oos' => [
                'temperature' => 0,
                'ph' => 0,
                'ampere' => 0,
                'dozing_pump' => 0,
            ],
            'qcpc' => [
                'ph_total' => 0, 'ph_oos' => 0, 'ph_pct' => 0.0,
                'temp_total' => 0, 'temp_oos' => 0, 'temp_pct' => 0.0,
                'amp_total' => 0, 'amp_oos' => 0, 'amp_pct' => 0.0,
                'overall_pct' => 0.0,
                'status_label' => 'Belum Ada Data',
                'status_tone' => 'slate',
                'evaluations' => [],
                'recommendations' => [],
            ],
            'temperature' => [],
            'ph' => [],
            'ampere' => [],
            'pemagnetan' => [],
            'autonomous_mtc' => [],
            'penambahan_chemical' => [],
            'dozing_pump' => [],
        ];

        if (! config('epindo_master.enabled', false) || empty(config('database.connections.epindo_master.username'))) {
            $empty['error'] = 'Koneksi epindo_master belum diaktifkan di .env.';

            return $empty;
        }

        $lineAliases = $this->lineAliases($lineCode);
        $inSql = implode(',', array_fill(0, count($lineAliases), '?'));
        $queryErrors = [];
        $runQuery = function (string $label, callable $fn) use (&$queryErrors): iterable {
            try {
                return $fn();
            } catch (Throwable $e) {
                $queryErrors[] = "{$label}: {$e->getMessage()}";

                return [];
            }
        };

        try {
            $master = DB::connection('epindo_master');
            $master->getPdo();
            $empty['connected'] = true;

            // Lookup nama user dari `users` (opsional)
            $usersMap = [];
            try {
                $usersMap = $master->table('users')->pluck('name', 'id')->all();
            } catch (Throwable) {
                $usersMap = [];
            }

            // 1. Monitor Temperature
            $tempTotal = (int) ($runQuery('temp_count', fn () => [
                $master->table('monitor_temperatures as t')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('t.shift', $year)
                    ->whereMonth('t.shift', $month)
                    ->whereNull('t.deleted_at')
                    ->count(),
            ])[0] ?? 0);

            $tempRows = $runQuery('temperature', fn () => $master->table('monitor_temperatures as t')
                ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 't.id_analisa_proses')
                ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'ap.id_proses')
                ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                ->whereYear('t.shift', $year)
                ->whereMonth('t.shift', $month)
                ->whereNull('t.deleted_at')
                ->orderByDesc('t.shift')
                ->orderByDesc('t.id')
                ->limit(200)
                ->get([
                    't.id', 't.line', 't.temperature', 't.std_min', 't.std_max',
                    't.periode', 't.shift', 't.status', 't.created_by',
                    't.lead_signed_at', 't.spv_signed_at', 't.manager_signed_at', 't.spv_notes',
                    'pc.nama_proses', 'pc.urutan as proses_urutan', 'ap.chemical as param_name', 'ap.satuan',
                ])
            );

            foreach ($tempRows as $r) {
                $val = $r->temperature !== null ? (float) $r->temperature : null;
                $min = $r->std_min !== null ? (float) $r->std_min : null;
                $max = $r->std_max !== null ? (float) $r->std_max : null;
                $oos = $val !== null && (($min !== null && $val < $min) || ($max !== null && $max > 0 && $val > $max));
                if ($oos) {
                    $empty['oos']['temperature']++;
                }
                $empty['temperature'][] = [
                    'id' => $r->id,
                    'shift' => $r->shift ? date('d-m-Y H:i', strtotime((string) $r->shift)) : '-',
                    'periode' => $r->periode,
                    'proses' => $r->nama_proses ?: '-',
                    'urutan' => $r->proses_urutan !== null ? (int) $r->proses_urutan : 9999,
                    'parameter' => $r->param_name ?: 'Temperature',
                    'std_min' => $min,
                    'std_max' => $max,
                    'satuan' => $r->satuan ?: '°C',
                    'value' => $val,
                    'oos' => $oos,
                    'pic' => $usersMap[$r->created_by] ?? ($r->created_by ? '#'.$r->created_by : '-'),
                    'signed' => $this->signBadges($r->lead_signed_at, $r->spv_signed_at, $r->manager_signed_at),
                    'notes' => $r->spv_notes,
                ];
            }

            // 2. Checksheet pH
            $phTotal = (int) ($runQuery('ph_count', fn () => [
                $master->table('checksheet_ph as t')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('t.shift', $year)
                    ->whereMonth('t.shift', $month)
                    ->whereNull('t.deleted_at')
                    ->count(),
            ])[0] ?? 0);

            $phRows = $runQuery('ph', fn () => $master->table('checksheet_ph as t')
                ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 't.id_analisa_proses')
                ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'ap.id_proses')
                ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                ->whereYear('t.shift', $year)
                ->whereMonth('t.shift', $month)
                ->whereNull('t.deleted_at')
                ->orderByDesc('t.shift')
                ->orderByDesc('t.id')
                ->limit(200)
                ->get([
                    't.id', 't.line', 't.pH', 't.std_min', 't.std_max',
                    't.periode', 't.shift', 't.created_by',
                    't.lead_signed_at', 't.spv_signed_at', 't.manager_signed_at', 't.spv_notes',
                    'pc.nama_proses', 'pc.urutan as proses_urutan', 'ap.chemical as param_name', 'ap.satuan',
                ])
            );

            foreach ($phRows as $r) {
                $val = $r->pH !== null ? (float) $r->pH : null;
                $min = $r->std_min !== null ? (float) $r->std_min : null;
                $max = $r->std_max !== null ? (float) $r->std_max : null;
                $oos = $val !== null && (($min !== null && $val < $min) || ($max !== null && $max > 0 && $val > $max));
                if ($oos) {
                    $empty['oos']['ph']++;
                }
                $empty['ph'][] = [
                    'id' => $r->id,
                    'shift' => $r->shift ? date('d-m-Y H:i', strtotime((string) $r->shift)) : '-',
                    'periode' => $r->periode,
                    'proses' => $r->nama_proses ?: '-',
                    'urutan' => $r->proses_urutan !== null ? (int) $r->proses_urutan : 9999,
                    'parameter' => $r->param_name ?: 'pH',
                    'std_min' => $min,
                    'std_max' => $max,
                    'satuan' => $r->satuan ?: 'pH',
                    'value' => $val,
                    'oos' => $oos,
                    'pic' => $usersMap[$r->created_by] ?? ($r->created_by ? '#'.$r->created_by : '-'),
                    'signed' => $this->signBadges($r->lead_signed_at, $r->spv_signed_at, $r->manager_signed_at),
                    'notes' => $r->spv_notes,
                ];
            }

            // 3. Checksheet Ampere
            $ampTotal = (int) ($runQuery('amp_count', fn () => [
                $master->table('checksheet_ampere as t')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('t.shift', $year)
                    ->whereMonth('t.shift', $month)
                    ->whereNull('t.deleted_at')
                    ->count(),
            ])[0] ?? 0);

            $ampRows = $runQuery('ampere', fn () => $master->table('checksheet_ampere as t')
                ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 't.id_analisa_proses')
                ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'ap.id_proses')
                ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                ->whereYear('t.shift', $year)
                ->whereMonth('t.shift', $month)
                ->whereNull('t.deleted_at')
                ->orderByDesc('t.shift')
                ->orderByDesc('t.id')
                ->limit(200)
                ->get([
                    't.id', 't.line', 't.ampere', 't.std_min', 't.std_max',
                    't.periode', 't.shift', 't.created_by',
                    't.lead_signed_at', 't.spv_signed_at', 't.manager_signed_at', 't.spv_notes',
                    'pc.nama_proses', 'pc.urutan as proses_urutan', 'ap.chemical as param_name', 'ap.satuan',
                ])
            );

            foreach ($ampRows as $r) {
                $val = $r->ampere !== null ? (float) $r->ampere : null;
                $min = $r->std_min !== null ? (float) $r->std_min : null;
                $max = $r->std_max !== null ? (float) $r->std_max : null;
                $oos = $val !== null && (($min !== null && $val < $min) || ($max !== null && $max > 0 && $val > $max));
                if ($oos) {
                    $empty['oos']['ampere']++;
                }
                $empty['ampere'][] = [
                    'id' => $r->id,
                    'shift' => $r->shift ? date('d-m-Y H:i', strtotime((string) $r->shift)) : '-',
                    'periode' => $r->periode,
                    'proses' => $r->nama_proses ?: '-',
                    'urutan' => $r->proses_urutan !== null ? (int) $r->proses_urutan : 9999,
                    'parameter' => $r->param_name ?: 'Ampere',
                    'std_min' => $min,
                    'std_max' => $max,
                    'satuan' => $r->satuan ?: 'A',
                    'value' => $val,
                    'oos' => $oos,
                    'pic' => $usersMap[$r->created_by] ?? ($r->created_by ? '#'.$r->created_by : '-'),
                    'signed' => $this->signBadges($r->lead_signed_at, $r->spv_signed_at, $r->manager_signed_at),
                    'notes' => $r->spv_notes,
                ];
            }

            // 4. Laporan Pemagnetan + Part Pemagnetan
            $magTotal = (int) ($runQuery('mag_count', fn () => [
                $master->table('laporan_pemagnetan as lp')
                    ->whereRaw("UPPER(lp.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('lp.periode', $year)
                    ->whereMonth('lp.periode', $month)
                    ->whereNull('lp.deleted_at')
                    ->count(),
            ])[0] ?? 0);

            $magRows = $runQuery('pemagnetan', fn () => $master->table('laporan_pemagnetan as lp')
                ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'lp.id_proses')
                ->whereRaw("UPPER(lp.line) IN ({$inSql})", $lineAliases)
                ->whereYear('lp.periode', $year)
                ->whereMonth('lp.periode', $month)
                ->whereNull('lp.deleted_at')
                ->orderByDesc('lp.periode')
                ->orderByDesc('lp.id')
                ->limit(150)
                ->get([
                    'lp.id', 'lp.line', 'lp.id_shift', 'lp.shift_number', 'lp.periode',
                    'lp.created_by', 'lp.lead_signed_at', 'lp.spv_signed_at', 'lp.manager_signed_at', 'lp.spv_notes',
                    'pc.nama_proses',
                ])
            );

            $magIds = collect($magRows)->pluck('id')->all();
            $magPartsByLap = [];
            if (! empty($magIds)) {
                $partRows = $runQuery('part_pemagnetan', fn () => $master->table('part_pemagnetan as pp')
                    ->leftJoin('part_all as pa', 'pa.part_id', '=', 'pp.id_part')
                    ->whereIn('pp.id_laporan_pemagnetan', $magIds)
                    ->get(['pp.id_laporan_pemagnetan', 'pp.id_part', 'pp.qty', 'pa.partname'])
                );
                foreach ($partRows as $pr) {
                    $magPartsByLap[$pr->id_laporan_pemagnetan][] = [
                        'partname' => $pr->partname ?: "Part #{$pr->id_part}",
                        'qty' => (int) $pr->qty,
                    ];
                }
            }

            foreach ($magRows as $r) {
                $parts = $magPartsByLap[$r->id] ?? [];
                $empty['pemagnetan'][] = [
                    'id' => $r->id,
                    'periode' => $r->periode ? date('d-m-Y', strtotime((string) $r->periode)) : '-',
                    'shift' => $r->id_shift ?: ('Shift '.$r->shift_number),
                    'proses' => $r->nama_proses ?: '-',
                    'parts' => $parts,
                    'total_qty' => array_sum(array_column($parts, 'qty')),
                    'pic' => $usersMap[$r->created_by] ?? ($r->created_by ? '#'.$r->created_by : '-'),
                    'signed' => $this->signBadges($r->lead_signed_at, $r->spv_signed_at, $r->manager_signed_at),
                    'notes' => $r->spv_notes,
                ];
            }

            // 5. Autonomous Maintenance
            $amTotal = (int) ($runQuery('am_count', fn () => [
                $master->table('checksheet_autonomous_mtc as cam')
                    ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                    ->whereRaw("UPPER(aml.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('cam.periode', $year)
                    ->whereMonth('cam.periode', $month)
                    ->whereNull('cam.deleted_at')
                    ->count(),
            ])[0] ?? 0);

            $amRows = $runQuery('autonomous_mtc', fn () => $master->table('checksheet_autonomous_mtc as cam')
                ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'aml.id_proses')
                ->whereRaw("UPPER(aml.line) IN ({$inSql})", $lineAliases)
                ->whereYear('cam.periode', $year)
                ->whereMonth('cam.periode', $month)
                ->whereNull('cam.deleted_at')
                ->orderByDesc('cam.periode')
                ->orderByDesc('cam.id')
                ->limit(200)
                ->get([
                    'cam.id', 'cam.checked', 'cam.periode', 'cam.created_by',
                    'cam.lead_signed_at', 'cam.spv_signed_at', 'cam.manager_signed_at', 'cam.spv_notes',
                    'aml.item_check', 'aml.metode', 'aml.frekuensi', 'aml.standar',
                    'pc.nama_proses',
                ])
            );

            foreach ($amRows as $r) {
                $empty['autonomous_mtc'][] = [
                    'id' => $r->id,
                    'periode' => $r->periode ? date('d-m-Y H:i', strtotime((string) $r->periode)) : '-',
                    'proses' => $r->nama_proses ?: '-',
                    'item_check' => $r->item_check ?: '-',
                    'metode' => $r->metode ?: '-',
                    'frekuensi' => $r->frekuensi ?: '-',
                    'standar' => $r->standar ?: '-',
                    'checked' => (bool) $r->checked,
                    'pic' => $usersMap[$r->created_by] ?? ($r->created_by ? '#'.$r->created_by : '-'),
                    'signed' => $this->signBadges($r->lead_signed_at, $r->spv_signed_at, $r->manager_signed_at),
                    'notes' => $r->spv_notes,
                ];
            }

            // 6. Penambahan Chemical + Pemakaian Chemical Line + Sync Status
            $chemTotal = (int) ($runQuery('chem_count', fn () => [
                $master->table('penambahan_chemical as p')
                    ->whereRaw("UPPER(p.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('p.periode', $year)
                    ->whereMonth('p.periode', $month)
                    ->whereNull('p.deleted_at')
                    ->count(),
            ])[0] ?? 0);

            $chemRows = $runQuery('penambahan_chemical', fn () => $master->table('penambahan_chemical as p')
                ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'p.id_proses')
                ->leftJoin('chemical as ch', 'ch.id', '=', 'p.id_chemical')
                ->whereRaw("UPPER(p.line) IN ({$inSql})", $lineAliases)
                ->whereYear('p.periode', $year)
                ->whereMonth('p.periode', $month)
                ->whereNull('p.deleted_at')
                ->orderByDesc('p.periode')
                ->orderByDesc('p.id')
                ->limit(150)
                ->get([
                    'p.id', 'p.kode_transaksi', 'p.sumber_tipe', 'p.id_shift', 'p.shift_number',
                    'p.periode', 'p.qty_terakhir', 'p.qty_akumulasi', 'p.satuan', 'p.keterangan',
                    'p.created_by', 'p.lead_signed_at', 'p.spv_signed_at', 'p.manager_signed_at',
                    'pc.nama_proses', 'ch.chemical as chemical_name',
                ])
            );

            $chemIds = collect($chemRows)->pluck('id')->all();
            $syncByChemId = [];
            if (! empty($chemIds)) {
                $usageRows = $runQuery('pemakaian_chemical_line', fn () => $master->table('pemakaian_chemical_line as pcl')
                    ->leftJoin('chemical_line_sync as cls', function ($j) {
                        $j->on('cls.sumber_id', '=', 'pcl.sumber_id')
                            ->on('cls.sumber_tipe', '=', 'pcl.sumber_tipe');
                    })
                    ->whereIn('pcl.id_penambahan_chemical', $chemIds)
                    ->whereNull('pcl.deleted_at')
                    ->get([
                        'pcl.id_penambahan_chemical', 'pcl.qty_pakai',
                        'cls.status as sync_status', 'cls.qty_terkirim', 'cls.error_message',
                    ])
                );
                foreach ($usageRows as $ur) {
                    $syncByChemId[$ur->id_penambahan_chemical] = [
                        'status' => $ur->sync_status ?: 'synced',
                        'qty_terkirim' => $ur->qty_terkirim,
                        'error' => $ur->error_message,
                    ];
                }
            }

            foreach ($chemRows as $r) {
                $sync = $syncByChemId[$r->id] ?? null;
                $empty['penambahan_chemical'][] = [
                    'id' => $r->id,
                    'kode' => $r->kode_transaksi ?: '-',
                    'periode' => $r->periode ? date('d-m-Y', strtotime((string) $r->periode)) : '-',
                    'shift' => $r->id_shift ?: ('Shift '.$r->shift_number),
                    'sumber_tipe' => strtoupper((string) ($r->sumber_tipe ?: '-')),
                    'proses' => $r->nama_proses ?: '-',
                    'chemical' => $r->chemical_name ?: '-',
                    'qty_terakhir' => (float) ($r->qty_terakhir ?? 0),
                    'qty_akumulasi' => (float) ($r->qty_akumulasi ?? 0),
                    'satuan' => $r->satuan ?: '-',
                    'keterangan' => $r->keterangan,
                    'sync_status' => $sync['status'] ?? '-',
                    'sync_error' => $sync['error'] ?? null,
                    'pic' => $usersMap[$r->created_by] ?? ($r->created_by ? '#'.$r->created_by : '-'),
                    'signed' => $this->signBadges($r->lead_signed_at, $r->spv_signed_at, $r->manager_signed_at),
                ];
            }

            // 7. Verifikasi Dozing Pump
            $dozTotal = (int) ($runQuery('doz_count', fn () => [
                $master->table('verifikasi_dozing_pump as v')
                    ->whereRaw("UPPER(v.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('v.periode', $year)
                    ->whereMonth('v.periode', $month)
                    ->whereNull('v.deleted_at')
                    ->count(),
            ])[0] ?? 0);

            $dozRows = $runQuery('dozing_pump', fn () => $master->table('verifikasi_dozing_pump as v')
                ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'v.id_proses')
                ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 'v.id_analisa_proses')
                ->whereRaw("UPPER(v.line) IN ({$inSql})", $lineAliases)
                ->whereYear('v.periode', $year)
                ->whereMonth('v.periode', $month)
                ->whereNull('v.deleted_at')
                ->orderByDesc('v.periode')
                ->orderByDesc('v.id')
                ->limit(100)
                ->get([
                    'v.id', 'v.id_shift', 'v.shift_number', 'v.periode', 'v.minggu_ke', 'v.input_ke',
                    'v.supply', 'v.std_min', 'v.std_max', 'v.timer', 'v.status_standar', 'v.judge',
                    'v.keterangan', 'v.created_by', 'v.lead_signed_at', 'v.spv_signed_at', 'v.manager_signed_at',
                    'pc.nama_proses', 'ap.chemical as param_name', 'ap.satuan',
                ])
            );

            foreach ($dozRows as $r) {
                $judge = strtoupper(trim((string) ($r->judge ?: $r->status_standar ?: '-')));
                $isNg = str_contains($judge, 'NG') || str_contains($judge, 'OOS') || str_contains($judge, 'TIDAK');
                if ($isNg) {
                    $empty['oos']['dozing_pump']++;
                }
                $empty['dozing_pump'][] = [
                    'id' => $r->id,
                    'periode' => $r->periode ? date('d-m-Y', strtotime((string) $r->periode)) : '-',
                    'minggu_ke' => $r->minggu_ke,
                    'shift' => $r->id_shift ?: ('Shift '.$r->shift_number),
                    'proses' => $r->nama_proses ?: '-',
                    'parameter' => $r->param_name ?: 'Dozing Pump',
                    'supply' => $r->supply !== null ? (float) $r->supply : null,
                    'std_min' => $r->std_min !== null ? (float) $r->std_min : null,
                    'std_max' => $r->std_max !== null ? (float) $r->std_max : null,
                    'satuan' => $r->satuan ?: 'mL',
                    'timer' => $r->timer ?: '-',
                    'judge' => $judge,
                    'is_ng' => $isNg,
                    'keterangan' => $r->keterangan,
                    'pic' => $usersMap[$r->created_by] ?? ($r->created_by ? '#'.$r->created_by : '-'),
                    'signed' => $this->signBadges($r->lead_signed_at, $r->spv_signed_at, $r->manager_signed_at),
                ];
            }

            $empty['counts'] = [
                'temperature' => $tempTotal,
                'ph' => $phTotal,
                'ampere' => $ampTotal,
                'pemagnetan' => $magTotal,
                'autonomous_mtc' => $amTotal,
                'penambahan_chemical' => $chemTotal,
                'dozing_pump' => $dozTotal,
            ];

            // Hitung OOS aktual penuh (seluruh bulan, bukan hanya 200 baris tampilan) & top proses OOS
            $tempOosFull = (int) ($runQuery('temp_oos', fn () => [
                $master->table('monitor_temperatures as t')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('t.shift', $year)
                    ->whereMonth('t.shift', $month)
                    ->whereNull('t.deleted_at')
                    ->whereNotNull('t.temperature')
                    ->whereRaw('((t.std_min IS NOT NULL AND t.temperature < t.std_min) OR (t.std_max IS NOT NULL AND t.std_max > 0 AND t.temperature > t.std_max))')
                    ->count(),
            ])[0] ?? $empty['oos']['temperature']);

            $phOosFull = (int) ($runQuery('ph_oos', fn () => [
                $master->table('checksheet_ph as t')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('t.shift', $year)
                    ->whereMonth('t.shift', $month)
                    ->whereNull('t.deleted_at')
                    ->whereNotNull('t.pH')
                    ->whereRaw('((t.std_min IS NOT NULL AND t.pH < t.std_min) OR (t.std_max IS NOT NULL AND t.std_max > 0 AND t.pH > t.std_max))')
                    ->count(),
            ])[0] ?? $empty['oos']['ph']);

            $ampOosFull = (int) ($runQuery('amp_oos', fn () => [
                $master->table('checksheet_ampere as t')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                    ->whereYear('t.shift', $year)
                    ->whereMonth('t.shift', $month)
                    ->whereNull('t.deleted_at')
                    ->whereNotNull('t.ampere')
                    ->whereRaw('((t.std_min IS NOT NULL AND t.ampere < t.std_min) OR (t.std_max IS NOT NULL AND t.std_max > 0 AND t.ampere > t.std_max))')
                    ->count(),
            ])[0] ?? $empty['oos']['ampere']);

            $empty['oos']['temperature'] = $tempOosFull;
            $empty['oos']['ph'] = $phOosFull;
            $empty['oos']['ampere'] = $ampOosFull;

            $empty['qcpc'] = $this->buildQcpcAnalysis(
                $lineCode,
                $phTotal, $phOosFull, $empty['ph'],
                $tempTotal, $tempOosFull, $empty['temperature'],
                $ampTotal, $ampOosFull, $empty['ampere'],
                $empty['pemagnetan'],
                $empty['autonomous_mtc'],
                $empty['dozing_pump'],
            );

            if (! empty($queryErrors)) {
                $empty['error'] = implode(' | ', array_slice($queryErrors, 0, 3));
            }

            return $empty;
        } catch (Throwable $e) {
            $empty['error'] = $e->getMessage();

            return $empty;
        }
    }

    /**
     * Bangun data lembar Check Sheet pH Chromating mingguan (Form FES-PZ6-0-007-0225)
     * untuk Blue, Yellow, dan Black Trivalent dari data live `project_epindo`.
     *
     * @return array<string, mixed>
     */
    public function buildChromatePhSheet(
        string $lineCode,
        int $year,
        int $month,
        ?int $week = null,
        string $chromate = 'blue',
    ): array {
        $chromateKey = in_array(strtolower($chromate), ['blue', 'yellow', 'black', 'sealer'], true)
            ? strtolower($chromate)
            : 'blue';

        $chromateMeta = [
            'blue' => [
                'key' => 'blue',
                'title' => 'CHECK SHEET CHROMATING BLUE TRIVALENT',
                'short' => 'Blue Chromating',
                'match' => 'blue',
                'require_chrom' => true,
                'default_min' => 1.8,
                'default_max' => 2.5,
            ],
            'yellow' => [
                'key' => 'yellow',
                'title' => 'CHECK SHEET CHROMATING YELLOW TRIVALENT',
                'short' => 'Yellow Chromating',
                'match' => 'yellow',
                'require_chrom' => true,
                'default_min' => 1.8,
                'default_max' => 2.2,
            ],
            'black' => [
                'key' => 'black',
                'title' => 'CHECK SHEET CHROMATING BLACK TRIVALENT',
                'short' => 'Black Chromating',
                'match' => 'black',
                'require_chrom' => true,
                'default_min' => 1.8,
                'default_max' => 2.3,
            ],
            'sealer' => [
                'key' => 'sealer',
                'title' => 'CHECK SHEET pH SEALER BLACK',
                'short' => 'Sealer Black',
                'match' => 'sealer',
                'require_chrom' => false,
                'default_min' => 3.7,
                'default_max' => 4.8,
            ],
        ][$chromateKey];

        // Bangun daftar minggu (Senin–Minggu) yang mencakup bulan terpilih
        $firstOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
        $lastOfMonth = $firstOfMonth->copy()->endOfMonth()->startOfDay();
        $cursor = $firstOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $weeks = [];
        $wIdx = 1;
        while ($cursor->lte($lastOfMonth) && $wIdx <= 6) {
            $wStart = $cursor->copy();
            $wEnd = $cursor->copy()->addDays(6);
            $weeks[$wIdx] = [
                'number' => $wIdx,
                'start' => $wStart->toDateString(),
                'end' => $wEnd->toDateString(),
                'label' => "Minggu {$wIdx} (".$wStart->format('d/m').' – '.$wEnd->format('d/m').')',
            ];
            $cursor->addWeek();
            $wIdx++;
        }

        // Default minggu: minggu yang memuat hari ini bila di bulan berjalan, selain itu minggu terakhir yang punya data atau minggu 1
        if ($week === null || ! isset($weeks[$week])) {
            $todayStr = now()->toDateString();
            $week = 1;
            foreach ($weeks as $num => $w) {
                if ($todayStr >= $w['start'] && $todayStr <= $w['end']) {
                    $week = $num;
                    break;
                }
            }
        }

        $selectedWeek = $weeks[$week];
        $startDate = \Carbon\Carbon::parse($selectedWeek['start'])->startOfDay();
        $endDate = \Carbon\Carbon::parse($selectedWeek['end'])->endOfDay();

        $dayNames = ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU', 'MINGGU'];
        $slotHours = [0, 4, 8, 12, 16, 20];
        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $dt = $startDate->copy()->addDays($d);
            $days[$dt->toDateString()] = [
                'index' => $d,
                'date' => $dt->toDateString(),
                'day_name' => $dayNames[$d],
                'day_num' => $dt->format('j'),
                'in_month' => (int) $dt->month === $month,
                'slots' => array_fill_keys($slotHours, null), // setiap slot: ['ph'=>float, 'oos'=>bool, 'pic'=>string, 'lead'=>bool, 'spv'=>bool, 'time'=>string]
                'hno3' => array_fill_keys($slotHours, null),
                'ph_akhir' => array_fill_keys($slotHours, null),
                'chemicals' => [], // semua penambahan chemical harian proses ini: [['name'=>string, 'qty'=>float, 'unit'=>string, 'source'=>string]]
                'chemical_total_qty' => 0.0,
                'am' => [
                    'level' => [1 => null, 2 => null],
                    'bak' => [1 => null, 2 => null],
                    'agitasi' => [1 => null, 2 => null],
                ],
                'notes' => [],
                'leaders' => [1 => null, 2 => null],
                'spv' => [1 => null, 2 => null],
            ];
        }

        $stdMin = $chromateMeta['default_min'];
        $stdMax = $chromateMeta['default_max'];
        $connected = false;
        $error = null;
        $prosesId = null;
        $prosesName = $chromateMeta['short'];
        $leaderHeader = [];
        $spvHeader = null;
        $leaderSigners = []; // [name => ['name'=>string, 'short'=>string, 'signed_at'=>string, 'hash'=>string]]
        $spvSigner = null;
        $mgrSigner = null;

        if (config('epindo_master.enabled', false) && ! empty(config('database.connections.epindo_master.username'))) {
            $lineAliases = $this->lineAliases($lineCode);
            $inSql = implode(',', array_fill(0, count($lineAliases), '?'));

            try {
                $master = DB::connection('epindo_master');
                $master->getPdo();
                $connected = true;

                $usersMap = [];
                try {
                    $usersMap = $master->table('users')->pluck('name', 'id')->all();
                } catch (Throwable) {
                    $usersMap = [];
                }

                // Cari proses Chromating / Sealer untuk line ini
                $procQuery = $master->table('proses_chemical')
                    ->whereRaw("UPPER(line) IN ({$inSql})", $lineAliases)
                    ->whereRaw('LOWER(nama_proses) LIKE ?', ['%'.$chromateMeta['match'].'%']);
                if (! empty($chromateMeta['require_chrom'])) {
                    $procQuery->whereRaw('LOWER(nama_proses) LIKE ?', ['%chrom%']);
                }
                $proc = $procQuery->orderBy('urutan')->first(['id', 'nama_proses']);

                if ($proc) {
                    $prosesId = (int) $proc->id;
                    $prosesName = (string) $proc->nama_proses;
                }

                // 1. Ambil data checksheet_ph dalam minggu terpilih (perlu buffer -1 hari/+1 hari untuk timezone)
                $phQuery = $master->table('checksheet_ph as t')
                    ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 't.id_analisa_proses')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'ap.id_proses')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $lineAliases)
                    ->whereBetween('t.shift', [$startDate->copy()->subDay()->toDateTimeString(), $endDate->copy()->addDay()->toDateTimeString()])
                    ->whereNull('t.deleted_at');

                if ($prosesId !== null) {
                    $phQuery->where('pc.id', $prosesId);
                } else {
                    $phQuery->whereRaw('LOWER(COALESCE(pc.nama_proses, "")) LIKE ?', ['%'.$chromateMeta['match'].'%']);
                }

                $phRows = $phQuery->orderBy('t.shift')->orderBy('t.id')->get([
                    't.id', 't.pH', 't.std_min', 't.std_max', 't.periode', 't.shift',
                    't.created_by', 't.lead_signed_by', 't.lead_signed_at',
                    't.spv_signed_by', 't.spv_signed_at', 't.spv_notes',
                    't.manager_signed_by', 't.manager_signed_at',
                ]);

                foreach ($phRows as $r) {
                    if ($r->std_min !== null && (float) $r->std_min > 0) {
                        $stdMin = (float) $r->std_min;
                    }
                    if ($r->std_max !== null && (float) $r->std_max > 0) {
                        $stdMax = (float) $r->std_max;
                    }
                    if (! $r->shift) {
                        continue;
                    }

                    // Konversi timestamp ke WIB (Asia/Jakarta)
                    $ts = \Carbon\Carbon::parse((string) $r->shift);
                    $dateKey = $ts->toDateString();
                    if (! isset($days[$dateKey])) {
                        continue;
                    }

                    $hour = (int) $ts->format('G');
                    // Map jam ke slot 4-jam terdekat: 00, 04, 08, 12, 16, 20
                    $slotIdx = (int) floor($hour / 4);
                    $slotHour = $slotHours[min(5, max(0, $slotIdx))];

                    // Jika slot sudah terisi, geser ke slot kosong berikutnya di hari yang sama
                    if ($days[$dateKey]['slots'][$slotHour] !== null) {
                        foreach ($slotHours as $cand) {
                            if ($days[$dateKey]['slots'][$cand] === null) {
                                $slotHour = $cand;
                                break;
                            }
                        }
                    }

                    $val = $r->pH !== null ? (float) $r->pH : null;
                    $oos = $val !== null && ($val < $stdMin || $val > $stdMax);
                    $picName = $usersMap[$r->created_by] ?? ($r->created_by ? '#'.$r->created_by : '');
                    $shortPic = $picName !== '' ? explode(' ', trim($picName))[0] : '';
                    $spvName = $r->spv_signed_by ? ($usersMap[$r->spv_signed_by] ?? 'SPV') : ($r->spv_signed_at ? '✓' : null);

                    $days[$dateKey]['slots'][$slotHour] = [
                        'ph' => $val,
                        'oos' => $oos,
                        'pic' => $shortPic,
                        'full_pic' => $picName,
                        'lead' => ! empty($r->lead_signed_at),
                        'spv' => ! empty($r->spv_signed_at),
                        'time' => $ts->format('H:i'),
                        'periode' => $r->periode,
                    ];

                    $shiftHalf = $slotHour < 12 ? 1 : 2;
                    if ($shortPic !== '' && $days[$dateKey]['leaders'][$shiftHalf] === null) {
                        $days[$dateKey]['leaders'][$shiftHalf] = $shortPic;
                    }
                    if ($spvName !== null && $days[$dateKey]['spv'][$shiftHalf] === null) {
                        $days[$dateKey]['spv'][$shiftHalf] = explode(' ', trim((string) $spvName))[0];
                    }
                    if ($shortPic !== '' && ! in_array($shortPic, $leaderHeader, true) && count($leaderHeader) < 2) {
                        $leaderHeader[] = $shortPic;
                    }
                    if ($picName !== '') {
                        $signedAtStr = $r->lead_signed_at
                            ? \Carbon\Carbon::parse((string) $r->lead_signed_at)->format('d/m H:i')
                            : $ts->format('d/m H:i');
                        $leaderSigners[$picName] = [
                            'name' => $picName,
                            'short' => $shortPic,
                            'signed_at' => $signedAtStr,
                            'hash' => strtoupper(substr(hash('sha256', "EPINDO-PH-LEAD-{$lineCode}-{$prosesName}-{$picName}-{$selectedWeek['start']}"), 0, 8)),
                        ];
                    }
                    if (! empty($r->spv_signed_at) || ! empty($r->spv_signed_by)) {
                        $spvFull = $r->spv_signed_by ? ($usersMap[$r->spv_signed_by] ?? 'Supervisor') : 'Supervisor';
                        $spvHeader = $spvFull;
                        $spvSigner = [
                            'name' => $spvFull,
                            'short' => explode(' ', trim($spvFull))[0],
                            'signed_at' => $r->spv_signed_at ? \Carbon\Carbon::parse((string) $r->spv_signed_at)->format('d/m H:i') : $ts->format('d/m H:i'),
                            'hash' => strtoupper(substr(hash('sha256', "EPINDO-PH-SPV-{$lineCode}-{$prosesName}-{$spvFull}-{$selectedWeek['start']}"), 0, 8)),
                        ];
                    }
                    if (! empty($r->manager_signed_at) || ! empty($r->manager_signed_by)) {
                        $mgrFull = $r->manager_signed_by ? ($usersMap[$r->manager_signed_by] ?? 'Ka. Produksi') : 'Ka. Produksi';
                        $mgrSigner = [
                            'name' => $mgrFull,
                            'short' => explode(' ', trim($mgrFull))[0],
                            'signed_at' => $r->manager_signed_at ? \Carbon\Carbon::parse((string) $r->manager_signed_at)->format('d/m H:i') : $ts->format('d/m H:i'),
                            'hash' => strtoupper(substr(hash('sha256', "EPINDO-PH-MGR-{$lineCode}-{$prosesName}-{$mgrFull}-{$selectedWeek['start']}"), 0, 8)),
                        ];
                    }
                    if (! empty($r->spv_notes) && strtolower(trim((string) $r->spv_notes)) !== 'ok') {
                        $days[$dateKey]['notes'][] = $ts->format('H:i').': '.trim((string) $r->spv_notes);
                    }
                }

                // 2. Ambil data penambahan chemical harian dari tabel `penambahan_chemical` (1 baris per chemical)
                $chemicalRowsMap = [];
                if ($prosesId !== null) {
                    // Daftar master chemical aktif pada proses ini (deduplikasi by nama)
                    $activeChems = $this->safeQuery(fn () => $master->table('chemical')
                        ->where('proses', $prosesId)
                        ->whereRaw("LOWER(COALESCE(status, '')) = 'aktif'")
                        ->orderBy('id')
                        ->get(['chemical'])
                    );
                    foreach ($activeChems as $ac) {
                        $cName = trim((string) ($ac->chemical ?? ''));
                        if ($cName === '') {
                            continue;
                        }
                        $cKey = strtolower($cName);
                        if (! isset($chemicalRowsMap[$cKey])) {
                            $chemicalRowsMap[$cKey] = [
                                'name' => $cName,
                                'by_date' => [],
                            ];
                        }
                    }

                    // Ambil data aktual dari `penambahan_chemical` dalam minggu terpilih (per tanggal, dikonversi ke satuan Liter)
                    $penRows = $this->safeQuery(fn () => $master->table('penambahan_chemical as p')
                        ->leftJoin('chemical as ch', 'ch.id', '=', 'p.id_chemical')
                        ->whereRaw("UPPER(p.line) IN ({$inSql})", $lineAliases)
                        ->where('p.id_proses', $prosesId)
                        ->whereBetween('p.periode', [$startDate->toDateString(), $endDate->toDateString()])
                        ->whereNull('p.deleted_at')
                        ->orderBy('p.periode')
                        ->orderBy('p.id')
                        ->get(['p.periode', 'p.shift_number', 'p.qty_terakhir', 'p.qty_akumulasi', 'p.satuan', 'ch.chemical', 'ch.massa_jenis'])
                    );

                    foreach ($penRows as $hr) {
                        $dKey = substr((string) $hr->periode, 0, 10);
                        if (! isset($days[$dKey])) {
                            continue;
                        }
                        $rawQty = (float) ($hr->qty_terakhir ?? $hr->qty_akumulasi ?? 0);
                        if ($rawQty <= 0) {
                            continue;
                        }
                        $rawUnit = strtoupper(trim((string) ($hr->satuan ?: '')));
                        $density = (float) ($hr->massa_jenis ?? 0);

                        // Konversi ke satuan Liter (L)
                        if (in_array($rawUnit, ['ML', 'CC'], true)) {
                            $qtyLiter = $rawQty / 1000.0;
                        } elseif (in_array($rawUnit, ['GR', 'G', 'GRAM'], true)) {
                            $qtyLiter = ($rawQty / 1000.0) / ($density > 0 ? $density : 1.0);
                        } elseif ($rawUnit === 'KG') {
                            $qtyLiter = $density > 0 ? ($rawQty / $density) : $rawQty;
                        } else {
                            // LTR, L, atau default
                            $qtyLiter = $rawQty;
                        }
                        $qtyLiter = round($qtyLiter, 2);

                        $cName = trim((string) ($hr->chemical ?: 'Chemical'));
                        $cKey = strtolower($cName);

                        if (str_contains($cKey, 'hno3') || str_contains($cKey, 'nitric')) {
                            $sHour = ((int) ($hr->shift_number ?? 1)) <= 1 ? 8 : 16;
                            $days[$dKey]['hno3'][$sHour] = number_format($qtyLiter, 2, ',', '.').' L';
                        }

                        if (! isset($chemicalRowsMap[$cKey])) {
                            $chemicalRowsMap[$cKey] = [
                                'name' => $cName,
                                'by_date' => [],
                            ];
                        }
                        if (! isset($chemicalRowsMap[$cKey]['by_date'][$dKey])) {
                            $chemicalRowsMap[$cKey]['by_date'][$dKey] = [
                                'qty' => 0.0,
                                'unit' => 'L',
                            ];
                        }
                        $chemicalRowsMap[$cKey]['by_date'][$dKey]['qty'] = round(
                            $chemicalRowsMap[$cKey]['by_date'][$dKey]['qty'] + $qtyLiter,
                            2
                        );
                    }

                    // 3. Ambil Autonomous Maintenance harian (Level Larutan, Bak proses, Agitasi -> OK / NG sesuai kolom checked)
                    $amRows = $this->safeQuery(fn () => $master->table('checksheet_autonomous_mtc as cam')
                        ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                        ->whereRaw("UPPER(aml.line) IN ({$inSql})", $lineAliases)
                        ->where('aml.id_proses', $prosesId)
                        ->whereBetween('cam.periode', [$startDate->copy()->subDay()->toDateTimeString(), $endDate->copy()->addDay()->toDateTimeString()])
                        ->whereNull('cam.deleted_at')
                        ->orderBy('cam.periode')
                        ->orderBy('cam.id')
                        ->get(['cam.periode', 'cam.checked', 'aml.item_check'])
                    );
                    foreach ($amRows as $ar) {
                        $ts = \Carbon\Carbon::parse((string) $ar->periode);
                        $dKey = $ts->toDateString();
                        if (! isset($days[$dKey])) {
                            continue;
                        }
                        $itemLow = strtolower((string) $ar->item_check);
                        $amKey = null;
                        if (str_contains($itemLow, 'level')) {
                            $amKey = 'level';
                        } elseif (str_contains($itemLow, 'bak') || str_contains($itemLow, 'bocor')) {
                            $amKey = 'bak';
                        } elseif (str_contains($itemLow, 'agitasi') || str_contains($itemLow, 'udara') || str_contains($itemLow, 'blower')) {
                            $amKey = 'agitasi';
                        }
                        if ($amKey === null) {
                            continue;
                        }

                        $status = ((int) $ar->checked) === 1 ? 'OK' : 'NG';
                        $hour = (int) $ts->format('G');
                        $shiftHalf = $hour < 14 ? 1 : 2;
                        // Jika slot shift sudah terisi, isi slot shift lainnya pada hari yang sama
                        if ($days[$dKey]['am'][$amKey][$shiftHalf] !== null) {
                            $other = $shiftHalf === 1 ? 2 : 1;
                            if ($days[$dKey]['am'][$amKey][$other] === null) {
                                $shiftHalf = $other;
                            }
                        }
                        $days[$dKey]['am'][$amKey][$shiftHalf] = $status;
                    }
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        // Bangun skala Y grafik (dari std_max + 0.1 turun tiap 0.1 sampai std_min - 0.1)
        $scaleTop = round($stdMax + 0.1, 1);
        $scaleBottom = round(max(0.0, $stdMin - 0.1), 1);
        $yTicks = [];
        for ($v = $scaleTop; $v >= $scaleBottom - 0.001; $v = round($v - 0.1, 1)) {
            $label = number_format($v, 1, ',', '');
            if (abs($v - $scaleTop) < 0.001) {
                $label = '≥'.$label;
            } elseif (abs($v - $scaleBottom) < 0.001) {
                $label = '≤'.$label;
            }
            $yTicks[] = [
                'value' => $v,
                'label' => $label,
                'is_max' => abs($v - $stdMax) < 0.001,
                'is_min' => abs($v - $stdMin) < 0.001,
            ];
        }

        // Daftar titik plot 42 slot untuk SVG line chart
        $plotPoints = [];
        $slotFlatIndex = 0;
        foreach ($days as $day) {
            foreach ($slotHours as $sh) {
                $cell = $day['slots'][$sh];
                if ($cell !== null && $cell['ph'] !== null) {
                    $clamped = max($scaleBottom, min($scaleTop, $cell['ph']));
                    $yPct = ($scaleTop > $scaleBottom)
                        ? (($scaleTop - $clamped) / ($scaleTop - $scaleBottom)) * 100.0
                        : 50.0;
                    $plotPoints[] = [
                        'slot_index' => $slotFlatIndex,
                        'x_pct' => (($slotFlatIndex + 0.5) / 42.0) * 100.0,
                        'y_pct' => round($yPct, 2),
                        'ph' => $cell['ph'],
                        'oos' => $cell['oos'],
                        'label' => $day['day_name'].' '.$day['day_num'].' ('.$cell['time'].')',
                    ];
                }
                $slotFlatIndex++;
            }
        }

        return [
            'connected' => $connected,
            'error' => $error,
            'chromate' => $chromateMeta,
            'proses_name' => $prosesName,
            'year' => $year,
            'month' => $month,
            'week' => $week,
            'weeks' => $weeks,
            'selected_week' => $selectedWeek,
            'days' => array_values($days),
            'chemical_rows' => array_values($chemicalRowsMap ?? []),
            'slot_hours' => $slotHours,
            'std_min' => $stdMin,
            'std_max' => $stdMax,
            'scale_top' => $scaleTop,
            'scale_bottom' => $scaleBottom,
            'y_ticks' => $yTicks,
            'plot_points' => $plotPoints,
            'leaders' => [
                $leaderHeader[0] ?? 'Leader 1',
                $leaderHeader[1] ?? 'Leader 2',
            ],
            'spv_name' => $spvHeader ?: (\App\Models\ProductionLineSupervisor::getSupervisor($lineCode) ?: 'Ka. Line'),
            'digital_signatures' => [
                'manager' => $mgrSigner,
                'supervisor' => $spvSigner,
                'leaders' => array_values(array_slice($leaderSigners, 0, 2)),
            ],
            'doc_code' => 'FES-'.strtoupper($lineCode).'-0-007-0225',
        ];
    }

    /**
     * Bangun data lembar Check Sheet Oven 1 s/d 5 mingguan (Form FES-PZ6-0-008-0225)
     * dengan grafik temperatur (70–90 °C), Hasil Cek per 4 jam, serta Air Blower & Pintu Oven
     * yang diambil live dari `checksheet_autonomous_mtc` (`project_epindo`).
     *
     * @return array<string, mixed>
     */
    public function buildOvenSheet(
        string $lineCode,
        int $year,
        int $month,
        ?int $week = null,
        int $ovenNo = 1,
    ): array {
        $ovenNo = max(1, min(5, $ovenNo));
        $lineUpper = strtoupper($lineCode);
        $formCode = 'FES-'.$lineUpper.'-0-008-0225';

        // Bangun daftar minggu (Senin–Minggu) untuk bulan terpilih
        $firstOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
        $lastOfMonth = $firstOfMonth->copy()->endOfMonth()->startOfDay();
        $cursor = $firstOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $weeks = [];
        $wIdx = 1;
        while ($cursor->lte($lastOfMonth) && $wIdx <= 6) {
            $wStart = $cursor->copy();
            $wEnd = $cursor->copy()->addDays(6);
            $weeks[$wIdx] = [
                'number' => $wIdx,
                'start' => $wStart->toDateString(),
                'end' => $wEnd->toDateString(),
                'label' => "Minggu {$wIdx} (".$wStart->format('d/m').' – '.$wEnd->format('d/m').')',
            ];
            $cursor->addWeek();
            $wIdx++;
        }

        if ($week === null || ! isset($weeks[$week])) {
            $todayStr = now()->toDateString();
            $week = 1;
            foreach ($weeks as $num => $w) {
                if ($todayStr >= $w['start'] && $todayStr <= $w['end']) {
                    $week = $num;
                    break;
                }
            }
        }

        $selectedWeek = $weeks[$week];
        $startDate = \Carbon\Carbon::parse($selectedWeek['start'])->startOfDay();
        $endDate = \Carbon\Carbon::parse($selectedWeek['end'])->endOfDay();

        $dayNames = ['SENIN', 'SELASA', 'RABU', 'KAMIS', "JUM'AT", 'SABTU', 'MINGGU'];
        $slotHours = [0, 4, 8, 12, 16, 20];
        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $dt = $startDate->copy()->addDays($d);
            $iso = $dt->toDateString();
            $days[$iso] = [
                'iso' => $iso,
                'day_name' => $dayNames[$d],
                'day_num' => $dt->day,
                'in_month' => $dt->month === $month,
                'slots' => array_fill_keys($slotHours, null),        // hasil cek temperatur
                'blower' => array_fill_keys($slotHours, null),       // Air Blower per 4 jam (OK/NO)
                'pintu' => [0 => null, 1 => null, 2 => null],        // Pintu Oven per shift (3 shift/hari: 00-04, 08-12, 16-20)
                'leaders' => array_fill_keys($slotHours, null),      // Di cek Leader Line (6 slot)
                'spv_shifts' => [0 => null, 1 => null, 2 => null],   // Di periksa Kepala Line (3 shift)
                'notes' => [],
            ];
        }

        $stdMin = 70.0;
        $stdMax = 90.0;
        $sigLeaders = [];
        $sigSpv = null;
        $sigMgr = null;
        $defaultKaLine = \App\Models\ProductionLineSupervisor::getSupervisor($lineUpper) ?: 'Ka. Line';

        $shortName = static function (string $full): string {
            $parts = preg_split('/\s+/', trim($full)) ?: [];

            return $parts[0] ?? $full;
        };

        $matchOvenProc = static function (string $procName) use ($ovenNo): bool {
            $p = strtolower(trim($procName));
            if ($ovenNo === 1) {
                return $p === 'oven' || $p === 'oven 1' || $p === 'oven1';
            }

            return $p === "oven {$ovenNo}" || $p === "oven{$ovenNo}";
        };

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $conn = DB::connection('epindo_master');
                $aliases = $this->lineAliases($lineUpper);
                $inSql = implode(',', array_fill(0, count($aliases), '?'));

                $usersMap = [];
                try {
                    foreach ($conn->table('users')->get(['id', 'name']) as $u) {
                        $usersMap[(int) $u->id] = trim((string) $u->name);
                    }
                } catch (Throwable) {
                }

                // 1. Monitor Temperatures untuk Oven terpilih
                $tempRows = $conn->table('monitor_temperatures as t')
                    ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 't.id_analisa_proses')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'ap.id_proses')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $aliases)
                    ->whereBetween('t.shift', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->whereNull('t.deleted_at')
                    ->orderBy('t.shift')
                    ->orderBy('t.id')
                    ->get([
                        't.id', 't.temperature', 't.std_min', 't.std_max', 't.shift',
                        't.created_by', 't.lead_signed', 't.lead_signed_at',
                        't.spv_signed', 't.spv_signed_at', 't.manager_signed', 't.manager_signed_at',
                        't.spv_notes', 'pc.nama_proses',
                    ]);

                foreach ($tempRows as $r) {
                    if (! $matchOvenProc((string) ($r->nama_proses ?? ''))) {
                        continue;
                    }
                    if ($r->std_min !== null && (float) $r->std_min > 0) {
                        $stdMin = (float) $r->std_min;
                    }
                    if ($r->std_max !== null && (float) $r->std_max > 0) {
                        $stdMax = (float) $r->std_max;
                    }

                    $dt = \Carbon\Carbon::parse($r->shift);
                    $iso = $dt->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $slot = (int) (floor($dt->hour / 4) * 4);
                    if (! in_array($slot, $slotHours, true)) {
                        $slot = 0;
                    }
                    // Jika slot sudah terisi, geser ke slot kosong terdekat di hari yang sama
                    if ($days[$iso]['slots'][$slot] !== null) {
                        foreach ($slotHours as $altSlot) {
                            if ($days[$iso]['slots'][$altSlot] === null && $altSlot >= $slot) {
                                $slot = $altSlot;
                                break;
                            }
                        }
                    }
                    $shiftIdx = (int) floor($dt->hour / 8); // 0: 00-07, 1: 08-15, 2: 16-23

                    $val = $r->temperature !== null ? round((float) $r->temperature, 1) : null;
                    $days[$iso]['slots'][$slot] = $val;

                    $resolveUser = static function ($signedField, $fallbackId = null, ?string $default = null) use ($usersMap): ?string {
                        if (is_numeric($signedField) && (int) $signedField > 1 && isset($usersMap[(int) $signedField])) {
                            return $usersMap[(int) $signedField];
                        }
                        if (is_string($signedField) && trim($signedField) !== '' && ! in_array(strtolower(trim($signedField)), ['0', '1', 'true', 'false'], true)) {
                            return trim($signedField);
                        }
                        if ($fallbackId && is_numeric($fallbackId) && isset($usersMap[(int) $fallbackId])) {
                            return $usersMap[(int) $fallbackId];
                        }

                        return $default;
                    };

                    $picFull = $resolveUser($r->lead_signed, $r->created_by, null);
                    if ($picFull) {
                        $days[$iso]['leaders'][$slot] = $shortName($picFull);
                        if (! isset($sigLeaders[$picFull]) && count($sigLeaders) < 2) {
                            $sigLeaders[$picFull] = [
                                'name' => $picFull,
                                'short' => $shortName($picFull),
                                'signed_at' => $r->lead_signed_at ? date('d/m H:i', strtotime((string) $r->lead_signed_at)) : $dt->format('d/m H:i'),
                                'hash' => strtoupper(substr(md5('oven-lead-'.$r->id.'-'.$picFull), 0, 6)),
                            ];
                        }
                    }

                    if (! empty($r->spv_signed_at) || ! empty($r->spv_signed)) {
                        $spvFull = $resolveUser($r->spv_signed, null, $defaultKaLine) ?? $defaultKaLine;
                        $days[$iso]['spv_shifts'][$shiftIdx] = $shortName($spvFull);
                        if ($sigSpv === null) {
                            $sigSpv = [
                                'name' => $spvFull,
                                'short' => $shortName($spvFull),
                                'signed_at' => $r->spv_signed_at ? date('d/m H:i', strtotime((string) $r->spv_signed_at)) : $dt->format('d/m H:i'),
                                'hash' => strtoupper(substr(md5('oven-spv-'.$r->id.'-'.$spvFull), 0, 6)),
                            ];
                        }
                    }

                    if ((! empty($r->manager_signed_at) || ! empty($r->manager_signed)) && $sigMgr === null) {
                        $mgrFull = $resolveUser($r->manager_signed, null, 'Ka. Produksi') ?? 'Ka. Produksi';
                        $sigMgr = [
                            'name' => $mgrFull,
                            'short' => $shortName($mgrFull),
                            'signed_at' => $r->manager_signed_at ? date('d/m H:i', strtotime((string) $r->manager_signed_at)) : $dt->format('d/m H:i'),
                            'hash' => strtoupper(substr(md5('oven-mgr-'.$r->id.'-'.$mgrFull), 0, 6)),
                        ];
                    }

                    if (filled($r->spv_notes)) {
                        $n = trim((string) $r->spv_notes);
                        $days[$iso]['notes'][$n] = $n;
                    }
                }

                // 2. Autonomous Maintenance untuk Air Blower & Pintu Oven pada Oven terpilih
                $amRows = $conn->table('checksheet_autonomous_mtc as cam')
                    ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'aml.id_proses')
                    ->whereRaw("UPPER(aml.line) IN ({$inSql})", $aliases)
                    ->whereBetween('cam.periode', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->whereNull('cam.deleted_at')
                    ->orderBy('cam.periode')
                    ->orderBy('cam.id')
                    ->get([
                        'cam.id', 'cam.checked', 'cam.periode', 'cam.spv_notes',
                        'aml.item_check', 'pc.nama_proses',
                    ]);

                foreach ($amRows as $ar) {
                    if (! $matchOvenProc((string) ($ar->nama_proses ?? ''))) {
                        continue;
                    }
                    $dt = \Carbon\Carbon::parse($ar->periode);
                    $iso = $dt->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $itemLow = strtolower(trim((string) ($ar->item_check ?? '')));
                    $statusVal = ! empty($ar->checked) ? 'OK' : 'NO';
                    $slot = (int) (floor($dt->hour / 4) * 4);
                    if (! in_array($slot, $slotHours, true)) {
                        $slot = 8;
                    }
                    $shiftIdx = (int) floor($dt->hour / 8);

                    if (str_contains($itemLow, 'blower') || str_contains($itemLow, 'fan')) {
                        $days[$iso]['blower'][$slot] = $statusVal;
                    } elseif (str_contains($itemLow, 'pintu')) {
                        $days[$iso]['pintu'][$shiftIdx] = $statusVal;
                    }

                    if (filled($ar->spv_notes)) {
                        $n = trim((string) $ar->spv_notes);
                        $days[$iso]['notes'][$n] = $n;
                    }
                }
            } catch (Throwable) {
            }
        }

        // Skala Y-axis sesuai form 08-CS.Oven: ≥94, 90, 86, 82, 78, 74, 70, ≤66
        $yTicks = [94.0, 90.0, 86.0, 82.0, 78.0, 74.0, 70.0, 66.0];
        $yTop = 94.0;
        $yBot = 66.0;
        $ySpan = max(1.0, $yTop - $yBot);

        $plotPoints = [];
        $dayList = array_values($days);
        foreach ($dayList as $dIdx => $day) {
            foreach ($slotHours as $sIdx => $hr) {
                $val = $day['slots'][$hr];
                if ($val === null) {
                    continue;
                }
                $clamped = max($yBot, min($yTop, (float) $val));
                $colIndex = ($dIdx * 6) + $sIdx;
                $xPct = (($colIndex + 0.5) / 42.0) * 100.0;
                $yPct = (($yTop - $clamped) / $ySpan) * 100.0;
                $plotPoints[] = [
                    'x_pct' => round($xPct, 3),
                    'y_pct' => round($yPct, 3),
                    'val' => $val,
                    'oos' => ($val < $stdMin || $val > $stdMax),
                ];
            }
        }

        $stdMaxYPct = round((($yTop - max($yBot, min($yTop, $stdMax))) / $ySpan) * 100.0, 3);
        $stdMinYPct = round((($yTop - max($yBot, min($yTop, $stdMin))) / $ySpan) * 100.0, 3);

        return [
            'oven_no' => $ovenNo,
            'title' => "CHECK SHEET OVEN {$ovenNo}",
            'form_code' => $formCode,
            'line_code' => $lineUpper,
            'year' => $year,
            'month' => $month,
            'week' => $week,
            'weeks' => array_values($weeks),
            'selected_week' => $selectedWeek,
            'days' => $dayList,
            'slot_hours' => $slotHours,
            'y_ticks' => $yTicks,
            'std_min' => $stdMin,
            'std_max' => $stdMax,
            'std_min_y_pct' => $stdMinYPct,
            'std_max_y_pct' => $stdMaxYPct,
            'plot_points' => $plotPoints,
            'digital_signatures' => [
                'manager' => $sigMgr,
                'supervisor' => $sigSpv,
                'leaders' => array_values($sigLeaders),
            ],
        ];
    }

    /**
     * Bangun data lembar Check Sheet Temperatur Pretreatment (Degreasing, Anodic 1, Cathodic, Anodic 2)
     * sesuai Form 01-CS.Deg (FES-PZ6-0-001-0225 s/d 004-0225):
     * Grafik Temperatur (50–70 °C, skala ≥74 s/d ≤46), Hasil Cek per 4 jam, serta 5 item Autonomous Maintenance
     * (Level Larutan, Bak proses, Valve steam(Selenoid), Valve By pass steam, Oli disirkulasi).
     *
     * @return array<string, mixed>
     */
    public function buildPretreatmentTempSheet(
        string $lineCode,
        int $year,
        int $month,
        ?int $week = null,
        string $procKey = 'degreasing',
    ): array {
        $lineUpper = strtoupper($lineCode);
        $procMetaMap = [
            'degreasing' => [
                'key' => 'degreasing',
                'title' => 'CHECK SHEET DEGREASING',
                'short' => 'Degreasing',
                'form_no' => '001',
            ],
            'anodic1' => [
                'key' => 'anodic1',
                'title' => 'CHECK SHEET ANODIC 1',
                'short' => 'Anodic 1',
                'form_no' => '002',
            ],
            'cathodic' => [
                'key' => 'cathodic',
                'title' => 'CHECK SHEET CATHODIC',
                'short' => 'Cathodic',
                'form_no' => '003',
            ],
            'anodic2' => [
                'key' => 'anodic2',
                'title' => 'CHECK SHEET ANODIC 2',
                'short' => 'Anodic 2',
                'form_no' => '004',
            ],
        ];
        $procKey = isset($procMetaMap[$procKey]) ? $procKey : 'degreasing';
        $meta = $procMetaMap[$procKey];
        $formCode = 'FES-'.$lineUpper.'-0-'.$meta['form_no'].'-0225';

        // Bangun daftar minggu (Senin–Minggu) untuk bulan terpilih
        $firstOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
        $lastOfMonth = $firstOfMonth->copy()->endOfMonth()->startOfDay();
        $cursor = $firstOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $weeks = [];
        $wIdx = 1;
        while ($cursor->lte($lastOfMonth) && $wIdx <= 6) {
            $wStart = $cursor->copy();
            $wEnd = $cursor->copy()->addDays(6);
            $weeks[$wIdx] = [
                'number' => $wIdx,
                'start' => $wStart->toDateString(),
                'end' => $wEnd->toDateString(),
                'label' => "Minggu {$wIdx} (".$wStart->format('d/m').' – '.$wEnd->format('d/m').')',
            ];
            $cursor->addWeek();
            $wIdx++;
        }

        if ($week === null || ! isset($weeks[$week])) {
            $todayStr = now()->toDateString();
            $week = 1;
            foreach ($weeks as $num => $w) {
                if ($todayStr >= $w['start'] && $todayStr <= $w['end']) {
                    $week = $num;
                    break;
                }
            }
        }

        $selectedWeek = $weeks[$week];
        $startDate = \Carbon\Carbon::parse($selectedWeek['start'])->startOfDay();
        $endDate = \Carbon\Carbon::parse($selectedWeek['end'])->endOfDay();

        $dayNames = ['SENIN', 'SELASA', 'RABU', 'KAMIS', "JUM'AT", 'SABTU', 'MINGGU'];
        $slotHours = [0, 4, 8, 12, 16, 20];
        $amKeys = ['level', 'bak', 'valve_steam', 'valve_bypass', 'oli'];
        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $dt = $startDate->copy()->addDays($d);
            $iso = $dt->toDateString();
            $amGrid = [];
            foreach ($amKeys as $ak) {
                $amGrid[$ak] = [0 => null, 1 => null, 2 => null]; // 3 shift/hari
            }
            $days[$iso] = [
                'iso' => $iso,
                'day_name' => $dayNames[$d],
                'day_num' => $dt->day,
                'in_month' => $dt->month === $month,
                'slots' => array_fill_keys($slotHours, null),
                'am' => $amGrid,
                'leaders' => array_fill_keys($slotHours, null),
                'spv_shifts' => [0 => null, 1 => null, 2 => null],
                'notes' => [],
            ];
        }

        $stdMin = 50.0;
        $stdMax = 70.0;
        $sigLeaders = [];
        $sigSpv = null;
        $sigMgr = null;
        $defaultKaLine = \App\Models\ProductionLineSupervisor::getSupervisor($lineUpper) ?: 'Ka. Line';

        $shortName = static function (string $full): string {
            $parts = preg_split('/\s+/', trim($full)) ?: [];

            return $parts[0] ?? $full;
        };

        $matchProc = static function (string $procName) use ($procKey): bool {
            $p = strtolower(trim($procName));

            return match ($procKey) {
                'degreasing' => str_contains($p, 'degres') || str_contains($p, 'degreas'),
                'anodic1' => str_contains($p, 'anodic 1') || $p === 'anodic1',
                'cathodic' => str_contains($p, 'cathod') || str_contains($p, 'chatod'),
                'anodic2' => (str_contains($p, 'anodic 2') || $p === 'anodic2') && ! str_contains($p, 'cathod') && ! str_contains($p, 'chatod'),
                default => false,
            };
        };

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $conn = DB::connection('epindo_master');
                $aliases = $this->lineAliases($lineUpper);
                $inSql = implode(',', array_fill(0, count($aliases), '?'));

                $usersMap = [];
                try {
                    foreach ($conn->table('users')->get(['id', 'name']) as $u) {
                        $usersMap[(int) $u->id] = trim((string) $u->name);
                    }
                } catch (Throwable) {
                }

                $resolveUser = static function ($signedField, $fallbackId = null, ?string $default = null) use ($usersMap): ?string {
                    if (is_numeric($signedField) && (int) $signedField > 1 && isset($usersMap[(int) $signedField])) {
                        return $usersMap[(int) $signedField];
                    }
                    if (is_string($signedField) && trim($signedField) !== '' && ! in_array(strtolower(trim($signedField)), ['0', '1', 'true', 'false'], true)) {
                        return trim($signedField);
                    }
                    if ($fallbackId && is_numeric($fallbackId) && isset($usersMap[(int) $fallbackId])) {
                        return $usersMap[(int) $fallbackId];
                    }

                    return $default;
                };

                // 1. Monitor Temperatures untuk proses terpilih
                $tempRows = $conn->table('monitor_temperatures as t')
                    ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 't.id_analisa_proses')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'ap.id_proses')
                    ->whereRaw("UPPER(t.line) IN ({$inSql})", $aliases)
                    ->whereBetween('t.shift', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->whereNull('t.deleted_at')
                    ->orderBy('t.shift')
                    ->orderBy('t.id')
                    ->get([
                        't.id', 't.temperature', 't.std_min', 't.std_max', 't.shift',
                        't.created_by', 't.lead_signed', 't.lead_signed_at',
                        't.spv_signed', 't.spv_signed_at', 't.manager_signed', 't.manager_signed_at',
                        't.spv_notes', 'pc.nama_proses',
                    ]);

                foreach ($tempRows as $r) {
                    if (! $matchProc((string) ($r->nama_proses ?? ''))) {
                        continue;
                    }
                    if ($r->std_min !== null && (float) $r->std_min > 0) {
                        $stdMin = (float) $r->std_min;
                    }
                    if ($r->std_max !== null && (float) $r->std_max > 0) {
                        $stdMax = (float) $r->std_max;
                    }

                    $dt = \Carbon\Carbon::parse($r->shift);
                    $iso = $dt->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $slot = (int) (floor($dt->hour / 4) * 4);
                    if (! in_array($slot, $slotHours, true)) {
                        $slot = 0;
                    }
                    if ($days[$iso]['slots'][$slot] !== null) {
                        foreach ($slotHours as $altSlot) {
                            if ($days[$iso]['slots'][$altSlot] === null && $altSlot >= $slot) {
                                $slot = $altSlot;
                                break;
                            }
                        }
                    }
                    $shiftIdx = (int) floor($dt->hour / 8);

                    $val = $r->temperature !== null ? round((float) $r->temperature, 1) : null;
                    $days[$iso]['slots'][$slot] = $val;

                    $picFull = $resolveUser($r->lead_signed, $r->created_by, null);
                    if ($picFull) {
                        $days[$iso]['leaders'][$slot] = $shortName($picFull);
                        if (! isset($sigLeaders[$picFull]) && count($sigLeaders) < 2) {
                            $sigLeaders[$picFull] = [
                                'name' => $picFull,
                                'short' => $shortName($picFull),
                                'signed_at' => $r->lead_signed_at ? date('d/m H:i', strtotime((string) $r->lead_signed_at)) : $dt->format('d/m H:i'),
                                'hash' => strtoupper(substr(md5('pt-lead-'.$procKey.'-'.$r->id.'-'.$picFull), 0, 6)),
                            ];
                        }
                    }

                    if (! empty($r->spv_signed_at) || ! empty($r->spv_signed)) {
                        $spvFull = $resolveUser($r->spv_signed, null, $defaultKaLine) ?? $defaultKaLine;
                        $days[$iso]['spv_shifts'][$shiftIdx] = $shortName($spvFull);
                        if ($sigSpv === null) {
                            $sigSpv = [
                                'name' => $spvFull,
                                'short' => $shortName($spvFull),
                                'signed_at' => $r->spv_signed_at ? date('d/m H:i', strtotime((string) $r->spv_signed_at)) : $dt->format('d/m H:i'),
                                'hash' => strtoupper(substr(md5('pt-spv-'.$procKey.'-'.$r->id.'-'.$spvFull), 0, 6)),
                            ];
                        }
                    }

                    if ((! empty($r->manager_signed_at) || ! empty($r->manager_signed)) && $sigMgr === null) {
                        $mgrFull = $resolveUser($r->manager_signed, null, 'Ka. Produksi') ?? 'Ka. Produksi';
                        $sigMgr = [
                            'name' => $mgrFull,
                            'short' => $shortName($mgrFull),
                            'signed_at' => $r->manager_signed_at ? date('d/m H:i', strtotime((string) $r->manager_signed_at)) : $dt->format('d/m H:i'),
                            'hash' => strtoupper(substr(md5('pt-mgr-'.$procKey.'-'.$r->id.'-'.$mgrFull), 0, 6)),
                        ];
                    }

                    if (filled($r->spv_notes)) {
                        $n = trim((string) $r->spv_notes);
                        $days[$iso]['notes'][$n] = $n;
                    }
                }

                // 2. Autonomous Maintenance (Level Larutan, Bak proses, Valve steam, Valve By pass steam, Oli disirkulasi)
                $amRows = $conn->table('checksheet_autonomous_mtc as cam')
                    ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'aml.id_proses')
                    ->whereRaw("UPPER(aml.line) IN ({$inSql})", $aliases)
                    ->whereBetween('cam.periode', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->whereNull('cam.deleted_at')
                    ->orderBy('cam.periode')
                    ->orderBy('cam.id')
                    ->get([
                        'cam.id', 'cam.checked', 'cam.periode', 'cam.spv_notes',
                        'aml.item_check', 'pc.nama_proses',
                    ]);

                foreach ($amRows as $ar) {
                    if (! $matchProc((string) ($ar->nama_proses ?? ''))) {
                        continue;
                    }
                    $dt = \Carbon\Carbon::parse($ar->periode);
                    $iso = $dt->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $itemLow = strtolower(trim((string) ($ar->item_check ?? '')));
                    $statusVal = ! empty($ar->checked) ? 'OK' : 'NO';
                    $shiftIdx = (int) floor($dt->hour / 8);

                    if (str_contains($itemLow, 'level')) {
                        $days[$iso]['am']['level'][$shiftIdx] = $statusVal;
                    } elseif (str_contains($itemLow, 'bak')) {
                        $days[$iso]['am']['bak'][$shiftIdx] = $statusVal;
                    } elseif (str_contains($itemLow, 'by pass') || str_contains($itemLow, 'bypass')) {
                        $days[$iso]['am']['valve_bypass'][$shiftIdx] = $statusVal;
                    } elseif (str_contains($itemLow, 'valve') || str_contains($itemLow, 'selenoid') || str_contains($itemLow, 'steam')) {
                        $days[$iso]['am']['valve_steam'][$shiftIdx] = $statusVal;
                    } elseif (str_contains($itemLow, 'oli') || str_contains($itemLow, 'sirkulasi')) {
                        $days[$iso]['am']['oli'][$shiftIdx] = $statusVal;
                    }

                    if (filled($ar->spv_notes)) {
                        $n = trim((string) $ar->spv_notes);
                        $days[$iso]['notes'][$n] = $n;
                    }
                }
            } catch (Throwable) {
            }
        }

        // Skala Y-axis sesuai form 01-CS.Deg: ≥74, 70, 66, 62, 58, 54, 50, ≤46
        $yTicks = [74.0, 70.0, 66.0, 62.0, 58.0, 54.0, 50.0, 46.0];
        $yTop = 74.0;
        $yBot = 46.0;
        $ySpan = max(1.0, $yTop - $yBot);

        $plotPoints = [];
        $dayList = array_values($days);
        foreach ($dayList as $dIdx => $day) {
            foreach ($slotHours as $sIdx => $hr) {
                $val = $day['slots'][$hr];
                if ($val === null) {
                    continue;
                }
                $clamped = max($yBot, min($yTop, (float) $val));
                $colIndex = ($dIdx * 6) + $sIdx;
                $xPct = (($colIndex + 0.5) / 42.0) * 100.0;
                $yPct = (($yTop - $clamped) / $ySpan) * 100.0;
                $plotPoints[] = [
                    'x_pct' => round($xPct, 3),
                    'y_pct' => round($yPct, 3),
                    'val' => $val,
                    'oos' => ($val < $stdMin || $val > $stdMax),
                ];
            }
        }

        $stdMaxYPct = round((($yTop - max($yBot, min($yTop, $stdMax))) / $ySpan) * 100.0, 3);
        $stdMinYPct = round((($yTop - max($yBot, min($yTop, $stdMin))) / $ySpan) * 100.0, 3);

        return [
            'proc_key' => $procKey,
            'title' => $meta['title'],
            'short' => $meta['short'],
            'form_code' => $formCode,
            'line_code' => $lineUpper,
            'year' => $year,
            'month' => $month,
            'week' => $week,
            'weeks' => array_values($weeks),
            'selected_week' => $selectedWeek,
            'days' => $dayList,
            'slot_hours' => $slotHours,
            'y_ticks' => $yTicks,
            'std_min' => $stdMin,
            'std_max' => $stdMax,
            'std_min_y_pct' => $stdMinYPct,
            'std_max_y_pct' => $stdMaxYPct,
            'plot_points' => $plotPoints,
            'digital_signatures' => [
                'manager' => $sigMgr,
                'supervisor' => $sigSpv,
                'leaders' => array_values($sigLeaders),
            ],
        ];
    }

    /**
     * Bangun data lembar Laporan Pemagnetan mingguan (Form 13.Lap.Pemagnetan / FES-PZ6-0-013-0225)
     * 35 tangki proses × 6 hari kerja (Senin–Sabtu) × 3 shift dari data live `laporan_pemagnetan` + `part_pemagnetan`
     * serta status pengecekan `checksheet_autonomous_mtc` (`project_epindo`).
     *
     * @return array<string, mixed>
     */
    public function buildPemagnetanSheet(
        string $lineCode,
        int $year,
        int $month,
        ?int $week = null,
    ): array {
        $lineUpper = strtoupper($lineCode);
        $formCode = 'FES-'.$lineUpper.'-0-013-0225';

        // Daftar 35 tangki proses sesuai urutan standar Form 13.Lap.Pemagnetan
        $tankDefs = [
            1  => ['label' => 'Degreasing',       'match' => ['degres', 'degreas']],
            2  => ['label' => 'Anodic 1',         'match' => ['anodic 1', 'anodic1']],
            3  => ['label' => 'Water rinse 1',    'match' => ['rinse 1', 'rensing 1', 'rinsing 1']],
            4  => ['label' => 'Pickling 1',       'match' => ['pickling 1', 'pickling1']],
            5  => ['label' => 'Pickling 2',       'match' => ['pickling 2', 'pickling2']],
            6  => ['label' => 'Water rinse 3',    'match' => ['rinse 3', 'rensing 3', 'rinsing 3']],
            7  => ['label' => 'Water rinse 4',    'match' => ['rinse 4', 'rensing 4', 'rinsing 4']],
            8  => ['label' => 'Cathodic',         'match' => ['cathod', 'chatod']],
            9  => ['label' => 'Anodic 2',         'match' => ['anodic 2', 'anodic2'], 'exclude' => ['cathod', 'chatod']],
            10 => ['label' => 'Water rinse 5',    'match' => ['rinse 5', 'rensing 5', 'rinsing 5']],
            11 => ['label' => 'Water rinse 6',    'match' => ['rinse 6', 'rensing 6', 'rinsing 6']],
            12 => ['label' => 'Neutral HCL',      'match' => ['neutral hcl', 'netral hcl']],
            13 => ['label' => 'Water rinse 7',    'match' => ['rinse 7', 'rensing 7', 'rinsing 7']],
            14 => ['label' => 'Ultrasonic 1',     'match' => ['ultrasonic 1', 'ultrasonic1']],
            15 => ['label' => 'Water rinse 8',    'match' => ['rinse 8', 'rensing 8', 'rinsing 8']],
            16 => ['label' => 'Neutral NaOH',     'match' => ['neutral naoh', 'netral naoh']],
            17 => ['label' => 'Plating',          'match' => ['plating']],
            18 => ['label' => 'Water rinse 9',    'match' => ['rinse 9', 'rensing 9', 'rinsing 9']],
            19 => ['label' => 'Ultrasonic 2',     'match' => ['ultrasonic 2', 'ultrasonic2']],
            20 => ['label' => 'Water rinse 10',   'match' => ['rinse 10', 'rensing 10', 'rinsing 10']],
            21 => ['label' => 'Water rinse 11',   'match' => ['rinse 11', 'rensing 11', 'rinsing 11']],
            22 => ['label' => 'Activasi 1/2',     'match' => ['activasi', 'activation', 'aktivasi']],
            23 => ['label' => 'Water rinse 12a',  'match' => ['rinse 12a', 'rensing 12a', 'rinsing 12a', 'rinse 12', 'rensing 12']],
            24 => ['label' => 'Water rinse 12b',  'match' => ['rinse 12b', 'rensing 12b', 'rinsing 12b']],
            25 => ['label' => 'Blue Chromating',  'match' => ['blue chrom', 'chromating blue', 'blue']],
            26 => ['label' => 'Water rinse 13',   'match' => ['rinse 13', 'rensing 13', 'rinsing 13']],
            27 => ['label' => 'Water rinse 14',   'match' => ['rinse 14', 'rensing 14', 'rinsing 14']],
            28 => ['label' => 'Yellow Chromating','match' => ['yellow chrom', 'chromating yellow', 'yellow']],
            29 => ['label' => 'Water rinse 15',   'match' => ['rinse 15', 'rensing 15', 'rinsing 15']],
            30 => ['label' => 'Water rinse 16',   'match' => ['rinse 16', 'rensing 16', 'rinsing 16']],
            31 => ['label' => 'Black Chromating', 'match' => ['black chrom', 'chromating black']],
            32 => ['label' => 'Water rinse 17',   'match' => ['rinse 17', 'rensing 17', 'rinsing 17']],
            33 => ['label' => 'Water rinse 18',   'match' => ['rinse 18', 'rensing 18', 'rinsing 18']],
            34 => ['label' => 'Sealing',          'match' => ['sealing', 'sealer']],
            35 => ['label' => 'Oven',             'match' => ['oven']],
        ];

        // Bangun daftar minggu (Senin–Sabtu) untuk bulan terpilih
        $firstOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
        $lastOfMonth = $firstOfMonth->copy()->endOfMonth()->startOfDay();
        $cursor = $firstOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $weeks = [];
        $wIdx = 1;
        while ($cursor->lte($lastOfMonth) && $wIdx <= 6) {
            $wStart = $cursor->copy();
            $wEnd = $cursor->copy()->addDays(5); // Senin–Sabtu
            $weeks[$wIdx] = [
                'number' => $wIdx,
                'start' => $wStart->toDateString(),
                'end' => $wEnd->toDateString(),
                'label' => "Minggu {$wIdx} (".$wStart->format('d/m').' – '.$wEnd->format('d/m').')',
            ];
            $cursor->addWeek();
            $wIdx++;
        }

        if ($week === null || ! isset($weeks[$week])) {
            $todayStr = now()->toDateString();
            $week = 1;
            foreach ($weeks as $num => $w) {
                if ($todayStr >= $w['start'] && $todayStr <= $w['end']) {
                    $week = $num;
                    break;
                }
            }
        }

        $selectedWeek = $weeks[$week];
        $startDate = \Carbon\Carbon::parse($selectedWeek['start'])->startOfDay();
        $endDate = \Carbon\Carbon::parse($selectedWeek['end'])->endOfDay();

        $dayNames = ['SENIN', 'SELASA', 'RABU', 'KAMIS', "JUM'AT", 'SABTU'];
        $days = [];
        for ($d = 0; $d < 6; $d++) {
            $dt = $startDate->copy()->addDays($d);
            $iso = $dt->toDateString();
            $days[$iso] = [
                'iso' => $iso,
                'day_name' => $dayNames[$d],
                'date_label' => $dt->format('d/m/Y'),
                'day_num' => $dt->day,
                'leaders' => [1 => null, 2 => null, 3 => null],
                'spv' => [1 => null, 2 => null, 3 => null],
                'part_totals' => [], // [partname => qty] untuk catatan part dominan jatuh
                'notes' => [],
            ];
        }

        $grid = [];
        foreach ($tankDefs as $no => $def) {
            $rowCells = [];
            foreach (array_keys($days) as $iso) {
                $rowCells[$iso] = [1 => null, 2 => null, 3 => null];
            }
            $grid[$no] = [
                'no' => $no,
                'label' => $def['label'],
                'cells' => $rowCells,
            ];
        }

        $resolveTankNo = static function (string $procName) use ($tankDefs): ?int {
            $p = strtolower(trim($procName));
            if ($p === '') {
                return null;
            }
            // Cek kecocokan spesifik terlebih dahulu (mis. 12b sebelum 12a, 10..18 sebelum 1)
            $order = [24, 23, 20, 21, 26, 27, 29, 30, 32, 33, 8, 9, 2, 1, 4, 5, 3, 6, 7, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 22, 25, 28, 31, 34, 35];
            foreach ($order as $no) {
                $def = $tankDefs[$no];
                if (! empty($def['exclude'])) {
                    $excluded = false;
                    foreach ($def['exclude'] as $ex) {
                        if (str_contains($p, $ex)) {
                            $excluded = true;
                            break;
                        }
                    }
                    if ($excluded) {
                        continue;
                    }
                }
                foreach ($def['match'] as $kw) {
                    // Untuk "rinse 1", pastikan bukan "rinse 10".."18"
                    if (preg_match('/\b'.preg_quote($kw, '/').'\b/', $p) || (str_contains($p, $kw) && ! preg_match('/\d$/', $kw))) {
                        return $no;
                    }
                }
            }

            return null;
        };

        $sigLeaders = [];
        $sigSpv = null;
        $defaultKaLine = \App\Models\ProductionLineSupervisor::getSupervisor($lineUpper) ?: 'Ka. Line';
        $shortName = static function (string $full): string {
            $parts = preg_split('/\s+/', trim($full)) ?: [];

            return $parts[0] ?? $full;
        };

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $conn = DB::connection('epindo_master');
                $aliases = $this->lineAliases($lineUpper);
                $inSql = implode(',', array_fill(0, count($aliases), '?'));

                $usersMap = [];
                try {
                    foreach ($conn->table('users')->get(['id', 'name']) as $u) {
                        $usersMap[(int) $u->id] = trim((string) $u->name);
                    }
                } catch (Throwable) {
                }

                // 1. Ambil data laporan_pemagnetan + part_pemagnetan pada minggu terpilih
                $magRows = $conn->table('laporan_pemagnetan as lp')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'lp.id_proses')
                    ->whereRaw("UPPER(lp.line) IN ({$inSql})", $aliases)
                    ->whereBetween('lp.periode', [$startDate->toDateString(), $endDate->toDateString()])
                    ->whereNull('lp.deleted_at')
                    ->orderBy('lp.periode')
                    ->orderBy('lp.shift_number')
                    ->orderBy('lp.id')
                    ->get([
                        'lp.id', 'lp.periode', 'lp.shift_number',
                        'lp.created_by', 'lp.lead_signed_by', 'lp.lead_signed_at',
                        'lp.spv_signed_by', 'lp.spv_signed_at', 'lp.spv_notes',
                        'pc.nama_proses',
                    ]);

                $magIds = $magRows->pluck('id')->all();
                $partsByLap = [];
                if (! empty($magIds)) {
                    $partRows = $conn->table('part_pemagnetan as pp')
                        ->leftJoin('part_all as pa', 'pa.part_id', '=', 'pp.id_part')
                        ->whereIn('pp.id_laporan_pemagnetan', $magIds)
                        ->get(['pp.id_laporan_pemagnetan', 'pp.id_part', 'pp.qty', 'pa.partname']);
                    foreach ($partRows as $pr) {
                        $partsByLap[$pr->id_laporan_pemagnetan][] = [
                            'partname' => trim((string) ($pr->partname ?: "Part #{$pr->id_part}")),
                            'qty' => (int) $pr->qty,
                        ];
                    }
                }

                foreach ($magRows as $r) {
                    $iso = \Carbon\Carbon::parse((string) $r->periode)->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $sh = max(1, min(3, (int) ($r->shift_number ?: 1)));
                    $tankNo = $resolveTankNo((string) ($r->nama_proses ?? ''));

                    $parts = $partsByLap[$r->id] ?? [];
                    $qtySum = array_sum(array_column($parts, 'qty'));

                    if ($tankNo !== null) {
                        $prev = $grid[$tankNo]['cells'][$iso][$sh];
                        $grid[$tankNo]['cells'][$iso][$sh] = ($prev === null ? 0 : $prev) + $qtySum;
                    }

                    foreach ($parts as $pItem) {
                        if ($pItem['qty'] > 0) {
                            $pn = $pItem['partname'];
                            $days[$iso]['part_totals'][$pn] = ($days[$iso]['part_totals'][$pn] ?? 0) + $pItem['qty'];
                        }
                    }

                    $picId = (int) ($r->lead_signed_by ?: $r->created_by ?: 0);
                    $picFull = ($picId > 0 && isset($usersMap[$picId])) ? $usersMap[$picId] : null;
                    if ($picFull) {
                        $days[$iso]['leaders'][$sh] = $shortName($picFull);
                        if (! isset($sigLeaders[$picFull]) && count($sigLeaders) < 3) {
                            $sigLeaders[$picFull] = [
                                'name' => $picFull,
                                'short' => $shortName($picFull),
                                'signed_at' => $r->lead_signed_at ? date('d/m H:i', strtotime((string) $r->lead_signed_at)) : $iso,
                                'hash' => strtoupper(substr(md5('mag-lead-'.$r->id.'-'.$picFull), 0, 6)),
                            ];
                        }
                    }

                    if (! empty($r->spv_signed_at)) {
                        $spvId = (int) ($r->spv_signed_by ?? 0);
                        $spvFull = ($spvId > 0 && isset($usersMap[$spvId])) ? $usersMap[$spvId] : $defaultKaLine;
                        $days[$iso]['spv'][$sh] = $shortName($spvFull);
                        if ($sigSpv === null) {
                            $sigSpv = [
                                'name' => $spvFull,
                                'short' => $shortName($spvFull),
                                'signed_at' => date('d/m H:i', strtotime((string) $r->spv_signed_at)),
                                'hash' => strtoupper(substr(md5('mag-spv-'.$r->id.'-'.$spvFull), 0, 6)),
                            ];
                        }
                    }

                    $note = trim((string) ($r->spv_notes ?? ''));
                    if ($note !== '' && ! in_array(strtolower($note), ['ok', 'oke', '-'], true)) {
                        $days[$iso]['notes'][$note] = $note;
                    }
                }

                // 2. Lengkapi status pengecekan dari checksheet_autonomous_mtc (bila shift sudah dicek AM namun belum ada part jatuh)
                $amRows = $conn->table('checksheet_autonomous_mtc as cam')
                    ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'aml.id_proses')
                    ->whereRaw("UPPER(aml.line) IN ({$inSql})", $aliases)
                    ->whereBetween('cam.periode', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->whereNull('cam.deleted_at')
                    ->get([
                        'cam.id', 'cam.periode', 'cam.created_by', 'cam.lead_signed_by', 'cam.lead_signed_at',
                        'cam.spv_signed_by', 'cam.spv_signed_at', 'pc.nama_proses',
                    ]);

                foreach ($amRows as $ar) {
                    $dt = \Carbon\Carbon::parse((string) $ar->periode);
                    $iso = $dt->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $sh = min(3, max(1, (int) floor($dt->hour / 8) + 1));
                    $tankNo = $resolveTankNo((string) ($ar->nama_proses ?? ''));
                    if ($tankNo !== null && $grid[$tankNo]['cells'][$iso][$sh] === null) {
                        $grid[$tankNo]['cells'][$iso][$sh] = 0;
                    }
                    if ($days[$iso]['leaders'][$sh] === null) {
                        $picId = (int) ($ar->lead_signed_by ?: $ar->created_by ?: 0);
                        if ($picId > 0 && isset($usersMap[$picId])) {
                            $days[$iso]['leaders'][$sh] = $shortName($usersMap[$picId]);
                        }
                    }
                    if ($days[$iso]['spv'][$sh] === null && ! empty($ar->spv_signed_at)) {
                        $spvId = (int) ($ar->spv_signed_by ?? 0);
                        $spvFull = ($spvId > 0 && isset($usersMap[$spvId])) ? $usersMap[$spvId] : $defaultKaLine;
                        $days[$iso]['spv'][$sh] = $shortName($spvFull);
                    }
                }
            } catch (Throwable) {
            }
        }

        // Susun teks catatan part dominan jatuh per hari
        foreach ($days as $iso => $d) {
            $pt = $d['part_totals'];
            arsort($pt);
            $topParts = [];
            foreach (array_slice($pt, 0, 4, true) as $pName => $pQty) {
                $topParts[] = "{$pName} ({$pQty})";
            }
            $noteLines = $topParts;
            foreach ($d['notes'] as $n) {
                $noteLines[] = $n;
            }
            $days[$iso]['catatan_text'] = implode(', ', $noteLines);
        }

        return [
            'title' => 'LAPORAN PEMAGNETAN',
            'form_code' => $formCode,
            'line_code' => $lineUpper,
            'year' => $year,
            'month' => $month,
            'week' => $week,
            'weeks' => array_values($weeks),
            'selected_week' => $selectedWeek,
            'days' => array_values($days),
            'tanks' => array_values($grid),
            'digital_signatures' => [
                'supervisor' => $sigSpv,
                'leaders' => array_values($sigLeaders),
            ],
        ];
    }

    /**
     * Bangun data lembar Check Sheet Water Rinse mingguan (Form 18. CS Water Rinse / FES-PZ6-0-018-0325)
     * 2 halaman A4 Landscape (Hal 1: Bak 01–10, Hal 2: Bak 11–18), masing-masing 3 item check
     * (Water Level, Over flow, Visual) × 7 hari (Senin–Minggu) × 3 shift dari `checksheet_autonomous_mtc`.
     *
     * @return array<string, mixed>
     */
    public function buildWaterRinseSheet(
        string $lineCode,
        int $year,
        int $month,
        ?int $week = null,
    ): array {
        $lineUpper = strtoupper($lineCode);
        $formCode = 'FES-'.$lineUpper.'-0-018-0325';

        // Bangun daftar minggu (Senin–Minggu) untuk bulan terpilih
        $firstOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
        $lastOfMonth = $firstOfMonth->copy()->endOfMonth()->startOfDay();
        $cursor = $firstOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $weeks = [];
        $wIdx = 1;
        while ($cursor->lte($lastOfMonth) && $wIdx <= 6) {
            $wStart = $cursor->copy();
            $wEnd = $cursor->copy()->addDays(6);
            $weeks[$wIdx] = [
                'number' => $wIdx,
                'start' => $wStart->toDateString(),
                'end' => $wEnd->toDateString(),
                'label' => "Minggu {$wIdx} (".$wStart->format('d/m').' – '.$wEnd->format('d/m').')',
            ];
            $cursor->addWeek();
            $wIdx++;
        }

        if ($week === null || ! isset($weeks[$week])) {
            $todayStr = now()->toDateString();
            $week = 1;
            foreach ($weeks as $num => $w) {
                if ($todayStr >= $w['start'] && $todayStr <= $w['end']) {
                    $week = $num;
                    break;
                }
            }
        }

        $selectedWeek = $weeks[$week];
        $startDate = \Carbon\Carbon::parse($selectedWeek['start'])->startOfDay();
        $endDate = \Carbon\Carbon::parse($selectedWeek['end'])->endOfDay();

        $dayNames = ['SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU', 'MINGGU'];
        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $dt = $startDate->copy()->addDays($d);
            $iso = $dt->toDateString();
            $days[$iso] = [
                'iso' => $iso,
                'day_name' => $dayNames[$d],
                'day_num' => $dt->day,
                'date_label' => $dt->format('d/m'),
                'leaders' => [1 => null, 2 => null, 3 => null],
                'spv' => [1 => null, 2 => null, 3 => null],
            ];
        }

        // 18 Bak Water Rinse (01..18) — Hal 1: 01..10, Hal 2: 11..18
        $tanks = [];
        for ($i = 1; $i <= 18; $i++) {
            $code = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $itemsGrid = [];
            foreach (['level', 'overflow', 'visual'] as $ik) {
                $byDay = [];
                foreach (array_keys($days) as $iso) {
                    $byDay[$iso] = [1 => null, 2 => null, 3 => null];
                }
                $itemsGrid[$ik] = [
                    'cells' => $byDay,
                    'notes' => [],
                ];
            }
            $tanks[$i] = [
                'no' => $i,
                'code' => $code,
                'items' => $itemsGrid,
            ];
        }

        $sigLeaders = [];
        $sigSpv = null;
        $defaultKaLine = \App\Models\ProductionLineSupervisor::getSupervisor($lineUpper) ?: 'Ka. Line';
        $shortName = static function (string $full): string {
            $parts = preg_split('/\s+/', trim($full)) ?: [];

            return $parts[0] ?? $full;
        };

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $conn = DB::connection('epindo_master');
                $aliases = $this->lineAliases($lineUpper);
                $inSql = implode(',', array_fill(0, count($aliases), '?'));

                $usersMap = [];
                try {
                    foreach ($conn->table('users')->get(['id', 'name']) as $u) {
                        $usersMap[(int) $u->id] = trim((string) $u->name);
                    }
                } catch (Throwable) {
                }

                $amRows = $conn->table('checksheet_autonomous_mtc as cam')
                    ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'aml.id_proses')
                    ->whereRaw("UPPER(aml.line) IN ({$inSql})", $aliases)
                    ->whereBetween('cam.periode', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->whereNull('cam.deleted_at')
                    ->whereRaw("(LOWER(COALESCE(pc.nama_proses, '')) LIKE '%rins%' OR LOWER(COALESCE(pc.nama_proses, '')) LIKE '%rens%' OR LOWER(COALESCE(pc.nama_proses, '')) LIKE '%water%')")
                    ->orderBy('cam.periode')
                    ->orderBy('cam.id')
                    ->get([
                        'cam.id', 'cam.checked', 'cam.periode', 'cam.created_by',
                        'cam.lead_signed_by', 'cam.lead_signed_at',
                        'cam.spv_signed_by', 'cam.spv_signed_at', 'cam.spv_notes',
                        'aml.item_check', 'pc.nama_proses',
                    ]);

                foreach ($amRows as $ar) {
                    $proc = (string) ($ar->nama_proses ?? '');
                    if (! preg_match('/(\d+)/', $proc, $m)) {
                        continue;
                    }
                    $tankNum = (int) $m[1];
                    if (! isset($tanks[$tankNum])) {
                        continue;
                    }

                    $dt = \Carbon\Carbon::parse((string) $ar->periode);
                    $iso = $dt->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $sh = min(3, max(1, (int) floor($dt->hour / 8) + 1));

                    $itemLow = strtolower(trim((string) ($ar->item_check ?? '')));
                    $ik = null;
                    if (str_contains($itemLow, 'level')) {
                        $ik = 'level';
                    } elseif (str_contains($itemLow, 'over') || str_contains($itemLow, 'flow')) {
                        $ik = 'overflow';
                    } elseif (str_contains($itemLow, 'visual') || str_contains($itemLow, 'jernih')) {
                        $ik = 'visual';
                    }
                    if ($ik === null) {
                        continue;
                    }

                    $statusVal = ! empty($ar->checked) ? 'OK' : 'NO';
                    $tanks[$tankNum]['items'][$ik]['cells'][$iso][$sh] = $statusVal;

                    $note = trim((string) ($ar->spv_notes ?? ''));
                    if ($note !== '' && ! in_array(strtolower($note), ['ok', 'oke', '-'], true)) {
                        $tanks[$tankNum]['items'][$ik]['notes'][$note] = $note;
                    }

                    $picId = (int) ($ar->lead_signed_by ?: $ar->created_by ?: 0);
                    $picFull = ($picId > 0 && isset($usersMap[$picId])) ? $usersMap[$picId] : null;
                    if ($picFull) {
                        $days[$iso]['leaders'][$sh] = $shortName($picFull);
                        if (! isset($sigLeaders[$picFull]) && count($sigLeaders) < 3) {
                            $sigLeaders[$picFull] = [
                                'name' => $picFull,
                                'short' => $shortName($picFull),
                                'signed_at' => $ar->lead_signed_at ? date('d/m H:i', strtotime((string) $ar->lead_signed_at)) : $dt->format('d/m H:i'),
                                'hash' => strtoupper(substr(md5('wr-lead-'.$ar->id.'-'.$picFull), 0, 6)),
                            ];
                        }
                    }

                    if (! empty($ar->spv_signed_at)) {
                        $spvId = (int) ($ar->spv_signed_by ?? 0);
                        $spvFull = ($spvId > 0 && isset($usersMap[$spvId])) ? $usersMap[$spvId] : $defaultKaLine;
                        $days[$iso]['spv'][$sh] = $shortName($spvFull);
                        if ($sigSpv === null) {
                            $sigSpv = [
                                'name' => $spvFull,
                                'short' => $shortName($spvFull),
                                'signed_at' => date('d/m H:i', strtotime((string) $ar->spv_signed_at)),
                                'hash' => strtoupper(substr(md5('wr-spv-'.$ar->id.'-'.$spvFull), 0, 6)),
                            ];
                        }
                    }
                }
            } catch (Throwable) {
            }
        }

        $allTanks = array_values($tanks);
        $pages = [
            ['page_no' => 1, 'tanks' => array_slice($allTanks, 0, 10)],
            ['page_no' => 2, 'tanks' => array_slice($allTanks, 10, 8)],
        ];

        return [
            'title' => 'CHECK SHEET WATER RINSE',
            'form_code' => $formCode,
            'line_code' => $lineUpper,
            'year' => $year,
            'month' => $month,
            'week' => $week,
            'weeks' => array_values($weeks),
            'selected_week' => $selectedWeek,
            'days' => array_values($days),
            'pages' => $pages,
            'digital_signatures' => [
                'supervisor' => $sigSpv,
                'leaders' => array_values($sigLeaders),
            ],
        ];
    }

    /**
     * Bangun data lembar Check Sheet Mesin Filter Chromating (Yellow / Black)
     * sesuai Form 12-CS.Filter Chrome Yelow (FES-PZ6-0-012-0225) dari data live `checksheet_autonomous_mtc`.
     *
     * @return array<string, mixed>
     */
    public function buildFilterChromateSheet(
        string $lineCode,
        int $year,
        int $month,
        ?int $week = null,
        string $color = 'yellow',
    ): array {
        $lineUpper = strtoupper($lineCode);
        $color = strtolower($color) === 'black' ? 'black' : 'yellow';
        $title = $color === 'black'
            ? 'CHECK SHEET MESIN FILTER CHROMATING BLACK'
            : 'CHECK SHEET MESIN FILTER CHROMATING YELLOW';
        $formCode = 'FES-'.$lineUpper.'-0-012-0225';

        // Bangun daftar minggu (Senin–Minggu) untuk bulan terpilih
        $firstOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
        $lastOfMonth = $firstOfMonth->copy()->endOfMonth()->startOfDay();
        $cursor = $firstOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $weeks = [];
        $wIdx = 1;
        while ($cursor->lte($lastOfMonth) && $wIdx <= 6) {
            $wStart = $cursor->copy();
            $wEnd = $cursor->copy()->addDays(6);
            $weeks[$wIdx] = [
                'number' => $wIdx,
                'start' => $wStart->toDateString(),
                'end' => $wEnd->toDateString(),
                'label' => "Minggu {$wIdx} (".$wStart->format('d/m').' – '.$wEnd->format('d/m').')',
            ];
            $cursor->addWeek();
            $wIdx++;
        }

        if ($week === null || ! isset($weeks[$week])) {
            $todayStr = now()->toDateString();
            $week = 1;
            foreach ($weeks as $num => $w) {
                if ($todayStr >= $w['start'] && $todayStr <= $w['end']) {
                    $week = $num;
                    break;
                }
            }
        }

        $selectedWeek = $weeks[$week];
        $startDate = \Carbon\Carbon::parse($selectedWeek['start'])->startOfDay();
        $endDate = \Carbon\Carbon::parse($selectedWeek['end'])->endOfDay();

        $dayNames = ['SENIN', 'SELASA', 'RABU', 'KAMIS', "JUM'AT", 'SABTU', 'MINGGU'];
        $slotHours = [0, 4, 8, 12, 16, 20];
        $itemKeys = ['power', 'motor_sentuh', 'motor_visual', 'piping', 'kinerja'];
        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $dt = $startDate->copy()->addDays($d);
            $iso = $dt->toDateString();
            $itemsGrid = [];
            foreach ($itemKeys as $ik) {
                $itemsGrid[$ik] = array_fill_keys($slotHours, null);
            }
            $days[$iso] = [
                'iso' => $iso,
                'day_name' => $dayNames[$d],
                'day_num' => $dt->day,
                'items' => $itemsGrid,
                'leaders' => array_fill_keys($slotHours, null),
                'spv_shifts' => [0 => null, 1 => null, 2 => null],
            ];
        }

        $sigLeaders = [];
        $sigSpv = null;
        $sigMgr = null;
        $defaultKaLine = \App\Models\ProductionLineSupervisor::getSupervisor($lineUpper) ?: 'Ka. Line';
        $shortName = static function (string $full): string {
            $parts = preg_split('/\s+/', trim($full)) ?: [];

            return $parts[0] ?? $full;
        };

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $conn = DB::connection('epindo_master');
                $aliases = $this->lineAliases($lineUpper);
                $inSql = implode(',', array_fill(0, count($aliases), '?'));

                $usersMap = [];
                try {
                    foreach ($conn->table('users')->get(['id', 'name']) as $u) {
                        $usersMap[(int) $u->id] = trim((string) $u->name);
                    }
                } catch (Throwable) {
                }

                $amRows = $conn->table('checksheet_autonomous_mtc as cam')
                    ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'aml.id_proses')
                    ->whereRaw("UPPER(aml.line) IN ({$inSql})", $aliases)
                    ->whereBetween('cam.periode', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->whereNull('cam.deleted_at')
                    ->whereRaw('LOWER(COALESCE(pc.nama_proses, "")) LIKE ?', ['%'.$color.'%'])
                    ->whereRaw('LOWER(COALESCE(pc.nama_proses, "")) LIKE ?', ['%chrom%'])
                    ->orderBy('cam.periode')
                    ->orderBy('cam.id')
                    ->get([
                        'cam.id', 'cam.checked', 'cam.periode', 'cam.created_by',
                        'cam.lead_signed_by', 'cam.lead_signed_at',
                        'cam.spv_signed_by', 'cam.spv_signed_at',
                        'cam.manager_signed_by', 'cam.manager_signed_at',
                        'aml.item_check', 'aml.metode', 'aml.standar',
                    ]);

                foreach ($amRows as $ar) {
                    $itemLow = strtolower(trim((string) ($ar->item_check ?? '')));
                    $metodeLow = strtolower(trim((string) ($ar->metode ?? '')));
                    $stdLow = strtolower(trim((string) ($ar->standar ?? '')));

                    $ik = null;
                    if (str_contains($itemLow, 'power')) {
                        $ik = 'power';
                    } elseif (str_contains($itemLow, 'motor')) {
                        $ik = (str_contains($metodeLow, 'sentuh') || str_contains($stdLow, 'getar'))
                            ? 'motor_sentuh'
                            : 'motor_visual';
                    } elseif (str_contains($itemLow, 'piping')) {
                        $ik = 'piping';
                    } elseif (str_contains($itemLow, 'kinerja')) {
                        $ik = 'kinerja';
                    }
                    if ($ik === null) {
                        continue;
                    }

                    $dt = \Carbon\Carbon::parse((string) $ar->periode);
                    $iso = $dt->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $slot = (int) (floor($dt->hour / 4) * 4);
                    if (! in_array($slot, $slotHours, true)) {
                        $slot = 0;
                    }
                    $shiftIdx = (int) floor($dt->hour / 8);

                    $days[$iso]['items'][$ik][$slot] = ! empty($ar->checked) ? 'OK' : 'NO';

                    $picId = (int) ($ar->lead_signed_by ?: $ar->created_by ?: 0);
                    $picFull = ($picId > 0 && isset($usersMap[$picId])) ? $usersMap[$picId] : null;
                    if ($picFull) {
                        $days[$iso]['leaders'][$slot] = $shortName($picFull);
                        if (! isset($sigLeaders[$picFull]) && count($sigLeaders) < 2) {
                            $sigLeaders[$picFull] = [
                                'name' => $picFull,
                                'short' => $shortName($picFull),
                                'signed_at' => $ar->lead_signed_at ? date('d/m H:i', strtotime((string) $ar->lead_signed_at)) : $dt->format('d/m H:i'),
                                'hash' => strtoupper(substr(md5('fc-lead-'.$color.'-'.$ar->id.'-'.$picFull), 0, 6)),
                            ];
                        }
                    }

                    if (! empty($ar->spv_signed_at)) {
                        $spvId = (int) ($ar->spv_signed_by ?? 0);
                        $spvFull = ($spvId > 0 && isset($usersMap[$spvId])) ? $usersMap[$spvId] : $defaultKaLine;
                        $days[$iso]['spv_shifts'][$shiftIdx] = $shortName($spvFull);
                        if ($sigSpv === null) {
                            $sigSpv = [
                                'name' => $spvFull,
                                'short' => $shortName($spvFull),
                                'signed_at' => date('d/m H:i', strtotime((string) $ar->spv_signed_at)),
                                'hash' => strtoupper(substr(md5('fc-spv-'.$color.'-'.$ar->id.'-'.$spvFull), 0, 6)),
                            ];
                        }
                    }

                    if (! empty($ar->manager_signed_at) && $sigMgr === null) {
                        $mgrId = (int) ($ar->manager_signed_by ?? 0);
                        $mgrFull = ($mgrId > 0 && isset($usersMap[$mgrId])) ? $usersMap[$mgrId] : 'Ka. Produksi';
                        $sigMgr = [
                            'name' => $mgrFull,
                            'short' => $shortName($mgrFull),
                            'signed_at' => date('d/m H:i', strtotime((string) $ar->manager_signed_at)),
                            'hash' => strtoupper(substr(md5('fc-mgr-'.$color.'-'.$ar->id.'-'.$mgrFull), 0, 6)),
                        ];
                    }
                }
            } catch (Throwable) {
            }
        }

        return [
            'color' => $color,
            'title' => $title,
            'form_code' => $formCode,
            'line_code' => $lineUpper,
            'year' => $year,
            'month' => $month,
            'week' => $week,
            'weeks' => array_values($weeks),
            'selected_week' => $selectedWeek,
            'days' => array_values($days),
            'slot_hours' => $slotHours,
            'digital_signatures' => [
                'manager' => $sigMgr,
                'supervisor' => $sigSpv,
                'leaders' => array_values($sigLeaders),
            ],
        ];
    }

    /**
     * Bangun data lembar Check Sheet Mesin Filter Plating No. 1, 2, 3
     * sesuai Form 11-CS.Filter Plt. (FES-PZ6-0-011-0225) dari data live `checksheet_autonomous_mtc`.
     *
     * @return array<string, mixed>
     */
    public function buildFilterPlatingSheet(
        string $lineCode,
        int $year,
        int $month,
        ?int $week = null,
        int $filterNo = 1,
    ): array {
        $filterNo = max(1, min(3, $filterNo));
        $lineUpper = strtoupper($lineCode);
        $formCode = 'FES-'.$lineUpper.'-0-011-0225';

        // Bangun daftar minggu (Senin–Minggu) untuk bulan terpilih
        $firstOfMonth = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
        $lastOfMonth = $firstOfMonth->copy()->endOfMonth()->startOfDay();
        $cursor = $firstOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $weeks = [];
        $wIdx = 1;
        while ($cursor->lte($lastOfMonth) && $wIdx <= 6) {
            $wStart = $cursor->copy();
            $wEnd = $cursor->copy()->addDays(6);
            $weeks[$wIdx] = [
                'number' => $wIdx,
                'start' => $wStart->toDateString(),
                'end' => $wEnd->toDateString(),
                'label' => "Minggu {$wIdx} (".$wStart->format('d/m').' – '.$wEnd->format('d/m').')',
            ];
            $cursor->addWeek();
            $wIdx++;
        }

        if ($week === null || ! isset($weeks[$week])) {
            $todayStr = now()->toDateString();
            $week = 1;
            foreach ($weeks as $num => $w) {
                if ($todayStr >= $w['start'] && $todayStr <= $w['end']) {
                    $week = $num;
                    break;
                }
            }
        }

        $selectedWeek = $weeks[$week];
        $startDate = \Carbon\Carbon::parse($selectedWeek['start'])->startOfDay();
        $endDate = \Carbon\Carbon::parse($selectedWeek['end'])->endOfDay();

        $dayNames = ['SENIN', 'SELASA', 'RABU', 'KAMIS', "JUM'AT", 'SABTU', 'MINGGU'];
        $slotHours = [0, 4, 8, 12, 16, 20];
        $itemKeys = ['power', 'motor_sentuh', 'motor_visual', 'pressure', 'piping', 'kinerja', 'kebersihan'];
        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $dt = $startDate->copy()->addDays($d);
            $iso = $dt->toDateString();
            $itemsGrid = [];
            foreach ($itemKeys as $ik) {
                $itemsGrid[$ik] = array_fill_keys($slotHours, null);
            }
            $days[$iso] = [
                'iso' => $iso,
                'day_name' => $dayNames[$d],
                'day_num' => $dt->day,
                'items' => $itemsGrid,
                'leaders' => array_fill_keys($slotHours, null),
                'spv_shifts' => [0 => null, 1 => null, 2 => null],
                'notes' => [],
            ];
        }

        $sigLeaders = [];
        $sigSpv = null;
        $sigMgr = null;
        $defaultKaLine = \App\Models\ProductionLineSupervisor::getSupervisor($lineUpper) ?: 'Ka. Line';
        $shortName = static function (string $full): string {
            $parts = preg_split('/\s+/', trim($full)) ?: [];

            return $parts[0] ?? $full;
        };

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $conn = DB::connection('epindo_master');
                $aliases = $this->lineAliases($lineUpper);
                $inSql = implode(',', array_fill(0, count($aliases), '?'));

                $usersMap = [];
                try {
                    foreach ($conn->table('users')->get(['id', 'name']) as $u) {
                        $usersMap[(int) $u->id] = trim((string) $u->name);
                    }
                } catch (Throwable) {
                }

                $amRows = $conn->table('checksheet_autonomous_mtc as cam')
                    ->join('autonomous_mtc_line as aml', 'aml.id', '=', 'cam.id_autonomous')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'aml.id_proses')
                    ->whereRaw("UPPER(aml.line) IN ({$inSql})", $aliases)
                    ->whereBetween('cam.periode', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->whereNull('cam.deleted_at')
                    ->whereRaw('LOWER(COALESCE(pc.nama_proses, "")) LIKE ?', ['%plating%'])
                    ->orderBy('cam.periode')
                    ->orderBy('cam.id')
                    ->get([
                        'cam.id', 'cam.checked', 'cam.periode', 'cam.created_by',
                        'cam.lead_signed_by', 'cam.lead_signed_at',
                        'cam.spv_signed_by', 'cam.spv_signed_at', 'cam.spv_notes',
                        'cam.manager_signed_by', 'cam.manager_signed_at',
                        'aml.item_check', 'aml.metode', 'aml.standar',
                    ]);

                foreach ($amRows as $ar) {
                    $itemLow = strtolower(trim((string) ($ar->item_check ?? '')));
                    if (! str_contains($itemLow, 'filter')) {
                        continue;
                    }
                    // Cocokkan nomor filter (No.1 / No. 1 / Filter 1)
                    if (! preg_match('/(?:no\.?\s*|filter\s*)'.$filterNo.'\b/', $itemLow)) {
                        continue;
                    }

                    $metodeLow = strtolower(trim((string) ($ar->metode ?? '')));
                    $stdLow = strtolower(trim((string) ($ar->standar ?? '')));

                    $ik = null;
                    if (str_contains($itemLow, 'power')) {
                        $ik = 'power';
                    } elseif (str_contains($itemLow, 'motor')) {
                        $ik = (str_contains($metodeLow, 'sentuh') || str_contains($stdLow, 'getar'))
                            ? 'motor_sentuh'
                            : 'motor_visual';
                    } elseif (str_contains($itemLow, 'pres') || str_contains($itemLow, 'gauge')) {
                        $ik = 'pressure';
                    } elseif (str_contains($itemLow, 'piping')) {
                        $ik = 'piping';
                    } elseif (str_contains($itemLow, 'kinerja')) {
                        $ik = 'kinerja';
                    } elseif (str_contains($itemLow, 'bersih')) {
                        $ik = 'kebersihan';
                    }
                    if ($ik === null) {
                        continue;
                    }

                    $dt = \Carbon\Carbon::parse((string) $ar->periode);
                    $iso = $dt->toDateString();
                    if (! isset($days[$iso])) {
                        continue;
                    }
                    $slot = (int) (floor($dt->hour / 4) * 4);
                    if (! in_array($slot, $slotHours, true)) {
                        $slot = 0;
                    }
                    $shiftIdx = (int) floor($dt->hour / 8);

                    $days[$iso]['items'][$ik][$slot] = ! empty($ar->checked) ? 'OK' : 'NO';

                    $note = trim((string) ($ar->spv_notes ?? ''));
                    if ($note !== '' && ! in_array(strtolower($note), ['ok', 'oke', '-'], true)) {
                        $days[$iso]['notes'][$note] = $note;
                    }

                    $picId = (int) ($ar->lead_signed_by ?: $ar->created_by ?: 0);
                    $picFull = ($picId > 0 && isset($usersMap[$picId])) ? $usersMap[$picId] : null;
                    if ($picFull) {
                        $days[$iso]['leaders'][$slot] = $shortName($picFull);
                        if (! isset($sigLeaders[$picFull]) && count($sigLeaders) < 2) {
                            $sigLeaders[$picFull] = [
                                'name' => $picFull,
                                'short' => $shortName($picFull),
                                'signed_at' => $ar->lead_signed_at ? date('d/m H:i', strtotime((string) $ar->lead_signed_at)) : $dt->format('d/m H:i'),
                                'hash' => strtoupper(substr(md5('fp-lead-'.$filterNo.'-'.$ar->id.'-'.$picFull), 0, 6)),
                            ];
                        }
                    }

                    if (! empty($ar->spv_signed_at)) {
                        $spvId = (int) ($ar->spv_signed_by ?? 0);
                        $spvFull = ($spvId > 0 && isset($usersMap[$spvId])) ? $usersMap[$spvId] : $defaultKaLine;
                        $days[$iso]['spv_shifts'][$shiftIdx] = $shortName($spvFull);
                        if ($sigSpv === null) {
                            $sigSpv = [
                                'name' => $spvFull,
                                'short' => $shortName($spvFull),
                                'signed_at' => date('d/m H:i', strtotime((string) $ar->spv_signed_at)),
                                'hash' => strtoupper(substr(md5('fp-spv-'.$filterNo.'-'.$ar->id.'-'.$spvFull), 0, 6)),
                            ];
                        }
                    }

                    if (! empty($ar->manager_signed_at) && $sigMgr === null) {
                        $mgrId = (int) ($ar->manager_signed_by ?? 0);
                        $mgrFull = ($mgrId > 0 && isset($usersMap[$mgrId])) ? $usersMap[$mgrId] : 'Ka. Produksi';
                        $sigMgr = [
                            'name' => $mgrFull,
                            'short' => $shortName($mgrFull),
                            'signed_at' => date('d/m H:i', strtotime((string) $ar->manager_signed_at)),
                            'hash' => strtoupper(substr(md5('fp-mgr-'.$filterNo.'-'.$ar->id.'-'.$mgrFull), 0, 6)),
                        ];
                    }
                }
            } catch (Throwable) {
            }
        }

        return [
            'filter_no' => $filterNo,
            'title' => 'CHECK SHEET MESIN FILTER PLATING',
            'banner_label' => "FILTER PLATING No.{$filterNo}",
            'form_code' => $formCode,
            'line_code' => $lineUpper,
            'year' => $year,
            'month' => $month,
            'week' => $week,
            'weeks' => array_values($weeks),
            'selected_week' => $selectedWeek,
            'days' => array_values($days),
            'slot_hours' => $slotHours,
            'digital_signatures' => [
                'manager' => $sigMgr,
                'supervisor' => $sigSpv,
                'leaders' => array_values($sigLeaders),
            ],
        ];
    }

    /**
     * Bangun data lembar Laporan Verifikasi Supply Mesin Dozing Pump Chromate (Form FES-PZ6-0-009-0225)
     * 1 lembar mingguan (Minggu Ke 1 s/d Ke 5, masing-masing 3x tampung supply) dari data live `project_epindo`.
     *
     * @return array<string, mixed>
     */
    public function buildDozingPumpSheet(string $lineCode, int $year, int $month): array
    {
        $monthsId = [
            1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL',
            5 => 'MEI', 6 => 'JUNI', 7 => 'JULI', 8 => 'AGUSTUS',
            9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER',
        ];
        $lineUpper = strtoupper($lineCode);
        $lineTitleMap = [
            'PZ6' => 'LINE ZINC RACK 6',
            'PZIR' => 'LINE ZINC RACK IR',
            'PN1' => 'LINE NICKEL 1',
            'PBR' => 'LINE BARREL',
            'PHC' => 'LINE HARD CHROME',
            'PEN' => 'LINE ELECTROLESS NICKEL',
        ];
        $lineFullName = $lineTitleMap[$lineUpper] ?? ('LINE '.$lineUpper);
        $formCode = 'FES-'.$lineUpper.'-0-009-0225';

        // 4 grup Chromate sesuai form standar FES-PZ6-0-009-0225
        $groups = [
            'blue' => [
                'key' => 'blue',
                'title' => 'Chromate Blue',
                'chemical' => 'Finidif 124',
                'std_label' => '(Std. 11,0 - 14,0 ml/Supply)',
            ],
            'yellow' => [
                'key' => 'yellow',
                'title' => 'Chromate Yellow',
                'chemical' => 'TR-173AM',
                'std_label' => '(Std. 75,0 - 90,0 ml/Supply)',
            ],
            'black_1' => [
                'key' => 'black_1',
                'title' => 'Chromate Black',
                'chemical' => 'ZTB 447R3',
                'std_label' => '(Std. 63,0 - 75,6 ml/Supply)',
            ],
            'black_2' => [
                'key' => 'black_2',
                'title' => 'Chromate Black',
                'chemical' => 'ZTB 447S2 + 447S3',
                'std_label' => '(Std. 66,0 - 79,2 ml/Supply)',
            ],
        ];

        $weeks = [];
        for ($w = 1; $w <= 5; $w++) {
            $weeks[$w] = [
                'number' => $w,
                'tgl' => '',
                'pic' => '',
                'ka_line' => '',
                'ka_line_signed' => false,
                'catatan' => [],
                'groups' => [],
            ];
            foreach (array_keys($groups) as $gk) {
                $weeks[$w]['groups'][$gk] = [
                    'rows' => [
                        1 => ['supply' => '', 'timer' => ''],
                        2 => ['supply' => '', 'timer' => ''],
                        3 => ['supply' => '', 'timer' => ''],
                    ],
                    'judge' => '',
                    'is_ng' => false,
                ];
            }
        }

        $defaultKaLine = \App\Models\ProductionLineSupervisor::getSupervisor($lineUpper) ?: 'Ka. Line';

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $conn = DB::connection('epindo_master');
                $aliases = $this->lineAliases($lineUpper);
                $inSql = implode(',', array_fill(0, count($aliases), '?'));
                $ym = sprintf('%04d-%02d', $year, $month);

                $usersMap = [];
                try {
                    foreach ($conn->table('users')->get(['id', 'name']) as $u) {
                        $usersMap[(int) $u->id] = trim((string) $u->name);
                    }
                } catch (Throwable) {
                }

                $rows = $conn->table('verifikasi_dozing_pump as v')
                    ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'v.id_proses')
                    ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 'v.id_analisa_proses')
                    ->whereRaw("UPPER(v.line) IN ({$inSql})", $aliases)
                    ->where(function ($q) use ($ym, $year, $month) {
                        $q->where('v.tahun_bulan', $ym)
                            ->orWhere(function ($q2) use ($year, $month) {
                                $q2->whereYear('v.periode', $year)->whereMonth('v.periode', $month);
                            });
                    })
                    ->whereNull('v.deleted_at')
                    ->orderBy('v.minggu_ke')
                    ->orderBy('v.input_ke')
                    ->orderBy('v.id')
                    ->get([
                        'v.id', 'v.periode', 'v.minggu_ke', 'v.input_ke', 'v.supply',
                        'v.std_min', 'v.std_max', 'v.timer', 'v.judge', 'v.keterangan',
                        'v.created_by', 'v.lead_signed_by', 'v.spv_signed_by', 'v.spv_signed_at', 'v.spv_notes',
                        'pc.nama_proses', 'ap.chemical',
                    ]);

                foreach ($rows as $r) {
                    $proc = strtolower(trim((string) ($r->nama_proses ?? '')));
                    $chem = trim((string) ($r->chemical ?? ''));
                    $chemLow = strtolower($chem);

                    // Petakan ke 4 grup Chromate
                    $gk = null;
                    if (str_contains($proc, 'blue') || str_contains($chemLow, 'finid')) {
                        $gk = 'blue';
                    } elseif (str_contains($proc, 'yellow') || str_contains($chemLow, '318') || str_contains($chemLow, '173')) {
                        $gk = 'yellow';
                    } elseif (str_contains($proc, 'black')) {
                        if (str_contains($chemLow, '707b') || str_contains($chemLow, '447s')) {
                            $gk = 'black_2';
                        } else {
                            $gk = 'black_1';
                        }
                    }

                    if ($gk === null) {
                        continue;
                    }

                    // Perbarui nama chemical & standar aktual dari ERP bila tersedia
                    if ($chem !== '') {
                        $groups[$gk]['chemical'] = $chem;
                    }
                    if ($gk !== 'blue' && $r->std_min !== null && $r->std_max !== null) {
                        $groups[$gk]['std_label'] = '(Std. '.number_format((float) $r->std_min, 1, ',', '.').' - '.number_format((float) $r->std_max, 1, ',', '.').' ml/Supply)';
                    }

                    $w = max(1, min(5, (int) ($r->minggu_ke ?: 1)));
                    $slot = max(1, min(3, (int) ($r->input_ke ?: 1)));

                    if ($weeks[$w]['tgl'] === '' && ! empty($r->periode)) {
                        $weeks[$w]['tgl'] = \Carbon\Carbon::parse($r->periode)->format('d/m/y');
                    }

                    $weeks[$w]['groups'][$gk]['rows'][$slot] = [
                        'supply' => $r->supply !== null ? number_format((float) $r->supply, 1, ',', '.') : '',
                        'timer' => trim((string) ($r->timer ?? '')),
                    ];

                    $judgeRaw = strtoupper(trim((string) ($r->judge ?? '')));
                    if ($judgeRaw !== '') {
                        $isNg = str_contains($judgeRaw, 'NG') || str_contains($judgeRaw, 'NOT');
                        if ($isNg || $weeks[$w]['groups'][$gk]['judge'] === '') {
                            $weeks[$w]['groups'][$gk]['judge'] = $judgeRaw;
                            $weeks[$w]['groups'][$gk]['is_ng'] = $isNg;
                        }
                    }

                    $picId = (int) ($r->lead_signed_by ?: $r->created_by ?: 0);
                    if ($weeks[$w]['pic'] === '' && $picId > 0 && isset($usersMap[$picId])) {
                        $weeks[$w]['pic'] = $usersMap[$picId];
                    }

                    if (! empty($r->spv_signed_at)) {
                        $spvId = (int) ($r->spv_signed_by ?? 0);
                        $weeks[$w]['ka_line'] = ($spvId > 0 && isset($usersMap[$spvId])) ? $usersMap[$spvId] : $defaultKaLine;
                        $weeks[$w]['ka_line_signed'] = true;
                    }

                    $ket = trim((string) ($r->keterangan ?? ''));
                    if ($ket !== '' && ! in_array(strtolower($ket), ['ok', 'om', 'std', '-'], true)) {
                        $weeks[$w]['catatan'][$ket] = $ket;
                    }
                    $spvNote = trim((string) ($r->spv_notes ?? ''));
                    if ($spvNote !== '') {
                        $weeks[$w]['catatan'][$spvNote] = $spvNote;
                    }
                }
            } catch (Throwable) {
            }
        }

        foreach ($weeks as $w => $wd) {
            $weeks[$w]['catatan_text'] = implode('; ', array_values($wd['catatan']));
        }

        return [
            'line_code' => $lineUpper,
            'line_full_name' => $lineFullName,
            'form_code' => $formCode,
            'year' => $year,
            'month' => $month,
            'period_label' => ($monthsId[$month] ?? $month).' '.$year,
            'groups' => array_values($groups),
            'weeks' => array_values($weeks),
            'default_ka_line' => $defaultKaLine,
        ];
    }

    /**
     * Ringkasan bukti live (read-only) dari 7 tabel checksheet `project_epindo`
     * untuk langsung dipakai sebagai evidence oleh Engineering AI Agent.
     * Dirancang ringkas agar hemat token di LLM lokal (Ollama).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildAiEvidence(string $lineCode, int $year, int $month): array
    {
        $live = $this->fetchForLine($lineCode, $year, $month);
        if (empty($live['connected'])) {
            return [];
        }

        $q = $live['qcpc'] ?? [];
        $counts = $live['counts'] ?? [];
        $periodStr = sprintf('%04d-%02d', $year, $month);

        $lines = [
            "Data Live Checksheet project_epindo Line {$lineCode} ({$periodStr}):",
            sprintf(
                '- Kepatuhan QCPC Total: %.1f%% (%s) | pH: %.1f%% (%d OOS/%d cek) | Temp: %.1f%% (%d OOS/%d cek) | Ampere: %.1f%% (%d OOS/%d cek)',
                (float) ($q['overall_pct'] ?? 0),
                (string) ($q['status_label'] ?? '-'),
                (float) ($q['ph_pct'] ?? 0),
                (int) ($q['ph_oos'] ?? 0),
                (int) ($q['ph_total'] ?? 0),
                (float) ($q['temp_pct'] ?? 0),
                (int) ($q['temp_oos'] ?? 0),
                (int) ($q['temp_total'] ?? 0),
                (float) ($q['amp_pct'] ?? 0),
                (int) ($q['amp_oos'] ?? 0),
                (int) ($q['amp_total'] ?? 0),
            ),
        ];

        // Top proses OOS pH & Temp
        foreach (['ph' => 'pH', 'temperature' => 'Temperature', 'ampere' => 'Ampere'] as $k => $lbl) {
            $byProc = [];
            foreach (($live[$k] ?? []) as $r) {
                if (! empty($r['oos'])) {
                    $p = $r['proses'] ?: 'Lainnya';
                    $byProc[$p] = ($byProc[$p] ?? 0) + 1;
                }
            }
            if (! empty($byProc)) {
                arsort($byProc);
                $top = array_slice($byProc, 0, 3, true);
                $parts = [];
                foreach ($top as $pName => $cnt) {
                    $parts[] = "{$pName} ({$cnt}x OOS)";
                }
                $lines[] = "- OOS {$lbl} terbesar: ".implode(', ', $parts);
            }
        }

        // Pemagnetan, Autonomous MTC, Dozing Pump
        $fallenQty = array_sum(array_column($live['pemagnetan'] ?? [], 'total_qty'));
        $amTotal = (int) ($counts['autonomous_mtc'] ?? 0);
        $amNg = count(array_filter($live['autonomous_mtc'] ?? [], fn ($r) => empty($r['checked'])));
        $dozTotal = (int) ($counts['dozing_pump'] ?? 0);
        $dozNg = count(array_filter($live['dozing_pump'] ?? [], fn ($r) => ! empty($r['is_ng'])));
        $lines[] = "- Pemagnetan: ".($counts['pemagnetan'] ?? 0)." laporan ({$fallenQty} pcs part jatuh) | Autonomous MTC: {$amTotal} cek ({$amNg} belum/NG) | Dozing Pump: {$dozTotal} cek ({$dozNg} NG)";

        // Ringkasan penambahan chemical terbaru (maks 5 item)
        $chemItems = array_slice($live['penambahan_chemical'] ?? [], 0, 5);
        if (! empty($chemItems)) {
            $chemStrs = [];
            foreach ($chemItems as $ci) {
                $chemStrs[] = "{$ci['periode']} {$ci['proses']} {$ci['chemical']} ".number_format((float) $ci['qty_terakhir'], 1, ',', '.')." {$ci['satuan']}";
            }
            $lines[] = '- Penambahan Chemical terbaru: '.implode('; ', $chemStrs);
        }

        return [
            [
                'id' => 'live-checksheet-'.strtolower($lineCode).'-'.$periodStr,
                'source' => 'live_erp',
                'source_type' => 'live_checksheet',
                'title' => "Live Checksheet {$lineCode} ({$periodStr}) — project_epindo",
                'snippet' => implode("\n", $lines),
                'credibility' => 0.98,
                'score' => 99.0,
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function lineAliases(string $lineCode): array
    {
        $u = strtoupper(trim($lineCode));
        $cfg = config("epindo.lines.{$u}");
        $aliases = [$u];
        if (! empty($cfg['erp_code'])) {
            $aliases[] = strtoupper((string) $cfg['erp_code']);
        }
        foreach (($cfg['aliases'] ?? []) as $a) {
            $aliases[] = strtoupper((string) $a);
        }

        return array_values(array_unique($aliases));
    }

    private function safeQuery(callable $fn): iterable
    {
        try {
            return $fn();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Bangun ringkasan kepatuhan QCPC, evaluasi otomatis, dan saran perbaikan
     * berdasarkan data live pH, Temperature, Ampere, Pemagnetan, AM, dan Dozing Pump.
     */
    private function buildQcpcAnalysis(
        string $lineCode,
        int $phTotal, int $phOos, array $phRows,
        int $tempTotal, int $tempOos, array $tempRows,
        int $ampTotal, int $ampOos, array $ampRows,
        array $magRows,
        array $amRows,
        array $dozRows,
    ): array {
        $phPct = $phTotal > 0 ? round((($phTotal - $phOos) / $phTotal) * 100, 1) : 100.0;
        $tempPct = $tempTotal > 0 ? round((($tempTotal - $tempOos) / $tempTotal) * 100, 1) : 100.0;
        $ampPct = $ampTotal > 0 ? round((($ampTotal - $ampOos) / $ampTotal) * 100, 1) : 100.0;

        $allTot = $phTotal + $tempTotal + $ampTotal;
        $allOos = $phOos + $tempOos + $ampOos;
        $overallPct = $allTot > 0 ? round((($allTot - $allOos) / $allTot) * 100, 1) : 0.0;

        if ($allTot === 0) {
            $statusLabel = 'Belum Ada Data';
            $statusTone = 'slate';
        } elseif ($overallPct >= 95.0) {
            $statusLabel = 'Terkendali (Baik)';
            $statusTone = 'emerald';
        } elseif ($overallPct >= 85.0) {
            $statusLabel = 'Perlu Perhatian';
            $statusTone = 'amber';
        } else {
            $statusLabel = 'Kritis — Perlu Tindakan Segera';
            $statusTone = 'rose';
        }

        $topOosProcess = function (array $rows): ?string {
            $byProc = [];
            foreach ($rows as $r) {
                if (! empty($r['oos'])) {
                    $p = $r['proses'] ?: 'Proses tidak diketahui';
                    $byProc[$p] = ($byProc[$p] ?? 0) + 1;
                }
            }
            if (empty($byProc)) {
                return null;
            }
            arsort($byProc);
            $top = array_key_first($byProc);

            return "{$top} ({$byProc[$top]}x OOS pada sampel terbaru)";
        };

        $evaluations = [];
        $recommendations = [];

        if ($allTot > 0) {
            $evaluations[] = "Total kepatuhan QCPC Line {$lineCode} berada di {$overallPct}% ({$allOos} OOS dari {$allTot} pengecekan parameter).";
        }

        // Evaluasi pH
        if ($phTotal > 0) {
            $topPh = $topOosProcess($phRows);
            if ($phPct < 85.0) {
                $evaluations[] = "Kepatuhan pH paling rendah di {$phPct}% ({$phOos} OOS dari {$phTotal} cek)".($topPh ? " — dominan pada {$topPh}." : '.');
                $recommendations[] = 'Prioritas utama: lakukan kalibrasi pH meter, cek ketepatan dosis koreksi acid/alkali, dan perketat frekuensi adjustment pH pada bak Chromating/Sealing yang sering OOS.';
            } elseif ($phOos > 0) {
                $evaluations[] = "Kepatuhan pH sebesar {$phPct}% ({$phOos} OOS)".($topPh ? " dengan temuan utama di {$topPh}." : '.');
                $recommendations[] = 'Monitor tren pH tiap awal shift dan pastikan pencatatan koreksi langsung diikuti pengecekan ulang hingga masuk rentang standar.';
            } else {
                $evaluations[] = "Kepatuhan pH sangat baik ({$phPct}%, 0 OOS).";
            }
        }

        // Evaluasi Temperature
        if ($tempTotal > 0) {
            $topTemp = $topOosProcess($tempRows);
            if ($tempPct < 95.0) {
                $evaluations[] = "Kepatuhan Temperature sebesar {$tempPct}% ({$tempOos} OOS dari {$tempTotal} cek)".($topTemp ? " — terbanyak di {$topTemp}." : '.');
                $recommendations[] = 'Periksa thermostat, heater/chiller, sensor thermocouple, dan setpoint controller pada bak dengan penyimpangan suhu tertinggi agar stabil sebelum produksi dimulai.';
            } elseif ($tempOos > 0) {
                $evaluations[] = "Kepatuhan Temperature baik ({$tempPct}%, {$tempOos} OOS).";
            } else {
                $evaluations[] = "Kepatuhan Temperature optimal ({$tempPct}%, 0 OOS).";
            }
        }

        // Evaluasi Ampere
        if ($ampTotal > 0) {
            if ($ampOos === 0) {
                $evaluations[] = "Kepatuhan Ampere terjaga 100% (0 OOS dari {$ampTotal} pengecekan) — pertahankan stabilitas rectifier dan kontak busbar.";
            } else {
                $topAmp = $topOosProcess($ampRows);
                $evaluations[] = "Kepatuhan Ampere {$ampPct}% ({$ampOos} OOS)".($topAmp ? " — dominan di {$topAmp}." : '.');
                $recommendations[] = 'Periksa kebersihan kontak busbar, kondisi jig/rack, dan kalibrasi rectifier pada proses yang mengalami OOS ampere.';
            }
        }

        // Evaluasi tambahan dari Dozing Pump, Pemagnetan & Autonomous MTC
        $dozNg = count(array_filter($dozRows, fn ($r) => ! empty($r['is_ng'])));
        if ($dozNg > 0) {
            $evaluations[] = "Terdapat {$dozNg} temuan NG pada Verifikasi Dozing Pump.";
            $recommendations[] = 'Segera cek selang dosing, stroke/timer pompa, dan lakukan kalibrasi ulang supply pada dozing pump yang berstatus NG.';
        }

        $totalFallenParts = array_sum(array_column($magRows, 'total_qty'));
        if ($totalFallenParts > 0) {
            $evaluations[] = 'Laporan Pemagnetan mencatat '.number_format($totalFallenParts, 0, ',', '.').' pcs part jatuh pada bulan ini.';
            $recommendations[] = 'Evaluasi kondisi pegangan jig/hanger dan posisi racking pada proses dengan part jatuh terbanyak untuk menekan risiko rework dan kontaminasi bak.';
        }

        $amUnchecked = count(array_filter($amRows, fn ($r) => empty($r['checked'])));
        if ($amUnchecked > 0) {
            $recommendations[] = "Selesaikan {$amUnchecked} item Autonomous Maintenance yang belum tercentang agar kondisi bak, agitasi, dan level larutan tetap standar.";
        }

        if (empty($recommendations) && $allTot > 0) {
            $recommendations[] = 'Pertahankan disiplin pengecekan QCPC tiap shift serta review rutin tanda tangan verifikasi Leader, SPV, dan Manager.';
        }

        return [
            'ph_total' => $phTotal,
            'ph_oos' => $phOos,
            'ph_pct' => $phPct,
            'temp_total' => $tempTotal,
            'temp_oos' => $tempOos,
            'temp_pct' => $tempPct,
            'amp_total' => $ampTotal,
            'amp_oos' => $ampOos,
            'amp_pct' => $ampPct,
            'overall_pct' => $overallPct,
            'status_label' => $statusLabel,
            'status_tone' => $statusTone,
            'evaluations' => $evaluations,
            'recommendations' => $recommendations,
        ];
    }

    /**
     * @return array{lead: bool, spv: bool, mgr: bool}
     */
    private function signBadges($leadAt, $spvAt, $mgrAt): array
    {
        return [
            'lead' => ! empty($leadAt),
            'spv' => ! empty($spvAt),
            'mgr' => ! empty($mgrAt),
        ];
    }
}
