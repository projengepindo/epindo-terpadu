<?php

namespace App\Console\Commands;

use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmPlan;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ImportPmChecksheetsCommand extends Command
{
    protected $signature = 'pm:import-checksheets
        {path? : Path folder berisi file Excel check sheet (default: storage/app/pm-checksheets)}
        {--fresh : Hapus data mesin, rencana, dan eksekusi PM lama sebelum impor}
        {--pic=Operator & Leader Maintenance Mesin : Nama PIC default untuk seluruh rencana PM}';

    protected $description = 'Import master mesin dan item checklist Preventive Maintenance dari file Excel check sheet manual';

    public function handle(): int
    {
        ini_set('memory_limit', '1024M');

        $argPath = (string) ($this->argument('path') ?? '');
        $dir = rtrim($argPath !== '' ? $argPath : storage_path('app/pm-checksheets'), "\\/");
        if (! is_dir($dir)) {
            $this->error("Folder tidak ditemukan: {$dir}");

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            MaintenancePmExecution::query()->delete();
            MaintenancePmPlan::query()->delete();
            MaintenanceMachine::query()->delete();
            $this->warn('Data mesin, rencana, dan eksekusi PM lama telah dibersihkan (--fresh).');
        }

        $picName = trim((string) $this->option('pic')) ?: 'Operator & Leader Maintenance Mesin';

        $files = array_values(array_filter(
            glob($dir.'/*.{xlsx,xls}', GLOB_BRACE) ?: [],
            fn (string $f): bool => ! str_starts_with(basename($f), '~$')
        ));

        if ($files === []) {
            $this->warn("Tidak ada file .xlsx / .xls di {$dir}");

            return self::SUCCESS;
        }

        $machinesCreated = 0;
        $machinesUpdated = 0;
        $plansSynced = 0;
        $totalItems = 0;

        foreach ($files as $file) {
            $filename = basename($file);
            $lineCode = $this->detectLineCode($filename);
            $this->info("Membaca {$filename} (Line: {$lineCode})...");

            $reader = IOFactory::createReaderForFile($file);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($file);

            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $blocks = $this->parseSheet($sheet);
                foreach ($blocks as $block) {
                    if ($block['items'] === []) {
                        continue;
                    }

                    $machine = $this->upsertMachine($lineCode, $block['name'], $block['id_mesin']);
                    if ($machine->wasRecentlyCreated) {
                        $machinesCreated++;
                    } else {
                        $machinesUpdated++;
                    }

                    $grouped = [];
                    foreach ($block['items'] as $item) {
                        $grouped[$item['frequency']][] = $item;
                    }

                    foreach ($grouped as $freq => $items) {
                        $freqDays = $items[0]['frequency_days'];
                        $checklist = array_map(
                            fn (array $it): string => "{$it['item']} | Metode: {$it['metode']} | Standar: {$it['standar']} | Input: {$it['input_type']}",
                            $items
                        );

                        MaintenancePmPlan::updateOrCreate(
                            [
                                'maintenance_machine_id' => $machine->id,
                                'name' => Str::limit("Checksheet {$freq} - {$machine->name}", 150, ''),
                            ],
                            [
                                'frequency' => $freq,
                                'frequency_days' => $freqDays,
                                'checklist' => $checklist,
                                'pic_name' => $picName,
                                'estimated_hours' => match ($freq) {
                                    'Harian' => 0.5,
                                    'Mingguan' => 1.0,
                                    '2 Mingguan' => 1.5,
                                    'Bulanan' => 2.0,
                                    default => 2.0,
                                },
                                'notes' => "Imported from {$filename} [{$sheet->getTitle()}]",
                                'is_active' => true,
                            ]
                        );
                        $plansSynced++;
                        $totalItems += count($checklist);
                    }
                }
            }

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }

        $this->newLine();
        $this->info("Selesai! Mesin baru: {$machinesCreated}, Mesin diperbarui: {$machinesUpdated}, Rencana PM disinkronkan: {$plansSynced}, Total item check: {$totalItems}.");

        return self::SUCCESS;
    }

    private function detectLineCode(string $filename): string
    {
        $upper = strtoupper($filename);

        return match (true) {
            str_contains($upper, 'PZ6') => 'PZ6',
            str_contains($upper, 'PZI') => 'PZIR',
            str_contains($upper, 'PN1') => 'PN1',
            str_contains($upper, 'PBR') => 'PBR',
            str_contains($upper, 'PHC') => 'PHC',
            str_contains($upper, 'PEN') => 'PEN',
            str_contains($upper, 'GENERAL') => 'GENERAL',
            default => 'GENERAL',
        };
    }

    /**
     * @return array<int, array{name: string, id_mesin: string, items: array<int, array<string, mixed>>}>
     */
    private function parseSheet(Worksheet $sheet): array
    {
        $maxRow = $sheet->getHighestRow();
        $cols = $this->detectColumns($sheet, min(15, $maxRow));
        if ($cols === null) {
            return [];
        }

        $blocks = [];
        $current = null;
        $currentSection = '';
        $lastMetode = '';
        $lastStandar = '';
        $lastFrek = '';

        for ($r = $cols['header_row'] + 1; $r <= $maxRow; $r++) {
            $no = $this->cellText($sheet, $cols['no'], $r);
            $namaMesin = $this->cellText($sheet, $cols['name'], $r);
            $idMesin = $this->cellText($sheet, $cols['id'], $r);
            $item = $this->cellText($sheet, $cols['item'], $r);
            $metode = $this->cellText($sheet, $cols['metode'], $r);
            $standar = $this->cellText($sheet, $cols['standar'], $r);
            $frek = $this->cellText($sheet, $cols['frek'], $r);

            $noLower = strtolower($no);
            if (preg_match('/^(jugd?ment|jugement|teknisi|senior\s*teknisi|catatan|\*\s*catatan)/i', $noLower)) {
                $currentSection = '';
                continue;
            }
            if (preg_match('/^(no|nama\s*mesin)$/i', $namaMesin) || preg_match('/^(id\s*mesin|no\.?\s*mesin|mesin)$/i', $idMesin)) {
                continue;
            }

            if ($namaMesin !== '' || ($idMesin !== '' && ! preg_match('/^mesin$/i', $idMesin))) {
                if ($current !== null && $current['items'] !== []) {
                    $blocks[] = $current;
                }
                $current = [
                    'name' => $namaMesin !== '' ? $namaMesin : ($current['name'] ?? $sheet->getTitle()),
                    'id_mesin' => $this->cleanMachineId($idMesin),
                    'items' => [],
                ];
                $currentSection = '';
                $lastMetode = '';
                $lastStandar = '';
                $lastFrek = '';
            }

            if ($current === null || $item === '') {
                continue;
            }

            // Section header row (no number, no metode/standar/frek)
            if ($no === '' && $metode === '' && $standar === '' && $frek === '') {
                $currentSection = $item;
                $lastMetode = '';
                $lastStandar = '';
                $lastFrek = '';
                continue;
            }

            // Carry forward merged cells within the same sub-group (e.g. R / S / T)
            if ($metode !== '') {
                $lastMetode = $metode;
            } elseif ($lastMetode !== '' && ($no !== '' || strlen($item) <= 3)) {
                $metode = $lastMetode;
            }

            if ($standar !== '') {
                $lastStandar = $standar;
            } elseif ($lastStandar !== '' && ($no !== '' || strlen($item) <= 3)) {
                $standar = $lastStandar;
            }

            if ($frek !== '') {
                $lastFrek = $frek;
            } elseif ($lastFrek !== '' && ($no !== '' || strlen($item) <= 3)) {
                $frek = $lastFrek;
            }

            [$freqName, $freqDays] = $this->mapFrequency($frek);
            $fullItem = $currentSection !== '' ? "{$currentSection}: {$item}" : $item;
            $inputType = $this->detectInputType($standar, $metode);

            $current['items'][] = [
                'item' => $fullItem,
                'metode' => $metode !== '' ? $metode : '-',
                'standar' => $standar !== '' ? $standar : '-',
                'frequency' => $freqName,
                'frequency_days' => $freqDays,
                'input_type' => $inputType,
            ];
        }

        if ($current !== null && $current['items'] !== []) {
            $blocks[] = $current;
        }

        return $blocks;
    }

    /**
     * @return array{header_row: int, no: int, name: int, id: int, item: int, metode: int, standar: int, frek: int}|null
     */
    private function detectColumns(Worksheet $sheet, int $scanRows): ?array
    {
        for ($r = 1; $r <= $scanRows; $r++) {
            $cols = ['header_row' => $r, 'no' => 1, 'name' => 2, 'id' => 4, 'item' => 6, 'metode' => 11, 'standar' => 15, 'frek' => 20];
            $foundItem = false;

            for ($c = 1; $c <= 25; $c++) {
                $v = strtolower($this->cellText($sheet, $c, $r));
                if ($v === '') {
                    continue;
                }
                if ($v === 'no') {
                    $cols['no'] = $c;
                } elseif (str_contains($v, 'nama mesin')) {
                    $cols['name'] = $c;
                } elseif ($v === 'id' || str_contains($v, 'id mesin') || str_contains($v, 'no. mesin')) {
                    $cols['id'] = $c;
                } elseif (str_contains($v, 'item che')) {
                    $cols['item'] = $c;
                    $foundItem = true;
                } elseif (str_contains($v, 'metode')) {
                    $cols['metode'] = $c;
                } elseif (str_contains($v, 'standar')) {
                    $cols['standar'] = $c;
                } elseif (str_starts_with($v, 'frek')) {
                    $cols['frek'] = $c;
                }
            }

            if ($foundItem) {
                return $cols;
            }
        }

        return null;
    }

    private function cellText(Worksheet $sheet, int $col, int $row): string
    {
        $val = $sheet->getCell([$col, $row])->getValue();
        $text = trim((string) $val);

        return preg_replace('/\s+/', ' ', $text) ?? '';
    }

    private function cleanMachineId(string $raw): string
    {
        $cleaned = trim($raw, " \t\n\r\0\x0B()");

        return preg_replace('/\s+/', ' ', $cleaned) ?? '';
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function mapFrequency(string $raw): array
    {
        $v = strtolower(trim($raw));

        return match (true) {
            str_contains($v, 'hari') || str_contains($v, 'shift') || str_contains($v, 'jam') => ['Harian', 1],
            (bool) preg_match('/\b2\s*(mgg|ming)/i', $v) => ['2 Mingguan', 14],
            str_contains($v, 'mgg') || str_contains($v, 'ming') => ['Mingguan', 7],
            (bool) preg_match('/\b(3|6)\s*(bln|bulan)/i', $v) || str_contains($v, 'triwulan') => ['Triwulan', 90],
            str_contains($v, 'thn') || str_contains($v, 'tahun') => ['Tahunan', 365],
            default => ['Bulanan', 30],
        };
    }

    private function detectInputType(string $standar, string $metode): string
    {
        $combined = $standar.' '.$metode;
        if (preg_match('/(\d+\s*[-–]\s*\d+|max\.?\s*\d+|min\.?\s*\d+|±|°\s*c|˚\s*c|\d+\s*[avw]\b|tang\s*ampere)/i', $combined)) {
            return 'Angka';
        }

        return 'OK/NG';
    }

    private function upsertMachine(string $lineCode, string $name, string $idMesin): MaintenanceMachine
    {
        $cleanName = Str::limit(trim($name), 150, '');
        $code = $idMesin !== '' && str_starts_with(strtoupper($idMesin), 'EPD/')
            ? Str::limit(strtoupper($idMesin), 40, '')
            : Str::limit($lineCode.'-'.($idMesin !== '' ? strtoupper($idMesin) : Str::slug($cleanName)), 40, '');

        $existing = MaintenanceMachine::where('code', $code)->first();
        if (! $existing && $idMesin !== '') {
            $existing = MaintenanceMachine::where('line_code', $lineCode)
                ->where('serial_number', $idMesin)
                ->first();
        }
        if (! $existing) {
            $existing = MaintenanceMachine::where('line_code', $lineCode)
                ->whereRaw('LOWER(name) = ?', [strtolower($cleanName)])
                ->first();
        }

        if ($existing) {
            $existing->update([
                'name' => $cleanName,
                'serial_number' => $idMesin !== '' ? Str::limit($idMesin, 100, '') : $existing->serial_number,
                'is_active' => true,
            ]);

            return $existing;
        }

        return MaintenanceMachine::create([
            'code' => $code,
            'line_code' => $lineCode,
            'name' => $cleanName,
            'category' => 'Produksi',
            'serial_number' => $idMesin !== '' ? Str::limit($idMesin, 100, '') : null,
            'is_active' => true,
        ]);
    }
}
