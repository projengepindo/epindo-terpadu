<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Division;
use App\Models\OpacPlan;

/**
 * Memfilter teks POLICY / CURRENT CONDITION / CHALLENGE OPAC yang tersusun
 * per blok "[NAMA BAGIAN]" agar hanya menampilkan bagian milik
 * departemen / divisi yang sedang dipilih.
 */
class OpacPolicyFilter
{
    /** Kode departemen => judul blok pada teks policy (tanpa kurung siku). */
    private const DEPT_SECTION_MAP = [
        'PZ6' => 'PRODUKSI',
        'PZIR' => 'PRODUKSI',
        'PN1' => 'PRODUKSI',
        'PBR' => 'PRODUKSI',
        'PHC' => 'PRODUKSI',
        'PEN' => 'PRODUKSI',
        'PRD' => 'PRODUKSI',
        'ENG' => 'ENGINEERING (IT, JIG, PROSES)',
        'IT' => 'ENGINEERING (IT, JIG, PROSES)',
        'QA' => 'QUALITY',
        'PUR' => 'PURCHASING',
        'FIN' => 'FINANCE & ACCOUNTING',
        'HRD' => 'HRD & GA',
        'SHE' => 'EHS',
        'MNT' => 'MAINTENANCE',
        'IFD' => 'INCOMING - FG & DELIVERY',
        'MKT' => 'MARKETING',
        'CSO' => 'CSO',
    ];

    /**
     * @return array{policy: ?string, condition: ?string, challenge: ?string, sections: array<int,string>}
     */
    public static function forScope(?OpacPlan $plan, ?Division $division, ?Department $department): array
    {
        $sections = self::sectionsFor($division, $department);

        return [
            'policy' => self::filter($plan?->policy_text, $sections),
            'condition' => self::filter($plan?->current_condition_text, $sections),
            'challenge' => self::filter($plan?->challenge_text, $sections),
            'sections' => $sections,
        ];
    }

    /** @return array<int,string> daftar judul blok; kosong = tampilkan semua (Seluruh Perusahaan). */
    public static function sectionsFor(?Division $division, ?Department $department): array
    {
        $codes = [];
        if ($department) {
            $codes[] = strtoupper((string) $department->code);
        } elseif ($division) {
            $codes = Department::where('division_id', $division->id)->pluck('code')
                ->map(fn ($c) => strtoupper((string) $c))->all();
        }

        $sections = [];
        foreach ($codes as $code) {
            if (isset(self::DEPT_SECTION_MAP[$code])) {
                $sections[] = self::DEPT_SECTION_MAP[$code];
            }
        }

        return array_values(array_unique($sections));
    }

    /**
     * Ambil hanya blok yang sesuai. Jika teks tidak memakai format blok
     * "[...]" atau scope tidak dikenali, teks asli dikembalikan apa adanya.
     */
    public static function filter(?string $text, array $sections): ?string
    {
        if ($text === null || trim($text) === '' || empty($sections)) {
            return $text;
        }

        $text = str_replace("\r\n", "\n", $text);
        $parts = preg_split('/^\s*\[([^\]\n]+)\]\s*$/m', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts) || count($parts) < 3) {
            return $text; // tidak ada blok bagian
        }

        $wanted = array_map(fn ($s) => self::norm($s), $sections);
        $out = [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $title = trim($parts[$i]);
            $body = trim($parts[$i + 1] ?? '');
            if (in_array(self::norm($title), $wanted, true) && $body !== '') {
                $out[] = count($wanted) > 1 ? "[{$title}]\n{$body}" : $body;
            }
        }

        return empty($out) ? $text : implode("\n\n", $out);
    }

    private static function norm(string $s): string
    {
        return preg_replace('/\s+/', ' ', strtoupper(trim($s)));
    }
}
