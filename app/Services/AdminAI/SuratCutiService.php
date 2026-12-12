<?php

namespace App\Services\AdminAI;

use App\Enums\Role;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Membuat Surat Permohonan Cuti yang benar-benar terisi dari data karyawan.
 *
 * Alur:
 * 1. Kenali nama karyawan dari kalimat perintah (mis. "buat cuti Sudadi 5 hari kedepan").
 * 2. Parse durasi & tanggal (hari kerja, Sabtu/Minggu dilewati).
 * 3. Render surat resmi ke PDF (dompdf) + simpan HTML sebagai arsip.
 */
class SuratCutiService
{
    private const BULAN = [
        'januari' => 1, 'jan' => 1,
        'februari' => 2, 'feb' => 2, 'pebruari' => 2,
        'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'agu' => 8, 'agt' => 8, 'ags' => 8,
        'september' => 9, 'sep' => 9, 'sept' => 9,
        'oktober' => 10, 'okt' => 10,
        'november' => 11, 'nov' => 11,
        'desember' => 12, 'des' => 12, 'dec' => 12,
    ];

    private const BULAN_NAMA = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const ROMAWI = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
        7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];

    /** Kata yang tidak boleh dianggap nama karyawan. */
    private const KATA_UMUM = [
        'admin', 'administrator', 'sistem', 'manager', 'manajer', 'staff', 'staf',
        'supervisor', 'spv', 'leader', 'operator', 'direktur', 'user', 'karyawan',
        'semua', 'divisi', 'produksi', 'administrasi', 'maintenance', 'marketing',
        'cuti', 'surat', 'hari', 'kerja', 'untuk', 'buat', 'buatkan', 'perintahkan',
    ];

    /**
     * @return array{ok:bool,reason?:string,message?:string,filename?:string,url?:string,path?:string,data?:array}
     */
    public function generate(string $message, ?User $user = null, ?Carbon $today = null): array
    {
        $today = $today ?: Carbon::now('Asia/Jakarta')->startOfDay();

        $employee = $this->resolveEmployee($message, $user);
        if ($employee === null) {
            return [
                'ok' => false,
                'reason' => 'employee_not_found',
                'message' => 'Nama karyawan tidak dikenali. Sebutkan nama lengkap, misalnya "buat cuti Sudadi 5 hari kedepan".',
            ];
        }

        $range = $this->parseRange($message, $today);
        if ($range === null) {
            return [
                'ok' => false,
                'reason' => 'date_not_found',
                'message' => 'Durasi/tanggal cuti belum jelas. Contoh: "buat cuti Sudadi 5 hari kedepan" atau "buat cuti Sudadi mulai 15 Desember 2026 selama 3 hari".',
                'employee' => $employee,
            ];
        }

        $jenisCuti = $this->detectJenisCuti($message);
        $divisi = $employee['divisi'];
        $divisiKode = $employee['divisi_kode'] ?: 'PRD';

        $nomor = $this->nextNomor($range['mulai']->year, $range['mulai']->month, $divisiKode);
        $tanggalSurat = $today->copy();

        $data = [
            'nomor' => $nomor,
            'tanggalSurat' => $this->tanggalIndonesia($tanggalSurat),
            'nama' => $employee['nama'],
            'nik' => $employee['nik'],
            'jabatan' => $employee['jabatan'],
            'divisi' => $divisi,
            'jenisCuti' => $jenisCuti,
            'alasan' => $this->detectAlasan($message, $jenisCuti),
            'mulai' => $range['mulai'],
            'selesai' => $range['selesai'],
            'mulaiLabel' => $this->tanggalIndonesia($range['mulai']),
            'selesaiLabel' => $this->tanggalIndonesia($range['selesai']),
            'jumlahHari' => $range['hari'],
            'penanggungJawab' => '……………………………………',
            'atasan' => 'Direktur',
            'kadivHrd' => 'Kepala Divisi HRD & GA',
            'logo' => $this->logoDataUri(),
            'dibuatPada' => Carbon::now('Asia/Jakarta')->format('d/m/Y H:i'),
        ];

        $direktur = User::query()
            ->where('role', Role::Management->value)
            ->where('job_title', 'like', 'Direktur%')
            ->first();
        $kadivHrd = User::query()
            ->where('role', Role::DivisionHead->value)
            ->where('division_id', 5)
            ->first();

        $data['namaDirektur'] = $direktur
            ? $this->displayName($direktur->name)
            : '................................';
        $data['namaKadivHrd'] = $kadivHrd
            ? $this->displayName($kadivHrd->name)
            : '................................';

        try {
            $html = view('admin-ai.surat-cuti-pdf', $data)->render();

            $pdf = Pdf::loadHTML($html)
                ->setPaper('a4', 'portrait')
                ->setOptions([
                    'isRemoteEnabled' => true,
                    'defaultFont' => 'DejaVu Sans',
                    'mediaType' => 'print',
                ]);

            $slug = preg_replace('/[^A-Za-z0-9]+/', '_', $data['nama']);
            $slug = trim($slug, '_') ?: 'karyawan';
            $nikFile = preg_replace('/\D+/', '', (string) $data['nik']) ?: 'NONIK';
            $filename = 'Surat_Cuti_' . strtoupper($slug)
                . '_' . $nikFile
                . '_' . $range['mulai']->format('Y-m-d')
                . '.pdf';

            Storage::disk('local')->makeDirectory('surat');
            Storage::disk('local')->put('surat/' . $filename, $pdf->output());
            Storage::disk('local')->put(
                'surat/' . preg_replace('/\.pdf$/', '.html', $filename),
                $html
            );

            return [
                'ok' => true,
                'filename' => $filename,
                'url' => route('admin-ai.surat.download', ['file' => $filename]),
                'path' => Storage::disk('local')->path('surat/' . $filename),
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'reason' => 'render_failed',
                'message' => 'Gagal membuat PDF: ' . $e->getMessage(),
                'data' => $data,
            ];
        }
    }

    /**
     * Cari karyawan aktif yang namanya disebut dalam kalimat.
     */
    private function resolveEmployee(string $message, ?User $user = null): ?array
    {
        $needle = ' ' . mb_strtolower($message) . ' ';

        $best = null;
        $bestScore = 0;

        $users = User::query()
            ->where('is_active', true)
            ->get(['id', 'name', 'email', 'role', 'job_title', 'division_id', 'department_id']);

        foreach ($users as $u) {
            $nama = $this->displayName($u->name);
            $lower = mb_strtolower($nama);

            if (mb_strlen($lower) < 3 || in_array($lower, self::KATA_UMUM, true)) {
                continue;
            }

            $cocokPenuh = str_contains($needle, ' ' . $lower . ' ')
                || str_contains($needle, ' ' . $lower . ',')
                || str_contains($needle, ' ' . $lower . '.');

            $tokenPertama = explode(' ', $lower)[0];
            $cocokToken = mb_strlen($tokenPertama) >= 4
                && !in_array($tokenPertama, self::KATA_UMUM, true)
                && str_contains($needle, ' ' . $tokenPertama . ' ');

            if (!$cocokPenuh && !$cocokToken) {
                continue;
            }

            $score = $cocokPenuh ? 50 : 20;
            $score += min(mb_strlen($lower), 20);

            $role = $u->role instanceof Role ? $u->role->value : (string) $u->role;
            if ($role === Role::DivisionHead->value) {
                $score += 10;
            }

            if ($this->extractNik($u) !== '') {
                $score += 5;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $u;
            }
        }

        if ($best === null) {
            if ($user !== null) {
                $best = $user;
            } else {
                return null;
            }
        }

        $nama = $this->displayName($best->name);
        $nik = $this->extractNik($best);

        // Bila record terpilih tidak punya NIK, cari record lain dengan nama sama.
        if ($nik === '') {
            foreach ($users as $u) {
                if (strcasecmp($this->displayName($u->name), $nama) === 0 && $this->extractNik($u) !== '') {
                    $nik = $this->extractNik($u);
                    break;
                }
            }
        }

        $divisi = null;
        if ($best->division_id) {
            $divisi = DB::table('divisions')->where('id', $best->division_id)->first();
        }

        $namaDivisi = $divisi->name ?? ($best->department_label ?: 'Umum');
        $kodeDivisi = $divisi->code ?? '';
        $jabatan = $best->job_title ?: 'Karyawan';

        // Bila yang bersangkutan adalah kepala divisi menurut master divisi,
        // gunakan jabatan struktural yang benar.
        if ($divisi && !empty($divisi->head_name) && strcasecmp(trim($divisi->head_name), $nama) === 0) {
            $jabatan = 'Kepala ' . $divisi->name;
        }

        return [
            'user' => $best,
            'nama' => $nama,
            'nik' => $nik !== '' ? $nik : '—',
            'jabatan' => $jabatan,
            'divisi' => $namaDivisi,
            'divisi_kode' => $kodeDivisi,
        ];
    }

    /**
     * @return array{mulai:Carbon,selesai:Carbon,hari:int}|null
     */
    private function parseRange(string $message, Carbon $today): ?array
    {
        $m = mb_strtolower($message);
        $bulan = implode('|', array_keys(self::BULAN));
        $start = null;
        $end = null;
        $hari = null;

        // 1) Rentang eksplisit: "14 Desember 2026 sampai 18 Desember 2026"
        $polaRentang = '/(\d{1,2})\s*(' . $bulan . ')\s*(\d{4})?\s*(?:s\s*\/\s*d|sampai|s\.d|hingga|sampai dengan|–|—|-)\s*(\d{1,2})\s*(' . $bulan . ')\s*(\d{4})?/i';
        if (preg_match($polaRentang, $m, $mm)) {
            $tahunMulai = !empty($mm[3]) ? (int) $mm[3] : $today->year;
            $tahunSelesai = !empty($mm[6]) ? (int) $mm[6] : $tahunMulai;
            $start = $this->makeDate((int) $mm[1], $mm[2], $tahunMulai);
            $end = $this->makeDate((int) $mm[4], $mm[5], $tahunSelesai);
        }

        // 2) Tanggal mulai eksplisit: "mulai 15 Desember 2026"
        if ($start === null) {
            $polaMulai = '/(?:mulai|dari|tanggal|tgl)\s*(\d{1,2})\s*(' . $bulan . ')\s*(\d{4})?/i';
            if (preg_match($polaMulai, $m, $mm)) {
                $tahun = !empty($mm[3]) ? (int) $mm[3] : $today->year;
                $start = $this->makeDate((int) $mm[1], $mm[2], $tahun);
            }
        }

        // 3) Durasi: "5 hari", "selama 3 hari kerja"
        if (preg_match('/(\d{1,2})\s*hari/i', $m, $mm)) {
            $hari = max(1, (int) $mm[1]);
        }

        // 4) Kata kunci waktu relatif
        if ($start === null) {
            if (str_contains($m, 'besok')) {
                $start = $today->copy()->addDay();
            } elseif (str_contains($m, 'minggu depan')) {
                $start = $today->copy()->startOfWeek()->addWeek();
            } elseif (str_contains($m, 'kedepan') || str_contains($m, 'ke depan')
                || str_contains($m, 'dari sekarang') || str_contains($m, 'mulai sekarang')) {
                $start = $today->copy()->addDay();
            }
        }

        if ($start === null && $end === null) {
            return null;
        }

        if ($start === null) {
            $start = $today->copy()->addDay();
        }

        $start = $this->nextWeekday($start->copy()->startOfDay());

        if ($end !== null) {
            $end = $end->copy()->startOfDay();
            if ($end->lt($start)) {
                return null;
            }
            $hari = $this->countWorkingDays($start, $end);
        } else {
            if ($hari === null) {
                return null;
            }
            $end = $this->addWorkingDays($start, $hari);
        }

        return [
            'mulai' => $start,
            'selesai' => $end,
            'hari' => max(1, (int) $hari),
        ];
    }

    private function makeDate(int $day, string $bulan, int $tahun): Carbon
    {
        $bulan = mb_strtolower(trim($bulan));
        $angkaBulan = self::BULAN[$bulan] ?? 1;

        return Carbon::createFromDate($tahun, $angkaBulan, max(1, $day))->startOfDay();
    }

    private function nextWeekday(Carbon $date): Carbon
    {
        while (in_array($date->dayOfWeekIso, [6, 7], true)) {
            $date->addDay();
        }

        return $date;
    }

    private function addWorkingDays(Carbon $start, int $hari): Carbon
    {
        $date = $start->copy();
        $dihitung = 1;

        while ($dihitung < $hari) {
            $date->addDay();
            if (!in_array($date->dayOfWeekIso, [6, 7], true)) {
                $dihitung++;
            }
        }

        return $date;
    }

    private function countWorkingDays(Carbon $start, Carbon $end): int
    {
        $date = $start->copy();
        $jumlah = 0;

        while ($date->lte($end)) {
            if (!in_array($date->dayOfWeekIso, [6, 7], true)) {
                $jumlah++;
            }
            $date->addDay();
        }

        return max(1, $jumlah);
    }

    private function detectJenisCuti(string $message): string
    {
        $m = mb_strtolower($message);

        foreach ([
            'sakit' => 'Sakit',
            'melahirkan' => 'Melahirkan',
            'menikah' => 'Menikah',
            'duka' => 'Duka',
            'bersama' => 'Cuti Bersama',
            'penting' => 'Keperluan Penting',
        ] as $kata => $label) {
            if (str_contains($m, $kata)) {
                return $label;
            }
        }

        return 'Tahunan';
    }

    private function detectAlasan(string $message, string $jenisCuti): string
    {
        $m = mb_strtolower($message);

        if (preg_match('/(?:alasan|karena|keperluan)\s*[:\-]?\s*([a-z0-9 ,\.]{3,100})/i', $m, $mm)) {
            return ucfirst(trim($mm[1]));
        }

        return match ($jenisCuti) {
            'Sakit' => 'Kondisi kesehatan yang memerlukan istirahat',
            'Melahirkan' => 'Persalinan dan masa pemulihan',
            'Menikah' => 'Pelaksanaan pernikahan',
            'Duka' => 'Keperluan keluarga (duka)',
            'Cuti Bersama' => 'Cuti bersama sesuai kalender perusahaan',
            default => 'Keperluan keluarga yang mendesak',
        };
    }

    private function displayName(string $name): string
    {
        return trim(preg_replace('/\s*\(\d+\)\s*/', ' ', $name));
    }

    private function extractNik(User $user): string
    {
        if (preg_match('/\((\d{2,})\)/', (string) $user->name, $mm)) {
            return $mm[1];
        }

        if (preg_match('/emp(\d+)@/i', (string) $user->email, $mm)) {
            return $mm[1];
        }

        return '';
    }

    private function tanggalIndonesia(Carbon $date): string
    {
        return $date->day . ' ' . self::BULAN_NAMA[(int) $date->month] . ' ' . $date->year;
    }

    private function nextNomor(int $tahun, int $bulan, string $kodeDivisi): string
    {
        $dir = Storage::disk('local')->path('surat');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $file = $dir . DIRECTORY_SEPARATOR . 'sequence.json';

        $urutan = [];
        if (is_file($file)) {
            $urutan = json_decode((string) file_get_contents($file), true) ?: [];
        }

        $kunci = $tahun . '-' . $bulan . '-' . $kodeDivisi;
        $urutan[$kunci] = (int) ($urutan[$kunci] ?? 0) + 1;

        file_put_contents($file, json_encode($urutan, JSON_PRETTY_PRINT));

        return sprintf(
            '%03d/CUTI/%s/%s/%d',
            $urutan[$kunci],
            strtoupper($kodeDivisi),
            self::ROMAWI[$bulan] ?? (string) $bulan,
            $tahun
        );
    }

    private function logoDataUri(): string
    {
        $path = public_path('images/epindo-logo.png');
        if (!is_file($path)) {
            return '';
        }

        return 'data:image/png;base64,' . base64_encode((string) file_get_contents($path));
    }
}
