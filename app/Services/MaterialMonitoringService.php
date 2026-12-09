<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Monitoring Material per Part untuk semua line produksi.
 *
 * Satu baris = satu part yang masuk ke line (ada forecast maupun tidak ada).
 * Kolom: forecast bulanan, target sampai hari ini, incoming, hasil produksi,
 * inspeksi OK/NG, delivery, stok finish good dan % delivery vs target.
 *
 * Penelusuran (trace): setiap part punya `id` yang sama di seluruh rantai
 * Surat Jalan Masuk → Incoming → Produksi → Inspeksi → Delivery.
 *
 * SUMBER DATA: saat ini memakai data contoh deterministik (sampleParts()).
 * Ganti isi method `loadParts()` dengan query ke sumber nyata (project_epindo)
 * tanpa mengubah kontrak keluaran, view, filter maupun trace.
 */
class MaterialMonitoringService
{
    /** Hari kerja per bulan (Senin–Sabtu) dipakai menghitung target harian. */
    private const WORKDAYS_PER_WEEK = 6;

    /** @var array<string, array{customers: array<string,string>, parts: array<int, array{string,string}>}> */
    private const CATALOG = [
        'PZ6' => ['parts' => [['C01', 'Bracket Rack A12'], ['C01', 'Hinge Plate H-3'], ['C02', 'Clip Spring CS-7'], ['C02', 'Bolt Flange BF-10'], ['C03', 'Stay Muffler SM-2'], ['C03', 'Bracket Radiator BR-5'], ['C04', 'Plate Seat PS-9'], ['C04', 'Holder Cable HC-1'], ['C05', 'Lever Brake LB-4'], ['C05', 'Pin Lock PL-8']]],
        'PZIR' => ['parts' => [['C01', 'Cover Bolt CB-21'], ['C02', 'Washer Special WS-6'], ['C02', 'Clamp Hose CH-3'], ['C03', 'Bracket Engine BE-14'], ['C04', 'Plate Reinforce PR-2'], ['C05', 'Stay Battery SB-5'], ['C05', 'Nut Cap NC-11'], ['C06', 'Latch Hood LH-7']]],
        'PN1' => ['parts' => [['C01', 'Terminal Lug TL-1'], ['C03', 'Bushing Nickel BN-4'], ['C03', 'Connector Pin CP-9'], ['C04', 'Cover Switch CS-12'], ['C06', 'Shaft Small SS-3'], ['C06', 'Spacer Ring SR-6'], ['C07', 'Plate Contact PC-8']]],
        'PBR' => ['parts' => [['C01', 'Screw M5 x 12'], ['C01', 'Screw M6 x 20'], ['C02', 'Nut Hex M8'], ['C02', 'Washer Plain W-8'], ['C03', 'Rivet Pop RP-4'], ['C04', 'Clip Retainer CR-2'], ['C05', 'Pin Cotter PC-3'], ['C05', 'Bolt Hex BH-10'], ['C06', 'Spring Pin SP-5'], ['C07', 'Collar Sleeve CS-9']]],
        'PHC' => ['parts' => [['C02', 'Bracket Hanger BH-2'], ['C03', 'Plate Mount PM-6'], ['C03', 'Cover Case CC-1'], ['C04', 'Guide Rail GR-3'], ['C06', 'Housing Cap HCP-4'], ['C07', 'Stay Support SS-7']]],
        'PEN' => ['parts' => [['C01', 'Frame Panel FP-1'], ['C04', 'Bracket Console BC-8'], ['C05', 'Plate Cover PC-10'], ['C06', 'Support Rod SR-2'], ['C07', 'Holder Plate HP-5'], ['C07', 'Clip Panel CP-3']]],
    ];

    /** @var array<string, string> */
    private const CUSTOMERS = [
        'C01' => 'PT Astra Komponen Indonesia',
        'C02' => 'PT Mitra Otomotif Prima',
        'C03' => 'PT Nusa Teknik Jaya',
        'C04' => 'PT Sinar Logam Mandiri',
        'C05' => 'PT Karya Presisi Utama',
        'C06' => 'PT Cipta Mesin Sentosa',
        'C07' => 'PT Duta Fabrikasi Nusantara',
    ];

    public function build(string $lineCode, int $year, int $month, array $filters = [], ?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ?? now())->copy()->startOfDay();
        $workdays = $this->workdays($year, $month);
        $elapsed = $this->elapsedWorkdays($year, $month, $today);

