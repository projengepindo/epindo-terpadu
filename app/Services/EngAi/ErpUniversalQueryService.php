<?php

namespace App\Services\EngAi;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Universal read-only reader untuk SEMUA tabel di database ERP `project_epindo`
 * (koneksi `epindo_master`).
 *
 * Fitur:
 * - Penemuan skema otomatis dari `information_schema.TABLES` & `COLUMNS` (di-cache 1 jam).
 * - Pemblokiran tabel/kolom sensitif (password, token, secret, auth).
 * - Pencocokan pertanyaan ke tabel ERP yang paling relevan (nama tabel langsung, sinonim domain,
 *   dan pencocokan token ke seluruh ~579 tabel).
 * - Query strictly READ-ONLY dengan batas waktu (`MAX_EXECUTION_TIME`) & `LIMIT` agar aman
 *   untuk tabel jutaan baris dan hemat token untuk LLM lokal.
 */
class ErpUniversalQueryService
{
    private const CONNECTION = 'epindo_master';

    private const CACHE_TTL = 3600;

    /**
     * Pola nama tabel sensitif/sistem yang tidak boleh dibaca AI.
     */
    private const BLOCKED_TABLE_PATTERNS = [
        '/^users?$/i',
        '/password/i',
        '/token/i',
        '/^sessions?$/i',
        '/^oauth_/i',
        '/^migrations$/i',
        '/^failed_jobs$/i',
        '/^jobs$/i',
        '/^job_batches$/i',
        '/^cache/i',
        '/^permissions?$/i',
        '/^roles?$/i',
        '/^model_has_/i',
        '/^role_has_/i',
    ];

    /**
     * Pola kolom sensitif yang selalu disaring keluar.
     */
    private const BLOCKED_COLUMN_PATTERN = '/(password|passwd|secret|token|api_key|remember_token|private_key)/i';

    /**
     * 7 tabel checksheet live yang sudah ditangani khusus oleh LineChecksheetLiveService.
     */
    private const CHECKSHEET_TABLES = [
        'monitor_temperatures',
        'checksheet_ph',
        'checksheet_ampere',
        'laporan_pemagnetan',
        'checksheet_autonomous_mtc',
        'penambahan_chemical',
        'verifikasi_dozing_pump',
    ];

    /**
     * Sinonim domain ERP Indonesia/Inggris -> kandidat nama tabel di project_epindo.
     *
     * @var array<string, array<int, string>>
     */
    private const DOMAIN_SYNONYMS = [
        'invoice|penjualan|sales|omzet|tagihan|faktur' => ['invoice', 'detail_invoice', 'kapasitas_target_sales'],
        'surat jalan|delivery|pengiriman|kirim|otd|sj' => ['sj_customer', 'item_sj_customer', 'delivery_note', 'item_laporan_cso'],
        'analisa|lab|laboratorium|titrasi|konsentrasi|komposisi' => ['item_hasil_analisa', 'hasil_analisa', 'analisa_dan_proses'],
        'stok|stock|gudang|inventory|persediaan|sisa' => ['stok_awal', 'stok_awal_fix', 'qty_sisa', 'incoming'],
        'incoming|terima barang|penerimaan|kedatangan' => ['incoming', 'print_incoming'],
        'part|master part|barang|produk|dm2|luas permukaan' => ['part_all'],
        'claim|klaim|komplain|customer claim' => ['item_laporan_qc', 'laporan_qc'],
        'customer|pelanggan|klien' => ['registrasi_customer', 'customer'],
        'inspeksi|reject|ng|cacat|defect|ok' => ['inspeksi_pz6', 'ng_inspeksi_pz6', 'inspeksi', 'ng_inspeksi', 'inspeksi_nikel', 'ng_inspeksi_nickel', 'inspeksi_barrel', 'ng_inspeksi_barrel', 'inspeksi_pzir', 'ng_inspeksi_pzir'],
        'loading|produksi|output|spv|produktivitas' => ['laporan_spv', 'isi_laporan_spv', 'loading_pz6', 'input_loading', 'loading_nikel', 'loading_barrel', 'loading_pzir'],
        'air|water|utilitas|wwtp|limbah' => ['air'],
        'karyawan|absensi|kehadiran|operator|manpower|schedule|jadwal' => ['absensi_x100c', 'item_schedule_karyawan', 'karyawan'],
        'rectifier|hoist' => ['tab_hoist', 'status_hoist_unloading', 'rectifier1_pn1', 'rectifier2_pn1'],
        'planning|rencana produksi|plan' => ['item_planning_all'],
        'qc|quality|kualitas' => ['item_laporan_qc', 'qc_print', 'item_qc_print'],
    ];

