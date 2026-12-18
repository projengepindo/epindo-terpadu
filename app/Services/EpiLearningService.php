<?php

namespace App\Services;

use App\Models\User;
use App\Support\MasterReplica;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola pembelajaran berkelanjutan EPI Chat dari interaksi user:
 * - Pengetahuan baru yang diajarkan user ("ingat bahwa...", "pelajari...")
 * - Pelafalan istilah bahasa Inggris yang diajarkan user ("baca X sebagai Y")
 * - Memori konteks percakapan (follow-up pertanyaan sebelumnya) & feedback user
 */
class EpiLearningService
{
    private const PRONUNCIATION_CACHE_KEY = 'epi_learned_pronunciations_v1';

    public function teachKnowledge(string $triggerPhrase, string $answerText, ?User $user = null, ?string $speechText = null): int
    {
        $trigger = mb_strtolower(trim($triggerPhrase));
        $existing = DB::table('epi_learned_knowledge')
            ->where('kind', 'knowledge')
            ->where('trigger_phrase', $trigger)
            ->first();

        if ($existing) {
            DB::table('epi_learned_knowledge')->where('id', $existing->id)->update([
                'answer_text' => trim($answerText),
                'speech_text' => $speechText ? trim($speechText) : null,
                'learned_from_user_id' => $user?->id,
                'learned_from_name' => $user?->name,
                'updated_at' => now(),
            ]);

            return (int) $existing->id;
        }

        return (int) DB::table('epi_learned_knowledge')->insertGetId([
            'kind' => 'knowledge',
            'trigger_phrase' => $trigger,
            'answer_text' => trim($answerText),
            'speech_text' => $speechText ? trim($speechText) : null,
            'learned_from_user_id' => $user?->id,
            'learned_from_name' => $user?->name,
            'usage_count' => 0,
            'positive_votes' => 0,
            'negative_votes' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function teachPronunciation(string $englishWord, string $phonetic, ?User $user = null): int
    {
        $word = mb_strtolower(trim($englishWord));
        $phoneticClean = trim($phonetic);

        $existing = DB::table('epi_learned_knowledge')
            ->where('kind', 'pronunciation')
            ->where('trigger_phrase', $word)
            ->first();

        if ($existing) {
            DB::table('epi_learned_knowledge')->where('id', $existing->id)->update([
                'answer_text' => $phoneticClean,
                'learned_from_user_id' => $user?->id,
                'learned_from_name' => $user?->name,
                'updated_at' => now(),
            ]);
            $id = (int) $existing->id;
        } else {
            $id = (int) DB::table('epi_learned_knowledge')->insertGetId([
                'kind' => 'pronunciation',
                'trigger_phrase' => $word,
                'answer_text' => $phoneticClean,
                'learned_from_user_id' => $user?->id,
                'learned_from_name' => $user?->name,
                'usage_count' => 0,
                'positive_votes' => 0,
                'negative_votes' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Cache::forget(self::PRONUNCIATION_CACHE_KEY);

        return $id;
    }

    /**
     * @return array<string, string> [lowercase_word => phonetic]
     */
    public function pronunciations(): array
    {
        return Cache::remember(self::PRONUNCIATION_CACHE_KEY, 120, function () {
            try {
                return DB::table('epi_learned_knowledge')
                    ->where('kind', 'pronunciation')
                    ->orderByRaw('LENGTH(trigger_phrase) DESC')
                    ->pluck('answer_text', 'trigger_phrase')
                    ->all();
            } catch (\Throwable) {
                return [];
            }
        });
    }

    public function findKnowledge(string $question): ?object
    {
        try {
            $qLower = mb_strtolower(trim($question));
            $clean = trim((string) preg_replace('/^(apa itu|siapa itu|jelaskan|arti|artinya|maksud|pengertian|tentang)\s+/iu', '', $qLower));
            $clean = trim($clean, " ?!.,\"'");

            $rows = DB::table('epi_learned_knowledge')
                ->where('kind', 'knowledge')
                ->orderByDesc('positive_votes')
                ->orderByDesc('usage_count')
                ->get();

            $best = null;
            $bestScore = 0;

            foreach ($rows as $row) {
                $phrase = mb_strtolower((string) $row->trigger_phrase);
                if ($phrase === '') {
                    continue;
                }
                $score = 0;
                if ($clean === $phrase) {
                    $score = 100;
                } elseif (str_contains($qLower, $phrase)) {
                    $score = 60 + mb_strlen($phrase);
                } else {
                    $words = array_filter(preg_split('/\s+/u', $phrase) ?: [], fn ($w) => mb_strlen($w) >= 3);
                    $hits = 0;
                    foreach ($words as $w) {
                        if (str_contains($qLower, $w)) {
                            $hits++;
                        }
                    }
                    if ($words !== [] && $hits === count($words)) {
                        $score = 40 + $hits * 5;
                    }
                }

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $row;
                }
            }

            if ($best !== null) {
                DB::table('epi_learned_knowledge')->where('id', $best->id)->increment('usage_count');
            }

            return $best;
        } catch (\Throwable) {
            return null;
        }
    }

    public function logInteraction(
        ?User $user,
        string $userName,
        string $question,
        string $intent,
        ?string $line,
        ?int $month,
        string $reply
    ): int {
        try {
            return (int) DB::table('epi_interaction_logs')->insertGetId([
                'user_id' => $user?->id,
                'user_name' => $userName !== '' ? $userName : $user?->name,
                'question' => mb_substr($question, 0, 1000),
                'intent' => $intent,
                'detected_line' => $line,
                'detected_month' => $month,
                'reply_excerpt' => mb_substr(strip_tags($reply), 0, 500),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable) {
            return 0;
        }
    }

    public function lastContextForUser(?User $user): ?object
    {
        try {
            $q = DB::table('epi_interaction_logs')
                ->whereNotIn('intent', ['greeting', 'teach_knowledge', 'teach_pronunciation'])
                ->where('created_at', '>=', now()->subMinutes(20))
                ->orderByDesc('id');

            if ($user) {
                $q->where('user_id', $user->id);
            } else {
                $q->whereNull('user_id');
            }

            return $q->first();
        } catch (\Throwable) {
            return null;
        }
    }

    public function recordFeedback(int $interactionId, int $vote, ?string $correction = null, ?User $user = null): void
    {
        $row = DB::table('epi_interaction_logs')->where('id', $interactionId)->first();
        if ($row) {
            DB::table('epi_interaction_logs')->where('id', $interactionId)->update([
                'feedback' => $vote >= 0 ? 1 : -1,
                'updated_at' => now(),
            ]);

            if ($correction !== null && trim($correction) !== '') {
                $this->teachKnowledge((string) $row->question, trim($correction), $user);
            }
        }
    }

    public function stats(): array
    {
        try {
            return [
                'knowledge_count' => (int) DB::table('epi_learned_knowledge')->where('kind', 'knowledge')->count(),
                'pronunciation_count' => (int) DB::table('epi_learned_knowledge')->where('kind', 'pronunciation')->count(),
                'employee_count' => (int) DB::table('epi_learned_knowledge')->where('kind', 'employee')->count(),
                'interactions_count' => (int) DB::table('epi_interaction_logs')->count(),
            ];
        } catch (\Throwable) {
            return ['knowledge_count' => 0, 'pronunciation_count' => 0, 'employee_count' => 0, 'interactions_count' => 0];
        }
    }

    /**
     * Sinkronkan data karyawan dari project_epindo.karyawan_all ke memori EPI (`epi_learned_knowledge`)
     * tanpa `tgl_lahir` (dibatasi privasi), dan update otomatis jika ada perubahan atribut.
     *
     * @return array{inserted: int, updated: int, unchanged: int, total: int}
     */
    public function syncEmployeesFromMaster(bool $force = false): array
    {
        if (! $force && Cache::has('epi_emp_sync_recent')) {
            return ['inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'total' => (int) DB::table('epi_learned_knowledge')->where('kind', 'employee')->count()];
        }

        try {
            $rows = MasterReplica::connection()->table('karyawan_all')
                ->select([
                    'id', 'nik', 'nama', 'no_hp',
                    'alamat_ktp', 'rt_ktp', 'rw_ktp', 'kelurahan_ktp', 'kecamatan_ktp', 'kabupaten_ktp', 'provinsi_ktp',
                    'alamat_domisili', 'rt_domisili', 'rw_domisili', 'kelurahan_domisili', 'kecamatan_domisili', 'kabupaten_domisili', 'provinsi_domisili',
                    'waktu_bergabung', 'tgl_mulai_kontrak', 'tgl_berakhir_kontrak',
                    'pendidikan', 'jurusan', 'lane', 'sub_departemen', 'jabatan', 'divisi', 'status',
                    'status_pernikahan', 'jumlah_anak', 'posisi', 'asakai', 'keterangan',
                    'cuti_biasa', 'cuti_bersama', 'cuti_khusus', 'cuti_terpakai', 'cuti_total', 'cuti_sisa',
                    'no_bpjs_kesehatan', 'no_bpjs', 'posisi_tersedia',
                ])
                ->whereNotNull('nama')
                ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                ->get();
        } catch (\Throwable) {
            return ['inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'total' => 0];
        }

        $existing = DB::table('epi_learned_knowledge')
            ->where('kind', 'employee')
            ->get()
            ->keyBy('trigger_phrase');

        $inserted = 0;
        $updated = 0;
        $unchanged = 0;
        $seenKeys = [];

        foreach ($rows as $r) {
            $nama = trim((string) $r->nama);
            if ($nama === '') {
                continue;
            }
            $nik = trim((string) ($r->nik ?? ''));
            $key = mb_strtolower($nama).'|'.$nik;
            $seenKeys[$key] = true;

            $payload = [
                'nik' => $nik,
                'nama' => $nama,
                'jabatan' => trim((string) ($r->jabatan ?? '')),
                'posisi' => trim((string) ($r->posisi ?? '')),
                'divisi' => trim((string) ($r->divisi ?? '')),
                'sub_departemen' => trim((string) ($r->sub_departemen ?? '')),
                'lane' => trim((string) ($r->lane ?? '')),
                'status' => trim((string) ($r->status ?? '')),
                'waktu_bergabung' => (string) ($r->waktu_bergabung ?? ''),
                'tgl_mulai_kontrak' => (string) ($r->tgl_mulai_kontrak ?? ''),
                'tgl_berakhir_kontrak' => (string) ($r->tgl_berakhir_kontrak ?? ''),
                'pendidikan' => trim((string) ($r->pendidikan ?? '')),
                'jurusan' => trim((string) ($r->jurusan ?? '')),
                'status_pernikahan' => trim((string) ($r->status_pernikahan ?? '')),
                'jumlah_anak' => $r->jumlah_anak,
                'no_hp' => trim((string) ($r->no_hp ?? '')),
                'alamat_ktp' => trim(implode(', ', array_filter([
                    $r->alamat_ktp,
                    ($r->rt_ktp || $r->rw_ktp) ? "RT {$r->rt_ktp}/RW {$r->rw_ktp}" : null,
                    $r->kelurahan_ktp, $r->kecamatan_ktp, $r->kabupaten_ktp, $r->provinsi_ktp,
                ]))),
                'alamat_domisili' => trim(implode(', ', array_filter([
                    $r->alamat_domisili,
                    ($r->rt_domisili || $r->rw_domisili) ? "RT {$r->rt_domisili}/RW {$r->rw_domisili}" : null,
                    $r->kelurahan_domisili, $r->kecamatan_domisili, $r->kabupaten_domisili, $r->provinsi_domisili,
                ]))),
                'cuti_biasa' => $r->cuti_biasa,
                'cuti_bersama' => $r->cuti_bersama,
                'cuti_khusus' => $r->cuti_khusus,
                'cuti_terpakai' => $r->cuti_terpakai,
                'cuti_total' => $r->cuti_total,
                'cuti_sisa' => $r->cuti_sisa,
                'no_bpjs_kesehatan' => trim((string) ($r->no_bpjs_kesehatan ?? '')),
                'no_bpjs' => trim((string) ($r->no_bpjs ?? '')),
                'asakai' => trim((string) ($r->asakai ?? '')),
                'keterangan' => trim((string) ($r->keterangan ?? '')),
            ];

            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $summary = "{$nama} (NIK {$nik}) | {$payload['jabatan']} | {$payload['divisi']} {$payload['lane']} | Status: {$payload['status']}";

            $prev = $existing->get($key);
            if (! $prev) {
                DB::table('epi_learned_knowledge')->insert([
                    'kind' => 'employee',
                    'trigger_phrase' => $key,
                    'answer_text' => $summary,
                    'speech_text' => $json,
                    'usage_count' => 0,
                    'positive_votes' => 0,
                    'negative_votes' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $inserted++;
            } elseif ($prev->speech_text !== $json) {
                DB::table('epi_learned_knowledge')->where('id', $prev->id)->update([
                    'answer_text' => $summary,
                    'speech_text' => $json,
                    'updated_at' => now(),
                ]);
                $updated++;
            } else {
                $unchanged++;
            }
        }

        // Bersihkan karyawan yang sudah dihapus dari master
        foreach ($existing as $key => $row) {
            if (! isset($seenKeys[$key])) {
                DB::table('epi_learned_knowledge')->where('id', $row->id)->delete();
            }
        }

        Cache::put('epi_emp_sync_recent', true, now()->addMinutes(5));

        return [
            'inserted' => $inserted,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'total' => count($seenKeys),
        ];
    }

    /**
     * Cari karyawan di memori EPI berdasarkan nama atau NIK dalam pertanyaan user.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchEmployeesInMemory(string $question): array
    {
        $this->syncEmployeesFromMaster(false);

        $ql = mb_strtolower(trim($question));
        $rows = DB::table('epi_learned_knowledge')->where('kind', 'employee')->get();
        $matches = [];

        foreach ($rows as $row) {
            $data = json_decode((string) $row->speech_text, true);
            if (! is_array($data)) {
                continue;
            }
            $nama = mb_strtolower((string) ($data['nama'] ?? ''));
            $nik = mb_strtolower((string) ($data['nik'] ?? ''));
            if ($nama === '') {
                continue;
            }

            $score = 0;
            if ($nik !== '' && preg_match('/\b'.preg_quote($nik, '/').'\b/u', $ql)) {
                $score = 120;
            } elseif (preg_match('/\b'.preg_quote($nama, '/').'\b/u', $ql)) {
                $score = 100 + mb_strlen($nama);
            } else {
                $tokens = array_values(array_filter(preg_split('/\s+/u', $nama) ?: [], fn ($t) => mb_strlen($t) >= 3));
                $hit = 0;
                foreach ($tokens as $t) {
                    if (preg_match('/\b'.preg_quote($t, '/').'\b/u', $ql)) {
                        $hit++;
                    }
                }
                if ($hit >= 2 || (count($tokens) === 1 && $hit === 1)) {
                    $score = 60 + $hit * 15;
                } elseif ($hit === 1 && preg_match('/(karyawan|siapa|nik|jabatan|cuti|kontrak|alamat|hp|bpjs|npwp|rekening|pendidikan|jurusan|divisi|posisi|menikah|anak|tanggal lahir|tgl lahir|ultah|ulang tahun)/u', $ql)) {
                    $score = 40 + mb_strlen($tokens[0] ?? '');
                }
            }

            if ($score > 0) {
                $data['_score'] = $score;
                $matches[] = $data;
            }
        }

        usort($matches, fn ($a, $b) => $b['_score'] <=> $a['_score']);

        return array_slice($matches, 0, 5);
    }
}