        $this->lastSource = 'sample';
        $parts = $this->loadParts($lineCode, $year, $month)
            ->map(fn (array $p) => $this->computeRow($p, $workdays, $elapsed));

        $customers = $parts->map(fn ($r) => ['id' => $r['customer_id'], 'name' => $r['customer_name']])
            ->unique('id')->sortBy('id')->values()->all();

        $filtered = $this->applyFilters($parts, $filters)->values()
            ->map(function ($r, $i) {
                $r['no'] = $i + 1;

                return $r;
            });

        return [
            'line' => $lineCode,
            'year' => $year,
            'month' => $month,
            'workdays' => $workdays,
            'elapsed_workdays' => $elapsed,
            'as_of' => $today->toDateString(),
            'filters' => [
                'q' => (string) ($filters['q'] ?? ''),
                'customer' => (string) ($filters['customer'] ?? ''),
                'sort' => $this->normalizeSort($filters['sort'] ?? 'customer'),
                'dir' => ($filters['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            ],
            'customers' => $customers,
            'rows' => $filtered->all(),
            'totals' => $this->totals($filtered),
            'data_source' => $this->lastSource,
        ];
    }

    private string $lastSource = 'sample';

    /** Rantai penelusuran satu part: SJ masuk → incoming → produksi → inspeksi → delivery. */
    public function trace(string $lineCode, int $year, int $month, string $partId): ?array
    {
        $part = $this->loadParts($lineCode, $year, $month)->firstWhere('id', $partId);
        if (! $part) {
            return null;
        }

        $row = $this->computeRow($part, $this->workdays($year, $month), $this->elapsedWorkdays($year, $month, now()));

        $production = $row['production'];
        $inspected = $row['ok'] + $row['ng'];

        return [
            'part_id' => $part['id'],
            'customer_id' => $row['customer_id'],
            'customer_name' => $row['customer_name'],
            'part_name' => $row['part_name'],
            'line' => $lineCode,
            'has_forecast' => $row['has_forecast'],
            'surat_jalan_masuk' => $part['receipts'],
            'summary' => [
                'incoming' => $row['incoming'],
                'production' => $production,
                'inspected' => $inspected,
                'ok' => $row['ok'],
                'ng' => $row['ng'],
                'delivery' => $row['delivery'],
                'stock_fg' => $row['stock_fg'],
            ],
            'deliveries' => $part['deliveries'],
            'chain_ok' => $row['incoming'] === array_sum(array_column($part['receipts'], 'qty'))
                && $row['delivery'] === array_sum(array_column($part['deliveries'], 'qty')),
        ];
    }

    private function normalizeSort(mixed $sort): string
    {
        return in_array($sort, ['customer', 'part_name', 'delivery_pct', 'incoming'], true) ? $sort : 'customer';
    }

    private function applyFilters(Collection $rows, array $filters): Collection
    {
        if (($cus = trim((string) ($filters['customer'] ?? ''))) !== '') {
            $rows = $rows->where('customer_id', $cus);
        }

        if (($q = mb_strtolower(trim((string) ($filters['q'] ?? '')))) !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower(
                $r['id'].' '.$r['customer_id'].' '.$r['customer_name'].' '.$r['part_name'].' '.$this->sjNumbers($r)
            ), $q));
        }

        $sort = $this->normalizeSort($filters['sort'] ?? 'customer');
        $desc = ($filters['dir'] ?? 'asc') === 'desc';

        $keys = match ($sort) {
            'part_name' => ['part_name', 'customer_id'],
            'delivery_pct' => ['delivery_pct', 'customer_id'],
            'incoming' => ['incoming', 'customer_id'],
            default => ['customer_id', 'part_name'],
        };

        return $rows->sort(function ($a, $b) use ($keys, $desc) {
            foreach ($keys as $i => $k) {
                $cmp = is_string($a[$k]) ? strcasecmp($a[$k], $b[$k]) : $a[$k] <=> $b[$k];
                if ($cmp !== 0) {
                    return $i === 0 && $desc ? -$cmp : $cmp;
                }
            }

            return 0;
        });
    }

    private function sjNumbers(array $row): string
    {
        return implode(' ', $row['sj_masuk']);
    }