    public function isEnabled(): bool
    {
        return (bool) config('epindo_master.enabled', false);
    }

    public function databaseName(): string
    {
        return (string) config('epindo_master.database', 'project_epindo');
    }

    /**
     * Daftar seluruh tabel BASE TABLE di `project_epindo` beserta estimasi jumlah barisnya (cached).
     *
     * @return array<string, int> Map table_name => estimated_rows
     */
    public function listTables(): array
    {
        if (! $this->isEnabled()) {
            return [];
        }

        $db = $this->databaseName();

        return Cache::remember("erp_universal_tables_{$db}", self::CACHE_TTL, function () use ($db) {
            try {
                $rows = DB::connection(self::CONNECTION)->select(
                    'SELECT TABLE_NAME, COALESCE(TABLE_ROWS, 0) AS TABLE_ROWS
                     FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ?
                     ORDER BY TABLE_NAME ASC',
                    [$db, 'BASE TABLE']
                );

                $tables = [];
                foreach ($rows as $row) {
                    $name = (string) ($row->TABLE_NAME ?? $row->table_name ?? '');
                    if ($name === '' || $this->isBlockedTable($name)) {
                        continue;
                    }
                    $tables[$name] = (int) ($row->TABLE_ROWS ?? $row->table_rows ?? 0);
                }

                return $tables;
            } catch (Throwable $e) {
                Log::warning('ErpUniversalQueryService::listTables gagal', ['error' => $e->getMessage()]);

                return [];
            }
        });
    }

    /**
     * Metadata kolom untuk satu tabel (sudah menyaring kolom sensitif).
     *
     * @return array<int, array{name: string, type: string, key: string}>
     */
    public function getTableColumns(string $table): array
    {
        $tables = $this->listTables();
        if (! array_key_exists($table, $tables)) {
            return [];
        }

        $db = $this->databaseName();

        return Cache::remember("erp_universal_cols_{$db}_{$table}", self::CACHE_TTL, function () use ($db, $table) {
            try {
                $rows = DB::connection(self::CONNECTION)->select(
                    'SELECT COLUMN_NAME, DATA_TYPE, COLUMN_KEY
                     FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                     ORDER BY ORDINAL_POSITION ASC',
                    [$db, $table]
                );

                $cols = [];
                foreach ($rows as $row) {
                    $name = (string) ($row->COLUMN_NAME ?? $row->column_name ?? '');
                    if ($name === '' || preg_match(self::BLOCKED_COLUMN_PATTERN, $name) === 1) {
                        continue;
                    }
                    $cols[] = [
                        'name' => $name,
                        'type' => Str::lower((string) ($row->DATA_TYPE ?? $row->data_type ?? '')),
                        'key' => (string) ($row->COLUMN_KEY ?? $row->column_key ?? ''),
                    ];
                }

                return $cols;
            } catch (Throwable $e) {
                Log::warning('ErpUniversalQueryService::getTableColumns gagal', ['table' => $table, 'error' => $e->getMessage()]);

                return [];
            }
        });
    }

    /**
     * Eksekusi SQL strictly READ-ONLY terhadap `project_epindo` dengan proteksi penuh.
     *
     * @return array{ok: bool, rows?: array<int, array<string, mixed>>, error?: string}
     */
    public function executeReadOnlySql(string $sql, int $maxRows = 20): array
    {
        if (! $this->isEnabled()) {
            return ['ok' => false, 'error' => 'Koneksi ERP epindo_master belum aktif.'];
        }

        $clean = trim($sql);
        $clean = rtrim($clean, ';');

        if ($clean === '' || str_contains($clean, ';')) {
            return ['ok' => false, 'error' => 'Hanya satu pernyataan SQL yang diizinkan.'];
        }

        if (preg_match('/^(SELECT|SHOW|DESCRIBE|DESC)\b/i', $clean) !== 1) {
            return ['ok' => false, 'error' => 'Hanya query READ-ONLY (SELECT/SHOW/DESCRIBE) yang diizinkan.'];
        }

        if (preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE|GRANT|REVOKE|LOCK|UNLOCK|CALL|PREPARE|EXECUTE|DEALLOCATE|HANDLER|LOAD_FILE|BENCHMARK|SLEEP)\b|INTO\s+(OUTFILE|DUMPFILE)/i', $clean) === 1) {
            return ['ok' => false, 'error' => 'Kata kunci non-read-only terdeteksi dan diblokir.'];
        }

