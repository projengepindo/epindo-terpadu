<?php

namespace App\Services;

use App\Models\MeetingAudit;
use App\Services\EngAi\Docs\DocumentTextExtractor;
use App\Services\EngAi\EngAiSettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Membaca file lampiran Minute of Meeting (PDF, DOCX, XLSX/XLS, CSV, TXT, gambar)
 * lalu menyusun draft field MoM agar dapat diperiksa & dikonfirmasi pembuat sebelum disimpan.
 */
class MomFileImportService
{
    public function __construct(
        private readonly DocumentTextExtractor $extractor,
    ) {}

    /**
     * Ekstrak teks dan parse draft MoM dari file lokal.
     *
     * @return array{
     *   draft: array<string, mixed>,
     *   raw_text: string,
     *   extractor: string,
     *   warnings: array<int, string>
     * }
     */
    public function extractDraft(string $absolutePath, string $originalName, string $type = 'meeting', ?string $defaultLeader = null): array
    {
        $warnings = [];
        $extractorUsed = 'unknown';
        $rawText = '';

        try {
            $res = $this->extractor->extract($absolutePath);
            $extractorUsed = (string) ($res['extractor'] ?? 'unknown');
            $warnings = array_values(array_filter((array) ($res['warnings'] ?? [])));

            $chunks = [];
            foreach ($res['pages'] ?? [] as $page) {
                $t = trim((string) ($page['text'] ?? ''));
                if ($t !== '') {
                    $chunks[] = $t;
                }
            }
            $rawText = trim(implode("\n\n", $chunks));
        } catch (Throwable $e) {
            $warnings[] = 'Teks file tidak dapat diekstrak otomatis ('.$e->getMessage().'). Anda tetap dapat melengkapi isi MoM secara manual dan file tetap terlampir.';
        }

        if ($rawText === '' && $warnings === []) {
            $warnings[] = 'Tidak ada teks terbaca dari file (kemungkinan file scan/gambar tanpa OCR). Silakan isi detail MoM di bawah lalu konfirmasi.';
        }

        $draft = $this->parseTextToDraft($rawText, $originalName, $type, $defaultLeader);

        // Gunakan AI (jika aktif & tersedia) untuk merapikan hasil OCR & memilah isi ke tiap field MoM
        $aiResult = $this->enhanceDraftWithAi($absolutePath, $rawText, $draft, $originalName);
        if ($aiResult['applied']) {
            $draft = $aiResult['draft'];
            $extractorUsed .= ' + '.$aiResult['via'];
        } elseif (! empty($aiResult['warning'])) {
            $warnings[] = $aiResult['warning'];
        }

        return [
            'draft' => $draft,
            'raw_text' => $rawText,
            'extractor' => $extractorUsed,
            'warnings' => $warnings,
        ];
    }