    private function totals(Collection $rows): array
    {
        $target = $rows->sum('target_to_date');
        $delivery = $rows->sum('delivery');

        return [
            'parts' => $rows->count(),
            'forecast' => $rows->sum('forecast'),
            'target_to_date' => $target,
            'incoming' => $rows->sum('incoming'),
            'production' => $rows->sum('production'),
            'ok' => $rows->sum('ok'),
            'ng' => $rows->sum('ng'),
            'delivery' => $delivery,
            'stock_fg' => $rows->sum('stock_fg'),
            'delivery_pct' => $target > 0 ? round($delivery / $target * 100, 1) : null,
        ];
    }

    private function computeRow(array $p, int $workdays, int $elapsed): array
    {
        $forecast = (int) $p['forecast'];
        $target = $forecast > 0 && $workdays > 0 ? (int) round($forecast / $workdays * $elapsed) : 0;
        $incoming = (int) array_sum(array_column($p['receipts'], 'qty'));
        $delivery = (int) array_sum(array_column($p['deliveries'], 'qty'));
        $ok = (int) $p['ok'];

        $cusLabel = $p['customer_name'] ?? (self::CUSTOMERS[$p['customer_id']] ?? $p['customer_id']);

        return [
            'id' => $p['id'],
            'customer_id' => $p['customer_id'],
            'customer_name' => $cusLabel,
            'part_name' => $p['name'],
            'has_forecast' => $forecast > 0,
            'forecast' => $forecast,
            'target_to_date' => $target,
            'incoming' => $incoming,
            'production' => (int) $p['production'],
            'ok' => $ok,
            'ng' => (int) $p['ng'],
            'delivery' => $delivery,
            'stock_fg' => max(0, $ok - $delivery),
            'delivery_pct' => $target > 0 ? round($delivery / $target * 100, 1) : null,
            'sj_masuk' => array_column($p['receipts'], 'number'),
        ];
    }

    /**
     * Titik sambung sumber data. Mengembalikan semua part yang masuk ke line
     * (di forecast maupun tidak). Kontrak tiap elemen:
     * id, customer_id, name, forecast, production, ok, ng,
     * receipts[]   {id, number (SJ masuk), date, qty}
     * deliveries[] {number (SJ keluar), date, qty}
     */
    protected function loadParts(string $lineCode, int $year, int $month): Collection
    {
        if ((bool) env('EPINDO_MASTER_ENABLED', false) && ! empty(config('database.connections.epindo_master.username'))) {
            try {
                $live = $this->loadMasterParts($lineCode, $year, $month);
                $this->lastSource = 'epindo_master_live';

                return $live;
            } catch (Throwable) {
                // Fallback ke data contoh jika server induk tidak terjangkau
            }
        }

        $this->lastSource = 'sample';

        return $this->sampleParts($lineCode, $year, $month);
    }

    private function loadMasterParts(string $lineCode, int $year, int $month): Collection
    {
        $m = DB::connection('epindo_master');
        $cfg = config("epindo.lines.{$lineCode}", []);
        $aliases = array_map('strtoupper', $cfg['aliases'] ?? [$lineCode]);
        $loadTbl = $cfg['tables']['loading'] ?? null;
        $inspTbl = $cfg['tables']['inspeksi'] ?? null;

        // 1. Forecast bulanan per part di line ini
        $fcRows = $m->table('forecast as f')
            ->join('item_forecast as ifc', 'ifc.id_forecast', '=', 'f.id')
            ->where('f.forecast_thn', $year)
            ->where('f.forecast_bln', $month)
            ->whereIn(DB::raw('UPPER(f.line)'), $aliases)
            ->whereNull('ifc.deleted_at')
            ->selectRaw('ifc.part_id, SUM(COALESCE(ifc.qty, 0)) as qty')
            ->groupBy('ifc.part_id')
            ->pluck('qty', 'part_id');

        // 2. Hasil proses produksi dari loading_{line}
        $prodRows = $loadTbl
            ? $m->table($loadTbl)
                ->whereYear('tgl_input_loading', $year)
                ->whereMonth('tgl_input_loading', $month)
                ->whereNull('deleted_at')
                ->selectRaw('part_id, SUM(COALESCE(qty, 0)) as qty')
                ->groupBy('part_id')
                ->pluck('qty', 'part_id')
            : collect();

        // 3. Hasil inspeksi OK & NG dari inspeksi_{line}
        $inspRows = $inspTbl
            ? $m->table($inspTbl)
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month)
                ->selectRaw('id_part, SUM(COALESCE(part_ok, 0)) as ok_qty, SUM(COALESCE(part_ng, 0)) as ng_qty')
                ->groupBy('id_part')
                ->get()
                ->keyBy('id_part')
            : collect();