        if (preg_match('/^SELECT\b/i', $clean) === 1) {
            $maxRows = max(1, min(50, $maxRows));
            if (preg_match('/\bLIMIT\s+\d+/i', $clean) !== 1) {
                $clean .= " LIMIT {$maxRows}";
            }
            if (stripos($clean, 'MAX_EXECUTION_TIME') === false) {
                $clean = preg_replace('/^SELECT\b/i', 'SELECT /*+ MAX_EXECUTION_TIME(3000) */', $clean, 1);
            }
        }

        try {
            $raw = DB::connection(self::CONNECTION)->select($clean);
            $rows = [];
            foreach (array_slice($raw, 0, $maxRows) as $item) {
                $arr = (array) $item;
                foreach (array_keys($arr) as $k) {
                    if (preg_match(self::BLOCKED_COLUMN_PATTERN, (string) $k) === 1) {
                        unset($arr[$k]);
                    }
                }
                $rows[] = $arr;
            }

            return ['ok' => true, 'rows' => $rows];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Bangun evidence live dari tabel-tabel ERP `project_epindo` yang relevan dengan pertanyaan.
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>
     */
    public function buildAiEvidence(string $question, array $context = []): array
    {
        if (! $this->isEnabled()) {
            return [];
        }

        $tables = $this->listTables();
        if ($tables === []) {
            return [];
        }

        $qLower = Str::lower($question);

        // Kasus 1: User menanyakan daftar tabel / katalog ERP
        if (preg_match('/\b(daftar tabel|semua tabel|tabel apa saja|tabel erp|list tabel|struktur database|schema erp)\b/i', $qLower) === 1) {
            return [$this->buildCatalogEvidence($tables)];
        }

        // Deteksi line & periode
        $line = Str::upper(trim((string) ($context['line'] ?? '')));
        if ($line === '' && preg_match('/\b(PZ6|PZIR|PN1|PBR|PHC|PEN)\b/i', $question, $m) === 1) {
            $line = Str::upper($m[1]);
        }

        $year = null;
        $month = null;
        $period = (string) ($context['period'] ?? '');
        if (preg_match('/^(\d{4})-(\d{2})/', $period, $pm) === 1) {
            $year = (int) $pm[1];
            $month = (int) $pm[2];
        }

        // Kasus 2: Temukan 1-2 tabel ERP paling relevan
        $matched = $this->matchRelevantTables($question, $tables, $line, 2);
        if ($matched === []) {
            return [];
        }

        $evidences = [];
        foreach ($matched as $tableName => $estRows) {
            $card = $this->buildTableEvidence($tableName, $estRows, $line, $year, $month);
            if ($card !== null) {
                $evidences[] = $card;
            }
        }

        return $evidences;
    }

    /**
     * Cocokkan pertanyaan ke seluruh katalog tabel ERP (nama langsung, sinonim domain, token).
     *
     * @param  array<string, int>  $tables
     * @return array<string, int> Top matched tables (table_name => est_rows)
     */
    protected function matchRelevantTables(string $question, array $tables, string $line, int $limit = 2): array
    {
        $qLower = Str::lower($question);
        $scores = [];
        $explicitTables = [];

        // 1. Cek penyebutan nama tabel secara langsung (prioritas tertinggi)
        foreach ($tables as $name => $rows) {
            if (strlen($name) < 3) {
                continue;
            }
            if (preg_match('/(?<![a-z0-9_])'.preg_quote($name, '/').'(?![a-z0-9_])/i', $qLower) === 1) {
                $scores[$name] = ($scores[$name] ?? 0) + 120.0;
                $explicitTables[$name] = true;
            }
        }

        // 2. Cocokkan sinonim domain ERP
        $lineTokens = $this->lineTableTokens($line);
        foreach (self::DOMAIN_SYNONYMS as $pattern => $candidates) {
            if (preg_match('/\b('.$pattern.')\b/i', $qLower) === 1) {
                foreach ($candidates as $idx => $cand) {
                    if (! array_key_exists($cand, $tables)) {
                        continue;
                    }
                    $boost = max(18.0, 36.0 - ($idx * 3.0));
                    foreach ($lineTokens as $lt) {
                        if (str_contains($cand, $lt)) {
                            $boost += 18.0;
                            break;
                        }
                    }
                    $scores[$cand] = ($scores[$cand] ?? 0) + $boost;
                }
            }
        }

        // 3. Pencocokan token pertanyaan terhadap nama semua 579 tabel
        $stopWords = [
            'yang', 'dan', 'tidak', 'itu', 'dengan', 'pada', 'untuk', 'dari', 'atau', 'juga', 'adalah', 'bulan', 'tahun',
            'data', 'hasil', 'berapa', 'bagaimana', 'status', 'tolong', 'tampilkan', 'cek', 'lihat',
            'tabel', 'table', 'erp', 'sistem', 'line', 'proses', 'semua', 'terbaru', 'hari', 'ini',
            'apa', 'saja', 'bisa', 'baca', 'ada', 'perlu', 'diperbaiki', 'paling', 'besar', 'kecil',
            'pz6', 'pzir', 'pn1', 'pbr', 'phc', 'pen',
        ];

        $tokens = collect(preg_split('/[^a-z0-9]+/i', $qLower))
            ->filter(fn ($t) => strlen($t) >= 3 && ! in_array($t, $stopWords, true))
            ->unique()
            ->values()
            ->all();

        if ($tokens !== []) {
            foreach ($tables as $name => $rows) {
                if (str_starts_with($name, 'temp_') && ! isset($explicitTables[$name])) {
                    continue;
                }
                $parts = explode('_', Str::lower($name));
                $hits = 0;
                foreach ($tokens as $tok) {
                    if (in_array($tok, $parts, true)) {
                        $hits += 2;
                    } elseif (strlen($tok) >= 4 && str_contains($name, $tok)) {
                        $hits += 1;
                    }
                }
                if ($hits > 0) {
                    $score = $hits * 8.0;
                    if ($rows > 0) {
                        $score += 3.0;
                    }
                    foreach ($lineTokens as $lt) {
                        if (str_contains($name, $lt)) {
                            $score += 10.0;
                            break;
                        }
                    }
                    $scores[$name] = ($scores[$name] ?? 0) + $score;
                }
            }
        }

        // Singkirkan 7 tabel checksheet jika tidak disebut langsung (sudah dicakup LineChecksheetLiveService)
        foreach (self::CHECKSHEET_TABLES as $csTable) {
            if (! isset($explicitTables[$csTable])) {
                unset($scores[$csTable]);
            }
        }

        // Hanya ambil tabel yang skornya cukup meyakinkan (>= 16)
        $scores = array_filter($scores, fn ($s) => $s >= 16.0);
        if ($scores === []) {
            return [];
        }

        arsort($scores);
        $selected = [];
        foreach (array_slice(array_keys($scores), 0, $limit) as $tableName) {
            $selected[$tableName] = $tables[$tableName];
        }

        return $selected;
    }

    /**
     * Ambil ringkasan + sampel baris terbaru dari satu tabel ERP secara aman (read-only).
     *
     * @return array<string, mixed>|null
     */
    protected function buildTableEvidence(string $table, int $estRows, string $line, ?int $year, ?int $month): ?array
    {
        $columns = $this->getTableColumns($table);
        if ($columns === []) {
            return null;
        }

        $colNames = array_column($columns, 'name');
        $dateCol = $this->detectDateColumn($columns);
        $lineCol = $this->detectLineColumn($columns);
        $sortCol = $this->detectSortColumn($columns, $dateCol);

        $selectCols = array_slice($colNames, 0, 10);
        $selectSql = implode(', ', array_map(fn ($c) => "`{$c}`", $selectCols));

        $whereParts = [];
        $bindings = [];
        $filterDesc = [];

        if ($line !== '' && $lineCol !== null) {
            $whereParts[] = "UPPER(`{$lineCol}`) = ?";
            $bindings[] = $line;
            $filterDesc[] = "line={$line}";
        }

        $periodApplied = false;
        if ($year !== null && $month !== null && $dateCol !== null) {
            $start = sprintf('%04d-%02d-01', $year, $month);
            $nextMonth = $month === 12 ? sprintf('%04d-01-01', $year + 1) : sprintf('%04d-%02d-01', $year, $month + 1);
            $whereParts[] = "`{$dateCol}` >= ? AND `{$dateCol}` < ?";
            $bindings[] = $start;
            $bindings[] = $nextMonth;
            $filterDesc[] = sprintf('periode=%04d-%02d', $year, $month);
            $periodApplied = true;
        }

        $whereSql = $whereParts !== [] ? ' WHERE '.implode(' AND ', $whereParts) : '';
        $orderSql = $sortCol !== null ? " ORDER BY `{$sortCol}` DESC" : '';

        $rows = [];
        $periodCount = null;

        try {
            $rows = DB::connection(self::CONNECTION)->select(
                "SELECT /*+ MAX_EXECUTION_TIME(3000) */ {$selectSql} FROM `{$table}`{$whereSql}{$orderSql} LIMIT 6",
                $bindings
            );

            // Jika filter periode tidak menghasilkan baris, fallback ke 6 baris terbaru tanpa filter periode
            if ($rows === [] && $periodApplied) {
                $fallbackWhere = ($line !== '' && $lineCol !== null) ? " WHERE UPPER(`{$lineCol}`) = ?" : '';
                $fallbackBindings = ($line !== '' && $lineCol !== null) ? [$line] : [];
                $rows = DB::connection(self::CONNECTION)->select(
                    "SELECT /*+ MAX_EXECUTION_TIME(3000) */ {$selectSql} FROM `{$table}`{$fallbackWhere}{$orderSql} LIMIT 6",
                    $fallbackBindings
                );
                $filterDesc = $line !== '' && $lineCol !== null ? ["line={$line}", 'terbaru'] : ['terbaru'];
                $periodApplied = false;
            }

            // Hitung jumlah baris periode secara aman jika tabel tidak terlalu besar atau ada filter
            if ($periodApplied || $estRows <= 150000) {
                $cntRow = DB::connection(self::CONNECTION)->selectOne(
                    "SELECT /*+ MAX_EXECUTION_TIME(2500) */ COUNT(*) AS cnt FROM `{$table}`{$whereSql}",
                    $bindings
                );
                $periodCount = (int) ($cntRow->cnt ?? 0);
            }
        } catch (Throwable $e) {
            Log::warning('ErpUniversalQueryService::buildTableEvidence gagal', [
                'table' => $table,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $lines = [
            "Tabel ERP `project_epindo.{$table}` (estimasi total: ".number_format($estRows, 0, ',', '.').' baris'
            .($periodCount !== null ? ', cocok filter: '.number_format($periodCount, 0, ',', '.').' baris' : '')
            .($filterDesc !== [] ? ', filter: '.implode(', ', $filterDesc) : '').')',
            'Kolom utama: '.implode(', ', array_slice($colNames, 0, 14)).(count($colNames) > 14 ? ' (+'.(count($colNames) - 14).' lainnya)' : ''),
        ];

        if ($rows === []) {
            $lines[] = '- Tidak ada baris data ditemukan pada tabel ini.';
        } else {
            $lines[] = 'Sampel '.count($rows).' baris terbaru:';
            foreach ($rows as $idx => $r) {
                $arr = (array) $r;
                $pairs = [];
                foreach ($arr as $k => $v) {
                    if ($v === null || $v === '') {
                        continue;
                    }
                    $val = Str::limit(preg_replace('/\s+/', ' ', trim((string) $v)), 42, '...');
                    $pairs[] = "{$k}={$val}";
                    if (count($pairs) >= 7) {
                        break;
                    }
                }
                $lines[] = ($idx + 1).'. '.implode(' | ', $pairs);
            }
        }

        return [
            'id' => 'erp-table-'.$table,
            'source' => 'live_erp',
            'source_type' => 'erp_table',
            'title' => "Live ERP Tabel `{$table}` — project_epindo",
            'snippet' => Str::limit(implode("\n", $lines), 950, '...'),
            'credibility' => 0.96,
            'score' => 95.0,
        ];
    }

    /**
     * Ringkasan katalog seluruh tabel ERP jika user bertanya daftar tabel apa saja yang tersedia.
     *
     * @param  array<string, int>  $tables
     * @return array<string, mixed>
     */
    protected function buildCatalogEvidence(array $tables): array
    {
        $total = count($tables);
        $sorted = $tables;
        arsort($sorted);
        $top20 = array_slice($sorted, 0, 20, true);

        $topList = [];
        foreach ($top20 as $name => $rows) {
            $topList[] = "{$name} (".number_format($rows, 0, ',', '.').')';
        }

        $snippet = implode("\n", [
            "Database ERP `{$this->databaseName()}` memiliki {$total} tabel yang dapat dibaca AI secara live (read-only).",
            'Kategori utama: Produksi & Loading (laporan_spv, isi_laporan_spv, loading_*), Inspeksi & NG (inspeksi_*, ng_inspeksi_*), Lab & Analisa (item_hasil_analisa, analisa_dan_proses), Checksheet EAISY (monitor_temperatures, checksheet_ph, checksheet_ampere, laporan_pemagnetan, checksheet_autonomous_mtc, penambahan_chemical, verifikasi_dozing_pump), Sales & Invoice (invoice, detail_invoice, kapasitas_target_sales), Delivery/SJ (sj_customer, item_sj_customer, delivery_note, item_laporan_cso), Incoming & Stok (incoming, stok_awal, qty_sisa), Master (part_all, registrasi_customer), QC Claim (item_laporan_qc), Utilitas (air), HR/Absensi (absensi_x100c, item_schedule_karyawan).',
            '20 tabel terbesar: '.implode(', ', $topList),
            'Tips: sebutkan nama tabel atau topik spesifik (mis. "cek tabel part_all", "cek invoice bulan ini", "cek item_hasil_analisa") agar AI mengambil datanya langsung.',
        ]);

        return [
            'id' => 'erp-catalog-summary',
            'source' => 'live_erp',
            'source_type' => 'erp_catalog',
            'title' => "Katalog {$total} Tabel ERP — {$this->databaseName()}",
            'snippet' => $snippet,
            'credibility' => 0.98,
            'score' => 98.0,
        ];
    }

    protected function isBlockedTable(string $name): bool
    {
        foreach (self::BLOCKED_TABLE_PATTERNS as $pattern) {
            if (preg_match($pattern, $name) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    protected function lineTableTokens(string $line): array
    {
        return match ($line) {
            'PZ6' => ['pz6'],
            'PZIR' => ['pzir'],
            'PN1' => ['pn1', 'nikel', 'nickel'],
            'PBR' => ['barrel', 'pbr'],
            'PHC' => ['phc'],
            'PEN' => ['pen'],
            default => [],
        };
    }

    /**
     * @param  array<int, array{name: string, type: string, key: string}>  $columns
     */
    protected function detectDateColumn(array $columns): ?string
    {
        $preferred = ['tanggal', 'tgl', 'tgl_invoice', 'tgl_sj', 'date', 'shift', 'waktu', 'created_at', 'updated_at'];
        $byName = [];
        foreach ($columns as $col) {
            $byName[Str::lower($col['name'])] = $col;
        }

        foreach ($preferred as $cand) {
            if (isset($byName[$cand]) && in_array($byName[$cand]['type'], ['date', 'datetime', 'timestamp'], true)) {
                return $byName[$cand]['name'];
            }
        }

        foreach ($columns as $col) {
            if (in_array($col['type'], ['date', 'datetime', 'timestamp'], true)) {
                return $col['name'];
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{name: string, type: string, key: string}>  $columns
     */
    protected function detectLineColumn(array $columns): ?string
    {
        foreach ($columns as $col) {
            if (in_array(Str::lower($col['name']), ['line', 'kode_line', 'nama_line'], true)) {
                return $col['name'];
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{name: string, type: string, key: string}>  $columns
     */
    protected function detectSortColumn(array $columns, ?string $dateCol): ?string
    {
        foreach ($columns as $col) {
            if ($col['key'] === 'PRI') {
                return $col['name'];
            }
        }

        if ($dateCol !== null) {
            return $dateCol;
        }

        foreach ($columns as $col) {
            if (Str::lower($col['name']) === 'id') {
                return $col['name'];
            }
        }

        return null;
    }
}