    /**
     * Memanfaatkan LLM aktif (Ollama / Groq / Gemini / DeepSeek) untuk membersihkan hasil OCR
     * dan memisahkan isi dokumen ke masing-masing kolom MoM (Judul, Tanggal, Customer, Agenda,
     * Ringkasan, Peserta Hadir, dan Daftar Tindak Lanjut/Action Items).
     *
     * @param  array<string, mixed>  $fallbackDraft
     * @return array{applied: bool, draft: array<string, mixed>, via: string, warning: string|null}
     */
    protected function enhanceDraftWithAi(string $absolutePath, string $rawText, array $fallbackDraft, string $originalName): array
    {
        if (app()->runningUnitTests()) {
            return ['applied' => false, 'draft' => $fallbackDraft, 'via' => '', 'warning' => null];
        }

        try {
            $rt = app(EngAiSettingsService::class)->active();
        } catch (Throwable) {
            return ['applied' => false, 'draft' => $fallbackDraft, 'via' => '', 'warning' => null];
        }

        if (empty($rt['api_key']) || empty($rt['base_url'])) {
            return ['applied' => false, 'draft' => $fallbackDraft, 'via' => '', 'warning' => null];
        }

        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        $isImage = in_array($ext, ['jpg', 'jpeg', 'png'], true);
        $supportsVision = $isImage && in_array($rt['preset'] ?? '', ['gemini'], true);

        if (! $supportsVision && trim($rawText) === '') {
            return ['applied' => false, 'draft' => $fallbackDraft, 'via' => '', 'warning' => null];
        }

        $systemPrompt = <<<'PROMPT'
Anda adalah asisten notulen PT EPINDO (perusahaan jasa electroplating).
Tugas Anda: baca teks/gambar Minute of Meeting (MoM) berikut, perbaiki typo OCR seperlunya tanpa mengarang fakta, lalu pilah isinya ke dalam JSON yang rapi sesuai struktur form MoM.

Balas HANYA dengan satu objek JSON valid (tanpa markdown ```json, tanpa penjelasan tambahan) dengan format persis:
{
  "type": "meeting atau meeting_customer (pilih meeting_customer jika rapat bersama customer)",
  "title": "Judul rapat singkat & jelas (maks 180 karakter)",
  "meeting_date": "YYYY-MM-DD (atau kosong jika tidak ada)",
  "start_time": "HH:MM (atau kosong)",
  "end_time": "HH:MM (atau kosong)",
  "location": "Lokasi rapat (atau kosong)",
  "auditor_or_leader": "Nama pimpinan rapat/notulen (atau kosong)",
  "customer_name": "Nama customer mis. PT TRC (atau kosong jika rapat internal)",
  "agenda": "Poin-poin agenda / ruang lingkup pembahasan yang rapi",
  "summary": "Ringkasan hasil pembahasan rapat yang rapi dan mudah dibaca (data angka/forecast/stok dirapikan)",
  "attendees": [
    {"name": "Nama Peserta", "jabatan": "Jabatan / Perusahaan / Bagian"}
  ],
  "items": [
    {
      "topic_or_clause": "Topik singkat tindak lanjut",
      "action_plan": "Uraian rencana tindak lanjut / note yang harus dilakukan",
      "pic_name": "Nama PIC / Bagian / Customer",
      "due_date": "YYYY-MM-DD (atau kosong jika tidak disebut)"
    }
  ]
}
Aturan penting:
- Pisahkan semua poin Note / Tindak Lanjut / Action Plan / Follow-up ke dalam array "items" (masing-masing 1 objek).
- Jangan masukkan pesan error teknis OCR ke dalam field manapun.
- Jika suatu field tidak tercantum di dokumen, isi string kosong "" atau array [].
PROMPT;

        $userContent = "Nama file: {$originalName}\n\nIsi teks hasil pembacaan file:\n".Str::limit($rawText, 6000, '...');

        if ($supportsVision && is_file($absolutePath) && filesize($absolutePath) <= 6 * 1024 * 1024) {
            $mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
            $b64 = base64_encode((string) file_get_contents($absolutePath));
            $messages = [
                ['role' => 'system', 'content' => $systemPrompt],
                [
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => "Baca foto/gambar Minute of Meeting ini (nama file: {$originalName}) dan ekstrak seluruh isinya ke JSON sesuai format. Abaikan typo OCR dan baca langsung tulisan di gambar."],
                        ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$b64}"]],
                    ],
                ],
            ];
            $viaLabel = 'AI Vision ('.$rt['chat_model'].')';
        } else {
            $messages = [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userContent],
            ];
            $viaLabel = 'AI Parser ('.$rt['chat_model'].')';
        }

        try {
            $response = Http::withToken((string) $rt['api_key'])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(min(60, max(20, (int) ($rt['timeout'] ?? 45))))
                ->post(rtrim((string) $rt['base_url'], '/').'/chat/completions', [
                    'model' => (string) $rt['chat_model'],
                    'messages' => $messages,
                    'temperature' => 0.1,
                    'max_tokens' => 1400,
                    'stream' => false,
                ]);

            if ($response->failed()) {
                return ['applied' => false, 'draft' => $fallbackDraft, 'via' => '', 'warning' => null];
            }

            $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
            $parsed = $this->decodeJsonObject($content);
            if (! is_array($parsed)) {
                return ['applied' => false, 'draft' => $fallbackDraft, 'via' => '', 'warning' => null];
            }

            $merged = $this->mergeAiParsedIntoDraft($fallbackDraft, $parsed);

            return ['applied' => true, 'draft' => $merged, 'via' => $viaLabel, 'warning' => null];
        } catch (Throwable $e) {
            Log::info('MomFileImportService AI parser dilewati: '.$e->getMessage());

            return ['applied' => false, 'draft' => $fallbackDraft, 'via' => '', 'warning' => null];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonObject(string $content): ?array
    {
        $content = trim($content);
        if ($content === '') {
            return null;
        }
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $content) ?? $content;
        $decoded = json_decode($content, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        if (preg_match('/\{[\s\S]*\}/', $content, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $ai
     * @return array<string, mixed>
     */
    private function mergeAiParsedIntoDraft(array $base, array $ai): array
    {
        $validTypes = array_keys(MeetingAudit::TYPES);
        $aiType = trim((string) ($ai['type'] ?? ''));
        if (in_array($aiType, $validTypes, true)) {
            $base['type'] = $aiType;
        }

        foreach (['title' => 200, 'location' => 120, 'auditor_or_leader' => 120, 'customer_name' => 160] as $field => $limit) {
            $val = trim((string) ($ai[$field] ?? ''));
            if ($val !== '') {
                $base[$field] = Str::limit($val, $limit, '');
            }
        }

        $aiDate = $this->parseDate((string) ($ai['meeting_date'] ?? ''));
        if ($aiDate !== null) {
            $base['meeting_date'] = $aiDate;
        }

        foreach (['start_time', 'end_time'] as $tf) {
            $val = trim((string) ($ai[$tf] ?? ''));
            if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $val, $m)) {
                $base[$tf] = sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
            }
        }

        $aiAgenda = trim((string) ($ai['agenda'] ?? ''));
        if ($aiAgenda !== '') {
            $base['agenda'] = $aiAgenda;
        }

        $aiSummary = trim((string) ($ai['summary'] ?? ''));
        if ($aiSummary !== '') {
            $base['summary'] = $aiSummary;
        }

        if (is_array($ai['attendees'] ?? null) && count($ai['attendees']) > 0) {
            $attendees = [];
            foreach ($ai['attendees'] as $att) {
                if (! is_array($att)) {
                    continue;
                }
                $name = trim((string) ($att['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $attendees[] = [
                    'name' => Str::limit($name, 150, ''),
                    'jabatan' => Str::limit(trim((string) ($att['jabatan'] ?? '')), 120, ''),
                ];
            }
            if ($attendees !== []) {
                $base['attendees'] = $attendees;
            }
        }

        if (is_array($ai['items'] ?? null) && count($ai['items']) > 0) {
            $items = [];
            $defaultDue = (string) ($base['meeting_date'] ?? now()->toDateString());
            foreach ($ai['items'] as $it) {
                if (! is_array($it)) {
                    continue;
                }
                $topic = trim((string) ($it['topic_or_clause'] ?? ''));
                $plan = trim((string) ($it['action_plan'] ?? ''));
                if ($topic === '' && $plan === '') {
                    continue;
                }
                $due = $this->parseDate((string) ($it['due_date'] ?? '')) ?? $defaultDue;
                $items[] = [
                    'topic_or_clause' => Str::limit($topic ?: $plan, 200, ''),
                    'category' => 'Tindak Lanjut',
                    'action_plan' => $plan ?: $topic,
                    'pic_name' => Str::limit(trim((string) ($it['pic_name'] ?? '')), 120, ''),
                    'due_date' => $due,
                ];
            }
            if ($items !== []) {
                $base['items'] = $items;
            }
        }

        return $base;
    }

    /**
     * Parse teks bebas hasil ekstraksi menjadi struktur field MoM.
     *
     * @return array<string, mixed>
     */
    public function parseTextToDraft(string $rawText, string $originalName, string $type = 'meeting', ?string $defaultLeader = null): array
    {
        $cleanName = trim((string) pathinfo($originalName, PATHINFO_FILENAME));
        $cleanName = trim(preg_replace('/[_-]+/', ' ', $cleanName) ?? $cleanName);

        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', $rawText) ?: []),
            fn ($line) => $line !== ''
        ));

        $title = $this->extractLabeledValue($lines, ['judul', 'topik', 'subject', 'perihal', 'tema', 'meeting title', 'nama rapat']);
        if ($title === null) {
            foreach ($lines as $line) {
                if (mb_strlen($line) >= 5 && mb_strlen($line) <= 160 && ! str_starts_with(mb_strtolower($line), 'sheet:')) {
                    $title = $line;
                    break;
                }
            }
        }
        $title = Str::limit(trim($title ?: ($cleanName !== '' ? $cleanName : 'Minute of Meeting')), 200, '');

        $dateStr = $this->extractLabeledValue($lines, ['tanggal', 'tgl', 'date', 'hari/tanggal', 'hari / tanggal']);
        $meetingDate = $this->parseDate($dateStr ?? $rawText) ?? now()->toDateString();

        $timeStr = $this->extractLabeledValue($lines, ['waktu', 'jam', 'pukul', 'time']);
        [$startTime, $endTime] = $this->parseTimeRange($timeStr ?? $rawText);

        $location = $this->extractLabeledValue($lines, ['lokasi', 'tempat', 'ruang', 'ruangan', 'venue', 'location']);
        $leader = $this->extractLabeledValue($lines, ['pimpinan', 'pimpinan rapat', 'leader', 'chair', 'moderator', 'auditor', 'notulen', 'notulis', 'pic meeting']);
        $customerName = $this->extractLabeledValue($lines, ['customer', 'pelanggan', 'klien', 'client', 'perusahaan']);

        $agenda = $this->extractSection($lines, ['agenda', 'tujuan', 'ruang lingkup', 'scope'], ['ringkasan', 'hasil', 'pembahasan', 'notulen', 'risalah', 'peserta', 'hadir', 'attendance', 'tindak lanjut', 'action', 'keputusan', 'catatan']);
        $summary = $this->extractSection($lines, ['ringkasan', 'hasil rapat', 'pembahasan', 'risalah', 'keputusan', 'summary', 'kesimpulan'], ['tindak lanjut', 'action item', 'action plan', 'peserta', 'hadir', 'attendance', 'catatan']);

        if ($summary === '' && $rawText !== '') {
            $summary = Str::limit($rawText, 3000, '...');
        }

        $attendees = $this->extractAttendees($lines);
        $items = $this->extractActionItems($lines, $meetingDate);

        return [
            'type' => in_array($type, array_keys(\App\Models\MeetingAudit::TYPES), true) ? $type : 'meeting',
            'title' => $title,
            'meeting_date' => $meetingDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'location' => $location ? Str::limit($location, 120, '') : '',
            'auditor_or_leader' => Str::limit($leader ?: ($defaultLeader ?? ''), 120, ''),
            'customer_name' => $customerName ? Str::limit($customerName, 160, '') : '',
            'agenda' => $agenda,
            'summary' => $summary,
            'attendees' => $attendees,
            'items' => $items,
        ];
    }

    /**
     * @param  array<int, string>  $lines
     * @param  array<int, string>  $labels
     */
    private function extractLabeledValue(array $lines, array $labels): ?string
    {
        $pattern = '/^(?:'.implode('|', array_map(fn ($l) => preg_quote($l, '/'), $labels)).')\s*[:=\-]\s*(.+)$/iu';
        foreach ($lines as $line) {
            if (preg_match($pattern, $line, $m)) {
                $val = trim($m[1]);
                if ($val !== '') {
                    return $val;
                }
            }
            // Format tabel spreadsheet: "Tanggal | 16/12/2026"
            if (str_contains($line, '|')) {
                $parts = array_values(array_map('trim', explode('|', $line)));
                if (count($parts) >= 2) {
                    $key = mb_strtolower(rtrim($parts[0], ':'));
                    if (in_array($key, $labels, true) && $parts[1] !== '') {
                        return $parts[1];
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lines
     * @param  array<int, string>  $startHeaders
     * @param  array<int, string>  $stopHeaders
     */
    private function extractSection(array $lines, array $startHeaders, array $stopHeaders): string
    {
        $startPattern = '/^(?:[0-9IVX]+\.\s*)?(?:'.implode('|', array_map(fn ($l) => preg_quote($l, '/'), $startHeaders)).')\s*[:\-]?\s*(.*)$/iu';
        $stopPattern = '/^(?:[0-9IVX]+\.\s*)?(?:'.implode('|', array_map(fn ($l) => preg_quote($l, '/'), $stopHeaders)).')\s*[:\-]?\s*/iu';

        $capturing = false;
        $buffer = [];

        foreach ($lines as $line) {
            if (! $capturing) {
                if (preg_match($startPattern, $line, $m)) {
                    $capturing = true;
                    $inline = trim($m[1] ?? '');
                    if ($inline !== '') {
                        $buffer[] = $inline;
                    }
                }

                continue;
            }

            if (preg_match($stopPattern, $line)) {
                break;
            }

            $buffer[] = $line;
            if (count($buffer) >= 40) {
                break;
            }
        }

        return trim(implode("\n", $buffer));
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, array{name: string, jabatan: string}>
     */
    private function extractAttendees(array $lines): array
    {
        $raw = $this->extractSection(
            $lines,
            ['peserta', 'peserta hadir', 'daftar hadir', 'hadir', 'attendance', 'attendees'],
            ['agenda', 'ringkasan', 'hasil', 'pembahasan', 'tindak lanjut', 'action', 'keputusan', 'catatan']
        );

        if ($raw === '') {
            return [];
        }

        $names = [];
        $seen = [];
        foreach (preg_split('/\r\n|\r|\n|,|;/', $raw) ?: [] as $chunk) {
            $chunk = trim(preg_replace('/^(?:[-•*]|\d+[\.\)])\s*/u', '', trim($chunk)) ?? '');
            if ($chunk === '' || mb_strlen($chunk) < 2 || mb_strlen($chunk) > 120) {
                continue;
            }
            $jabatan = '';
            if (preg_match('/^(.+?)\s*\(([^)]+)\)\s*$/', $chunk, $m)) {
                $chunk = trim($m[1]);
                $jabatan = trim($m[2]);
            } elseif (str_contains($chunk, '|')) {
                $parts = array_values(array_filter(array_map('trim', explode('|', $chunk))));
                $chunk = $parts[0] ?? '';
                $jabatan = $parts[1] ?? '';
            }

            $key = mb_strtolower($chunk);
            if ($chunk === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $names[] = [
                'name' => Str::limit($chunk, 150, ''),
                'jabatan' => Str::limit($jabatan, 120, ''),
            ];
            if (count($names) >= 30) {
                break;
            }
        }

        return $names;
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, array{topic_or_clause: string, category: string, action_plan: string, pic_name: string, due_date: string}>
     */
    private function extractActionItems(array $lines, string $defaultDueDate): array
    {
        $block = $this->extractSection(
            $lines,
            ['tindak lanjut', 'action item', 'action items', 'action plan', 'rencana tindak lanjut', 'follow up', 'daftar aksi', 'note', 'notes'],
            ['member', 'peserta', 'penutup', 'dibuat oleh', 'disetujui', 'tanda tangan']
        );

        $items = [];
        $sourceLines = $block !== '' ? (preg_split('/\r\n|\r|\n/', $block) ?: []) : [];

        foreach ($sourceLines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || mb_strlen($line) < 4) {
                continue;
            }

            // Skip baris header tabel
            $lower = mb_strtolower($line);
            if (str_contains($lower, 'no |') || str_contains($lower, 'topik |') || str_contains($lower, 'action |')) {
                continue;
            }

            // Format pipa (dari XLSX/DOCX table): "1 | Topik | Action Plan | PIC | Due Date"
            if (str_contains($line, '|')) {
                $cols = array_values(array_map('trim', explode('|', $line)));
                if (count($cols) >= 2 && is_numeric($cols[0])) {
                    array_shift($cols);
                }
                if (count($cols) >= 2) {
                    $topic = $cols[0] ?? '';
                    $action = $cols[1] ?? $topic;
                    $pic = $cols[2] ?? '';
                    $due = $this->parseDate($cols[3] ?? '') ?? $defaultDueDate;
                    if ($topic !== '' || $action !== '') {
                        $items[] = [
                            'topic_or_clause' => Str::limit($topic ?: $action, 200, ''),
                            'category' => 'Tindak Lanjut',
                            'action_plan' => $action ?: $topic,
                            'pic_name' => Str::limit($pic, 120, ''),
                            'due_date' => $due,
                        ];
                    }

                    continue;
                }
            }

            // Format baris bullet / bernomor: "1. Cek pompa dosing (PIC: Budi, Due: 20/12/2026)"
            $cleaned = trim(preg_replace('/^(?:[-•*]|\d+[\.\)])\s*/u', '', $line) ?? '');
            if ($cleaned === '') {
                continue;
            }

            $pic = '';
            if (preg_match('/\bPIC\s*[:=]\s*([^,|;\)\n]+)/iu', $cleaned, $pm)) {
                $pic = trim($pm[1]);
            }
            $due = $this->parseDate($cleaned) ?? $defaultDueDate;

            $items[] = [
                'topic_or_clause' => Str::limit($cleaned, 120, ''),
                'category' => 'Tindak Lanjut',
                'action_plan' => $cleaned,
                'pic_name' => Str::limit($pic, 120, ''),
                'due_date' => $due,
            ];

            if (count($items) >= 25) {
                break;
            }
        }

        return $items;
    }

    private function parseDate(?string $text): ?string
    {
        if (! $text) {
            return null;
        }

        // YYYY-MM-DD
        if (preg_match('/\b(20\d{2})[-\/](\d{1,2})[-\/](\d{1,2})\b/', $text, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
            }
        }

        // DD/MM/YYYY atau DD-MM-YYYY
        if (preg_match('/\b(\d{1,2})[-\/](\d{1,2})[-\/](20\d{2})\b/', $text, $m)) {
            if (checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
            }
        }

        // DD NamaBulan YYYY (Indonesia / Inggris)
        $months = [
            'januari' => 1, 'jan' => 1, 'january' => 1,
            'februari' => 2, 'feb' => 2, 'february' => 2,
            'maret' => 3, 'mar' => 3, 'march' => 3,
            'april' => 4, 'apr' => 4,
            'mei' => 5, 'may' => 5,
            'juni' => 6, 'jun' => 6, 'june' => 6,
            'juli' => 7, 'jul' => 7, 'july' => 7,
            'agustus' => 8, 'agu' => 8, 'aug' => 8, 'august' => 8,
            'september' => 9, 'sep' => 9, 'sept' => 9,
            'oktober' => 10, 'okt' => 10, 'oct' => 10, 'october' => 10,
            'november' => 11, 'nopember' => 11, 'nov' => 11, 'nop' => 11,
            'desember' => 12, 'des' => 12, 'dec' => 12, 'december' => 12,
        ];
        $monthPattern = implode('|', array_keys($months));
        if (preg_match('/\b(\d{1,2})\s+('.$monthPattern.')\s+(20\d{2})\b/iu', $text, $m)) {
            $day = (int) $m[1];
            $mon = $months[mb_strtolower($m[2])] ?? 0;
            $yr = (int) $m[3];
            if ($mon > 0 && checkdate($mon, $day, $yr)) {
                return sprintf('%04d-%02d-%02d', $yr, $mon, $day);
            }
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parseTimeRange(?string $text): array
    {
        if (! $text) {
            return ['', ''];
        }

        if (preg_match('/\b([01]?\d|2[0-3])[:\.]([0-5]\d)\s*(?:-|–|—|s\/d|sd|to|sampai)\s*([01]?\d|2[0-3])[:\.]([0-5]\d)\b/iu', $text, $m)) {
            return [
                sprintf('%02d:%02d', (int) $m[1], (int) $m[2]),
                sprintf('%02d:%02d', (int) $m[3], (int) $m[4]),
            ];
        }

        if (preg_match('/\b([01]?\d|2[0-3])[:\.]([0-5]\d)\b/', $text, $m)) {
            return [sprintf('%02d:%02d', (int) $m[1], (int) $m[2]), ''];
        }

        return ['', ''];
    }
}
