<?php

namespace App\Services\EngAi\Docs;

use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Ekstraksi teks dari dokumen internal:
 *  - PDF (teks): pustaka smalot bila tersedia, lalu pdftotext, lalu parser bawaan.
 *  - PDF scan: OCR (tesseract) bila ENG_AI_OCR_ENABLED=true.
 *  - DOCX: unzip word/document.xml (tanpa dependensi tambahan).
 *  - XLSX/XLS: PhpSpreadsheet (sudah terpasang di aplikasi).
 *  - TXT/MD/CSV: dibaca langsung.
 *
 * Semua hasil dikembalikan per halaman agar chunk tahu asal halamannya.
 */
class DocumentTextExtractor
{
    /**
     * @return array{pages: array<int, array{number: int|null, text: string}>, extractor: string, ocr: bool, warnings: array<int, string>}
     */
    public function extract(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'txt', 'md', 'csv', 'log', 'json' => $this->plain($path),
            'docx' => $this->docx($path),
            'xlsx', 'xls' => $this->spreadsheet($path),
            'pdf' => $this->pdf($path),
            'png', 'jpg', 'jpeg', 'tif', 'tiff' => $this->image($path),
            default => throw new RuntimeException("Format .{$extension} belum didukung."),
        };
    }

    protected function plain(string $path): array
    {
        $text = (string) file_get_contents($path);

        return $this->result([['number' => 1, 'text' => $text]], 'text');
    }

    protected function docx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('File DOCX tidak bisa dibuka.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            throw new RuntimeException('word/document.xml tidak ditemukan di DOCX.');
        }

        $xml = str_replace(
            ['</w:p>', '<w:tab/>', '<w:br/>', '</w:tr>', '</w:tc>'],
            ["\n\n", "\t", "\n", "\n", ' | '],
            $xml,
        );

        preg_match_all('/<w:t(?:\s[^>]*)?>(.*?)<\/w:t>/s', $xml, $matches);
        $text = implode('', array_map(
            fn ($value) => html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8'),
            $matches[1] ?? [],
        ));

        // Kembalikan pemisah paragraf yang tadi diubah menjadi newline ganda.
        $text = preg_replace("/\n{2,}/", "\n\n", trim($text)) ?? $text;

        return $this->result([['number' => null, 'text' => $text]], 'docx');
    }

    protected function spreadsheet(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
        } catch (Throwable $e) {
            throw new RuntimeException('Gagal membaca spreadsheet: '.$e->getMessage());
        }

        $pages = [];

        foreach ($spreadsheet->getWorksheetIterator() as $index => $sheet) {
            $lines = ['Sheet: '.$sheet->getTitle()];

            foreach ($sheet->toArray(null, true, true, false) as $row) {
                $cells = array_values(array_filter(
                    array_map(fn ($value) => trim((string) $value), $row),
                    fn ($value) => $value !== '',
                ));

                if ($cells !== []) {
                    $lines[] = implode(' | ', $cells);
                }
            }

            $pages[] = ['number' => $index + 1, 'text' => implode("\n", $lines)];
        }

        $spreadsheet->disconnectWorksheets();

        return $this->result($pages, 'spreadsheet');
    }

    protected function pdf(string $path): array
    {
        $warnings = [];

        if (class_exists(Parser::class)) {
            try {
                $text = (string) (new Parser)->parseFile($path)->getText();

                if (mb_strlen(trim($text)) >= $this->minTextChars()) {
                    return $this->result($this->splitPages($text), 'smalot');
                }
            } catch (Throwable $e) {
                $warnings[] = 'smalot gagal: '.$e->getMessage();
            }
        }

        $binary = $this->binaryPath('pdftotext');

        if ($binary !== null) {
            $output = $this->run(sprintf('%s -layout %s -', escapeshellarg($binary), escapeshellarg($path)));

            if ($output !== null && mb_strlen(trim($output)) >= $this->minTextChars()) {
                return $this->result($this->splitPages($output), 'pdftotext');
            }
        }

        $text = $this->pdfStreamText($path);

        if (mb_strlen(trim($text)) >= $this->minTextChars()) {
            return $this->result([['number' => null, 'text' => $text]], 'pdf-parser');
        }

        if ((bool) config('eng_ai.docs.ocr.enabled', false)) {
            $ocr = $this->ocrPdf($path);

            if (mb_strlen(trim($ocr)) > 0) {
                return $this->result([['number' => null, 'text' => $ocr]], 'ocr-pdf', true);
            }

            $warnings[] = 'OCR PDF tidak menghasilkan teks.';
        } else {
            $warnings[] = 'PDF tidak mengandung teks (kemungkinan hasil scan). Aktifkan ENG_AI_OCR_ENABLED=true dan pasang tesseract + pdftoppm.';
        }

        return $this->result([['number' => null, 'text' => '']], 'pdf', false, $warnings);
    }

    protected function image(string $path): array
    {
        if (! (bool) config('eng_ai.docs.ocr.enabled', false)) {
            throw new RuntimeException('File gambar butuh OCR, tetapi ENG_AI_OCR_ENABLED=false.');
        }

        $text = $this->ocrImage($path);

        if (trim($text) === '') {
            throw new RuntimeException('OCR tidak menghasilkan teks untuk file gambar.');
        }

        return $this->result([['number' => 1, 'text' => $text]], 'ocr', true);
    }

    /**
     * Parser PDF minimal: dekompresi content stream lalu ambil operator Tj/TJ.
     */
    protected function pdfStreamText(string $path): string
    {
        $raw = (string) file_get_contents($path);
        $text = '';
        $offset = 0;

        while (($start = strpos($raw, 'stream', $offset)) !== false) {
            $start += 6;

            if (substr($raw, $start, 2) === "\r\n") {
                $start += 2;
            } elseif (in_array(substr($raw, $start, 1), ["\n", "\r"], true)) {
                $start++;
            }

            $end = strpos($raw, 'endstream', $start);

            if ($end === false) {
                break;
            }

            $stream = substr($raw, $start, $end - $start);
            $offset = $end + 9;

            $decoded = @gzuncompress($stream);

            if ($decoded === false) {
                $decoded = @gzinflate(trim($stream));
            }

            if ($decoded === false) {
                continue;
            }

            if (strpos($decoded, 'Tj') === false && strpos($decoded, 'TJ') === false) {
                continue;
            }

            $text .= "\n".$this->pdfContentText($decoded);
        }

        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    protected function pdfContentText(string $stream): string
    {
        $out = '';

        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $stream, $arrays)) {
            foreach ($arrays[1] as $array) {
                if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/s', $array, $literals)) {
                    foreach ($literals[0] as $literal) {
                        $out .= $this->decodePdfString($literal);
                    }

                    $out .= "\n";
                }
            }
        }

        if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)\s*Tj/s', $stream, $single)) {
            foreach ($single[0] as $literal) {
                $out .= $this->decodePdfString($literal)."\n";
            }
        }

        return $out;
    }

    protected function decodePdfString(string $literal): string
    {
        $literal = trim($literal);
        $literal = preg_replace('/\)\s*Tj$/', '', $literal) ?? $literal;
        $literal = trim($literal, "() \t\n\r");

        $literal = preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3})/', function ($m) {
            return match ($m[1]) {
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'b', 'f' => '',
                '(', ')', '\\' => $m[1],
                default => chr(octdec($m[1]) & 0xFF),
            };
        }, $literal) ?? $literal;

        $literal = str_replace(["\x00", "\x01", "\x02", "\x03"], '', $literal);
        $literal = preg_replace('/[\x04-\x08\x0B\x0C\x0E-\x1F]/', '', $literal) ?? $literal;

        return $literal;
    }

    /**
     * @return array<int, array{number: int|null, text: string}>
     */
    protected function splitPages(string $text): array
    {
        $pages = preg_split("/\f/", $text) ?: [$text];
        $result = [];

        foreach ($pages as $index => $page) {
            $page = trim($page);

            if ($page !== '') {
                $result[] = ['number' => $index + 1, 'text' => $page];
            }
        }

        return $result === [] ? [['number' => 1, 'text' => '']] : $result;
    }

    protected function ocrImage(string $path): string
    {
        $command = (string) config('eng_ai.docs.ocr.command', 'tesseract {input} stdout -l ind+eng');
        $binary = $this->binaryPath($this->firstToken($command));

        if ($binary === null) {
            throw new RuntimeException('Perintah OCR tidak ditemukan: '.($this->firstToken($command) ?: '(kosong)'));
        }

        // Jika meminta -l ind+eng tetapi file bahasa ind.traineddata belum terpasang, langsung pakai -l eng
        if (str_contains($command, '-l ind+eng') && ! $this->hasTesseractLanguage($binary, 'ind')) {
            $command = str_replace('-l ind+eng', '-l eng', $command);
        }

        $cmd = str_replace('{input}', escapeshellarg($path), $command);
        $output = $this->runStdout($cmd);

        if (($output === null || trim($output) === '') && str_contains($cmd, '-l ind+eng')) {
            $output = $this->runStdout(str_replace('-l ind+eng', '-l eng', $cmd));
        }

        return trim((string) $output);
    }

    protected function hasTesseractLanguage(string $binary, string $lang): bool
    {
        $dir = dirname($binary);
        $tessdata = $dir.DIRECTORY_SEPARATOR.'tessdata'.DIRECTORY_SEPARATOR.$lang.'.traineddata';
        if (is_file($tessdata)) {
            return true;
        }

        $envPrefix = getenv('TESSDATA_PREFIX');
        if (is_string($envPrefix) && $envPrefix !== '') {
            $p = rtrim($envPrefix, "\\/").DIRECTORY_SEPARATOR.$lang.'.traineddata';
            if (is_file($p)) {
                return true;
            }
        }

        return false;
    }

    protected function runStdout(string $command): ?string
    {
        if (! function_exists('exec')) {
            return null;
        }

        $nullSink = DIRECTORY_SEPARATOR === '\\' ? '2>nul' : '2>/dev/null';
        $output = [];
        $exit = 0;
        @exec($command.' '.$nullSink, $output, $exit);

        return $exit === 0 ? implode("\n", $output) : null;
    }

    protected function ocrPdf(string $path): string
    {
        $command = (string) config('eng_ai.docs.ocr.pdf_to_image_command', 'pdftoppm -r 200 -png {input} {output}');
        $binary = $this->binaryPath($this->firstToken($command));

        if ($binary === null) {
            return '';
        }

        $temp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'eng-ai-ocr-'.bin2hex(random_bytes(4));
        @mkdir($temp, 0777, true);

        $pattern = $temp.DIRECTORY_SEPARATOR.'page';

        try {
            $this->run(str_replace(
                ['{input}', '{output}'],
                [escapeshellarg($path), escapeshellarg($pattern)],
                $command,
            ));

            $text = '';

            foreach (glob($temp.DIRECTORY_SEPARATOR.'page*.png') ?: [] as $image) {
                $text .= $this->ocrImage($image)."\n\n";
            }

            return trim($text);
        } finally {
            foreach (glob($temp.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($temp);
        }
    }

    protected function run(string $command): ?string
    {
        if (! function_exists('exec')) {
            return null;
        }

        $output = [];
        $exit = 0;
        @exec($command.' 2>&1', $output, $exit);

        return $exit === 0 ? implode("\n", $output) : null;
    }

    protected function binaryPath(string $binary): ?string
    {
        if ($binary === '') {
            return null;
        }

        if (str_contains($binary, DIRECTORY_SEPARATOR) || str_contains($binary, '/')) {
            return is_file($binary) ? $binary : null;
        }

        $command = DIRECTORY_SEPARATOR === '\\' ? 'where '.escapeshellarg($binary).' 2>nul' : 'command -v '.escapeshellarg($binary).' 2>/dev/null';
        $output = $this->run($command);

        if ($output === null || trim($output) === '') {
            // Coba apakah shell bisa memanggilnya langsung.
            $probe = $this->run($binary.' --version 2>nul');

            return $probe === null ? null : $binary;
        }

        return trim(strtok(trim($output), "\r\n") ?: $binary);
    }

    protected function firstToken(string $command): string
    {
        $trimmed = trim($command);
        if ($trimmed === '') {
            return '';
        }

        if ($trimmed[0] === '"' || $trimmed[0] === "'") {
            $quote = $trimmed[0];
            $end = strpos($trimmed, $quote, 1);
            if ($end !== false) {
                return substr($trimmed, 1, $end - 1);
            }
        }

        $token = strtok($trimmed, ' ');

        return $token === false ? '' : trim($token, '"\'');
    }

    protected function minTextChars(): int
    {
        return max(20, (int) config('eng_ai.docs.ocr.min_text_chars', 120));
    }

    protected function result(array $pages, string $extractor, bool $ocr = false, array $warnings = []): array
    {
        return [
            'pages' => array_values(array_map(fn ($page) => [
                'number' => $page['number'] ?? null,
                'text' => trim((string) ($page['text'] ?? '')),
            ], $pages)),
            'extractor' => $extractor,
            'ocr' => $ocr,
            'warnings' => $warnings,
        ];
    }
}