        // 4. Part yang terdaftar di line ini (processline1..3) untuk menangkap incoming tanpa forecast
        $linePartIds = $m->table('part_all')
            ->where(function ($q) use ($aliases) {
                $q->whereIn(DB::raw('UPPER(processline1)'), $aliases)
                    ->orWhereIn(DB::raw('UPPER(processline2)'), $aliases)
                    ->orWhereIn(DB::raw('UPPER(processline3)'), $aliases);
            })
            ->pluck('part_id');

        $candidateIds = collect($fcRows->keys())
            ->merge($prodRows->keys())
            ->merge($inspRows->keys())
            ->merge($linePartIds)
            ->unique()
            ->values();

        if ($candidateIds->isEmpty()) {
            return collect();
        }

        // 5. Incoming + Nomor Surat Jalan Masuk
        $incRows = $m->table('incoming')
            ->whereYear('tgl_input', $year)
            ->whereMonth('tgl_input', $month)
            ->whereNull('deleted_at')
            ->whereIn('part_id', $candidateIds)
            ->orderBy('tgl_input')
            ->get(['id', 'part_id', 'no_sj_customer', 'tgl_input', 'qty_aktual', 'qty_sj']);

        $receiptsByPart = [];
        foreach ($incRows as $r) {
            $qty = (int) ($r->qty_aktual ?? $r->qty_sj ?? 0);
            $receiptsByPart[$r->part_id][] = [
                'id' => 'INC-'.$r->id,
                'number' => (string) ($r->no_sj_customer ?: 'SJM-'.$r->id),
                'date' => (string) $r->tgl_input,
                'qty' => $qty,
            ];
        }

        // Hanya tampilkan part yang masuk (incoming), ada di forecast, atau diproduksi bulan ini
        $activeIds = collect($fcRows->keys())
            ->merge($prodRows->keys())
            ->merge(array_keys($receiptsByPart))
            ->unique()
            ->values();

        if ($activeIds->isEmpty()) {
            return collect();
        }

        // 6. Delivery (sj_customer + item_sj_customer)
        $delRows = $m->table('item_sj_customer as isj')
            ->join('sj_customer as sj', 'sj.id', '=', 'isj.sj_id')
            ->whereYear('sj.tgl_terbit', $year)
            ->whereMonth('sj.tgl_terbit', $month)
            ->whereNull('sj.deleted_at')
            ->whereNull('isj.deleted_at')
            ->whereIn('isj.part_id', $activeIds)
            ->orderBy('sj.tgl_terbit')
            ->get(['isj.part_id', 'isj.qty', 'sj.no_surat_jalan', 'sj.tgl_terbit', 'sj.id']);

        $deliveriesByPart = [];
        foreach ($delRows as $d) {
            $deliveriesByPart[$d->part_id][] = [
                'number' => (string) ($d->no_surat_jalan ?: 'SJ-'.$d->id),
                'date' => (string) $d->tgl_terbit,
                'qty' => (int) ($d->qty ?? 0),
            ];
        }

        // 7. Master Part & Customer
        $partMeta = $m->table('part_all as p')
            ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'p.cus_id')
            ->whereIn('p.part_id', $activeIds)
            ->get(['p.part_id', 'p.partname', 'c.cus_code', 'c.cus_name'])
            ->keyBy('part_id');

        return $activeIds->map(function ($pid) use ($partMeta, $fcRows, $prodRows, $inspRows, $receiptsByPart, $deliveriesByPart, $lineCode) {
            $meta = $partMeta->get($pid);
            $insp = $inspRows->get($pid);

            return [
                'id' => "{$lineCode}-{$pid}",
                'customer_id' => (string) ($meta->cus_code ?? '-'),
                'customer_name' => (string) ($meta->cus_name ?? $meta->cus_code ?? '-'),
                'name' => (string) ($meta->partname ?? "Part #{$pid}"),
                'forecast' => (int) round((float) ($fcRows->get($pid) ?? 0)),
                'production' => (int) round((float) ($prodRows->get($pid) ?? 0)),
                'ok' => (int) round((float) ($insp->ok_qty ?? 0)),
                'ng' => (int) round((float) ($insp->ng_qty ?? 0)),
                'receipts' => $receiptsByPart[$pid] ?? [],
                'deliveries' => $deliveriesByPart[$pid] ?? [],
            ];
        })->values();
    }

    private function sampleParts(string $lineCode, int $year, int $month): Collection
    {
        $catalog = self::CATALOG[$lineCode]['parts'] ?? [];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $out = [];

        foreach ($catalog as $i => [$cus, $name]) {
            $seed = crc32("$lineCode|$year|$month|$i");
            $rnd = fn (int $n) => (int) (($seed = ($seed * 1103515245 + 12345) & 0x7fffffff) % $n);

            // Part ke-4, ke-8, dst. masuk tanpa forecast (order spot).
            $hasForecast = ($i + 1) % 4 !== 0;
            $forecast = $hasForecast ? (3 + $rnd(12)) * 1000 : 0;
            $base = $hasForecast ? $forecast : (500 + $rnd(1500));

            $receiptCount = 2 + $rnd(3);
            $receipts = [];
            $remaining = (int) round($base * (0.75 + $rnd(35) / 100));
            for ($r = 0; $r < $receiptCount; $r++) {
                $qty = $r === $receiptCount - 1 ? $remaining : intdiv($remaining, $receiptCount - $r) + $rnd(50);
                $qty = max(0, min($qty, $remaining));
                $remaining -= $qty;
                $day = min($daysInMonth, 1 + $rnd($daysInMonth));
                $date = Carbon::create($year, $month, $day);
                $receipts[] = [
                    'id' => sprintf('INC-%s-%02d%02d-%02d-%d', $lineCode, $month % 100, $i + 1, $r + 1, $year % 100),
                    'number' => sprintf('SJM/%s/%04d/%s', $cus, 1000 + $rnd(8999), $date->format('ymd')),
                    'date' => $date->toDateString(),
                    'qty' => $qty,
                ];
            }
            usort($receipts, fn ($a, $b) => strcmp($a['date'], $b['date']));

            $incoming = array_sum(array_column($receipts, 'qty'));
            $production = (int) round($incoming * (0.9 + $rnd(10) / 100));
            $ng = (int) round($production * ($rnd(40) / 1000));
            $ok = $production - $ng;

            $deliveryTotal = (int) round($ok * (0.6 + $rnd(35) / 100));
            $deliveries = [];
            $dRemaining = $deliveryTotal;
            $dCount = 1 + $rnd(3);
            for ($d = 0; $d < $dCount; $d++) {
                $qty = $d === $dCount - 1 ? $dRemaining : intdiv($dRemaining, $dCount - $d);
                $dRemaining -= $qty;
                $day = min($daysInMonth, 1 + $rnd($daysInMonth));
                $date = Carbon::create($year, $month, $day);
                $deliveries[] = [
                    'number' => sprintf('SJK/%s/%04d/%s', $cus, 1000 + $rnd(8999), $date->format('ymd')),
                    'date' => $date->toDateString(),
                    'qty' => $qty,
                ];
            }

            $out[] = [
                'id' => sprintf('%s-%s-%03d', $lineCode, $cus, $i + 1),
                'customer_id' => $cus,
                'name' => $name,
                'forecast' => $forecast,
                'production' => $production,
                'ok' => $ok,
                'ng' => $ng,
                'receipts' => $receipts,
                'deliveries' => $deliveries,
            ];
        }

        return collect($out);
    }

    private function workdays(int $year, int $month): int
    {
        return $this->countWorkdays(Carbon::create($year, $month, 1), Carbon::create($year, $month, 1)->endOfMonth());
    }

    private function elapsedWorkdays(int $year, int $month, Carbon $today): int
    {
        $start = Carbon::create($year, $month, 1);
        $end = $start->copy()->endOfMonth();

        if ($today->lt($start)) {
            return 0;
        }

        return $this->countWorkdays($start, $today->gt($end) ? $end : $today);
    }

    private function countWorkdays(Carbon $from, Carbon $to): int
    {
        $n = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            // Minggu libur; Sabtu kerja bila WORKDAYS_PER_WEEK = 6.
            if ($d->isSunday() || (self::WORKDAYS_PER_WEEK === 5 && $d->isSaturday())) {
                continue;
            }
            $n++;
        }

        return $n;
    }
}
