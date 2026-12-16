<?php

namespace App\Services\EngAi;

use App\Models\EngAiQuery;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Mengekspor hasil analisis Engineering AI Agent ke:
 *  1. PowerPoint (.pptx) 16:9 siap edit (pure PHP OpenXML ZipArchive, tanpa dependensi eksternal)
 *  2. PDF Laporan Teknis Standar Industri (DomPDF)
 */
class EngAiReportExportService
{
    /**
     * Susun metadata + daftar slide/seksi terstruktur dari EngAiQuery.
     *
     * @return array{
     *   title: string,
     *   subtitle: string,
     *   doc_code: string,
     *   line: string,
     *   period: string,
     *   author: string,
     *   model: string,
     *   generated_at: string,
     *   sections: array<int, array{title: string, bullets: array<int, string>}>,
     *   evidences: array<int, string>
     * }
     */
    public function buildReportStructure(EngAiQuery $query): array
    {
        $ctx = (array) data_get($query->metadata, 'context', []);
        $line = strtoupper(trim((string) ($ctx['line'] ?? 'ALL')));
        $period = trim((string) ($ctx['period'] ?? now()->format('Y-m')));
        $author = $query->user?->name ?: 'Engineering Team';
        $model = (string) ($query->model_used ?: 'Engineering AI');

        $rawAnswer = trim((string) ($query->answer ?? ''));
        $sections = $this->parseMarkdownIntoSections($rawAnswer, (string) $query->question);

        $title = $this->deriveTitle((string) $query->question, $sections, $line);
        $docCode = sprintf('ENG-RPT-%s-%s-%04d', $line ?: 'ALL', str_replace('-', '', $period), (int) $query->id);

        $evidences = [];
        foreach ((array) ($query->retrieved_context ?? []) as $ev) {
            if (! is_array($ev)) {
                continue;
            }
            $evTitle = trim((string) ($ev['title'] ?? $ev['source'] ?? ''));
            $evSrc = trim((string) ($ev['source_type'] ?? $ev['source'] ?? ''));
            if ($evTitle !== '') {
                $evidences[] = $evSrc !== '' ? "[{$evSrc}] {$evTitle}" : $evTitle;
            }
        }
        $evidences = array_values(array_unique($evidences));
        $fishbone = $this->extractFishbone($sections, $rawAnswer, $title);

        return [
            'title' => $title,
            'subtitle' => "Line {$line} · Periode {$period} · Standar Industri (ISO 9001 / IATF 16949)",
            'doc_code' => $docCode,
            'line' => $line,
            'period' => $period,
            'author' => $author,
            'model' => $model,
            'generated_at' => ($query->answered_at ?? $query->created_at ?? now())->format('d/m/Y H:i'),
            'sections' => $sections,
            'fishbone' => $fishbone,
            'evidences' => $evidences,
        ];
    }

    /**
     * Generate file .pptx menggunakan python-pptx (100% kompatibel Microsoft PowerPoint),
     * dengan fallback pure-PHP ZipArchive bila Python tidak tersedia.
     *
     * @return array{path: string, filename: string}
     */
    public function generatePptx(EngAiQuery $query): array
    {
        $report = $this->buildReportStructure($query);
        $slides = $this->buildSlides($report);

        $tmpDir = storage_path('app/eng-ai-exports');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }

        $safeSlug = Str::slug($report['doc_code'].'-'.Str::limit($report['title'], 40, ''), '_');
        $filename = ($safeSlug !== '' ? $safeSlug : 'Engineering_Report').'.pptx';
        $fullPath = $tmpDir.DIRECTORY_SEPARATOR.$filename;

        if (! $this->writePptxViaPython($fullPath, $slides, $report)) {
            if (! class_exists(ZipArchive::class)) {
                throw new RuntimeException('Generator PPTX (python-pptx / ZipArchive) tidak tersedia.');
            }
            $this->writePptxFile($fullPath, $slides, $report);
        }

        return [
            'path' => $fullPath,
            'filename' => $filename,
        ];
    }

    /**
     * Render PPTX native menggunakan scripts/generate_eng_ai_ppt.py (python-pptx).
     *
     * @param  array<int, array<string, mixed>>  $slides
     * @param  array<string, mixed>  $report
     */
    private function writePptxViaPython(string $pptxPath, array $slides, array $report): bool
    {
        $script = base_path('scripts/generate_eng_ai_ppt.py');
        if (! is_file($script) || ! function_exists('exec')) {
            return false;
        }

        $jsonPath = $pptxPath.'.json';
        file_put_contents($jsonPath, json_encode([
            'doc_code' => $report['doc_code'],
            'slides' => $slides,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $pythonCandidates = PHP_OS_FAMILY === 'Windows' ? ['python', 'py'] : ['python3', 'python'];
        $ok = false;

        try {
            foreach ($pythonCandidates as $py) {
                $cmd = $py.' '.escapeshellarg($script).' '.escapeshellarg($jsonPath).' '.escapeshellarg($pptxPath).' 2>&1';
                $out = [];
                $exit = 1;
                @exec($cmd, $out, $exit);
                if ($exit === 0 && is_file($pptxPath) && filesize($pptxPath) > 5000) {
                    $ok = true;
                    break;
                }
            }
        } finally {
            @unlink($jsonPath);
        }

        return $ok;
    }

    /**
     * Generate PDF laporan standar industri menggunakan DomPDF.
     *
     * @return array{binary: string, filename: string}
     */
    public function generatePdf(EngAiQuery $query): array
    {
        $report = $this->buildReportStructure($query);
        $safeSlug = Str::slug($report['doc_code'].'-'.Str::limit($report['title'], 40, ''), '_');
        $filename = ($safeSlug !== '' ? $safeSlug : 'Engineering_Report').'.pdf';

        $pdf = Pdf::loadView('eng-ai.report-pdf', [
            'report' => $report,
            'question' => (string) $query->question,
        ])->setPaper('a4', 'portrait');

        return [
            'binary' => $pdf->output(),
            'filename' => $filename,
        ];
    }

    /**
     * Pecah jawaban Markdown dari Engineering AI menjadi seksi-seksi berformat rapi.
     *
     * @return array<int, array{title: string, bullets: array<int, string>}>
     */
    private function parseMarkdownIntoSections(string $markdown, string $question): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $markdown) ?: [];
        $sections = [];
        $currentTitle = 'Ringkasan Analisis Engineering';
        $currentBullets = [];

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || preg_match('/^[-=*_]{3,}$/', $line)) {
                continue;
            }
            // Skip baris pemisah tabel Markdown (|---|---|)
            if (preg_match('/^\|?[\s:\-|]+\|?$/', $line) && str_contains($line, '-')) {
                continue;
            }

            // Heading Markdown (# / ## / ###) atau baris bold penuh (**1. Executive Summary**)
            if (preg_match('/^#{1,4}\s+(.+)$/', $line, $m)) {
                if ($currentBullets !== []) {
                    $sections[] = ['title' => $currentTitle, 'bullets' => $currentBullets];
                    $currentBullets = [];
                }
                $currentTitle = $this->cleanInlineMarkdown($m[1]);

                continue;
            }

            if (preg_match('/^\*\*(.{4,100})\*\*:?$/', $line, $m)) {
                if ($currentBullets !== []) {
                    $sections[] = ['title' => $currentTitle, 'bullets' => $currentBullets];
                    $currentBullets = [];
                }
                $currentTitle = $this->cleanInlineMarkdown($m[1]);

                continue;
            }

            // Baris tabel Markdown -> ubah jadi baris ringkas
            if (str_starts_with($line, '|') && str_ends_with($line, '|')) {
                $cells = array_values(array_filter(
                    array_map(fn ($c) => $this->cleanInlineMarkdown($c), explode('|', trim($line, '|'))),
                    fn ($c) => $c !== ''
                ));
                if ($cells !== []) {
                    $currentBullets[] = implode('  |  ', $cells);
                }

                continue;
            }

            // Bullet / numbered list / paragraf
            $cleaned = preg_replace('/^(?:[-*•]|\d+[\.\)])\s+/u', '', $line) ?? $line;
            $cleaned = $this->cleanInlineMarkdown($cleaned);
            if ($cleaned !== '') {
                $currentBullets[] = $cleaned;
            }
        }

        if ($currentBullets !== []) {
            $sections[] = ['title' => $currentTitle, 'bullets' => $currentBullets];
        }

        if ($sections === []) {
            $sections[] = [
                'title' => 'Ringkasan Analisis Engineering',
                'bullets' => [trim($markdown) !== '' ? $this->cleanInlineMarkdown($markdown) : 'Tidak ada konten analisis untuk pertanyaan: '.$question],
            ];
        }

        return $sections;
    }

    private function cleanInlineMarkdown(string $text): string
    {
        $text = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $text) ?? $text;
        $text = str_replace(['**', '__', '`'], '', $text);
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * @param  array<int, array{title: string, bullets: array<int, string>}>  $sections
     */
    private function deriveTitle(string $question, array $sections, string $line): string
    {
        $cleanQ = trim(preg_replace('/\s+/', ' ', $question) ?? $question);
        if ($cleanQ !== '' && mb_strlen($cleanQ) <= 95) {
            return $cleanQ;
        }
        if (! empty($sections[0]['title']) && $sections[0]['title'] !== 'Ringkasan Analisis Engineering') {
            return Str::limit($sections[0]['title'], 95, '...');
        }

        return "Laporan Engineering Standar Industri — Line {$line}";
    }

    /**
     * Ekstrak struktur Fishbone (Ishikawa 4M1E) bila laporan memuat analisis akar penyebab.
     * Mengembalikan null jika laporan tidak memerlukan diagram Fishbone.
     *
     * @param  array<int, array{title: string, bullets: array<int, string>}>  $sections
     * @return array{effect: string, categories: array<string, array<int, string>>}|null
     */
    private function extractFishbone(array $sections, string $rawAnswer, string $title): ?array
    {
        $hasRcaSignal = preg_match('/\b(fishbone|ishikawa|4m1e|4m|root\s*cause|akar\s*penyebab|5[\s-]?why)\b/i', $rawAnswer) === 1;
        if (! $hasRcaSignal) {
            return null;
        }

        $categoryPatterns = [
            'Man' => '/^(?:man(?:power)?|manusia|sdm|operator)\s*(?:\([^)]*\))?\s*[:\-–—]\s*(.+)$/iu',
            'Machine' => '/^(?:machine|mesin|equipment|peralatan)\s*(?:\([^)]*\))?\s*[:\-–—]\s*(.+)$/iu',
            'Material' => '/^(?:material|bahan|chemical|kimia)\s*(?:\([^)]*\))?\s*[:\-–—]\s*(.+)$/iu',
            'Method' => '/^(?:method|metode|prosedur|proses|sop)\s*(?:\([^)]*\))?\s*[:\-–—]\s*(.+)$/iu',
            'Environment' => '/^(?:environment|lingkungan|mother\s*nature)\s*(?:\([^)]*\))?\s*[:\-–—]\s*(.+)$/iu',
            'Measurement' => '/^(?:measurement|pengukuran|inspeksi|kalibrasi)\s*(?:\([^)]*\))?\s*[:\-–—]\s*(.+)$/iu',
        ];

        $categories = [
            'Man' => [],
            'Machine' => [],
            'Material' => [],
            'Method' => [],
            'Environment' => [],
            'Measurement' => [],
        ];

        // 1. Cari baris yang eksplisit berlabel kategori 4M1E di seluruh seksi
        foreach ($sections as $sec) {
            foreach ($sec['bullets'] as $bullet) {
                foreach ($categoryPatterns as $cat => $pattern) {
                    if (preg_match($pattern, $bullet, $m)) {
                        $val = trim($m[1]);
                        if ($val !== '' && count($categories[$cat]) < 3) {
                            $categories[$cat][] = Str::limit($val, 110, '...');
                        }
                        break;
                    }
                }
            }
        }

        // 2. Fallback: jika label eksplisit < 2 kategori, klasifikasikan bullet dari seksi Root Cause lewat kata kunci
        $filledCount = count(array_filter($categories, fn ($arr) => $arr !== []));
        if ($filledCount < 2) {
            $keywordMap = [
                'Man' => '/\b(operator|manpower|manusia|skill|training|pelatihan|shift|kelalaian|human|pic|leader)\b/i',
                'Machine' => '/\b(mesin|pompa|pump|filter|rectifier|heater|oven|pipa|valve|crane|downtime|aus|rusak|kalibrasi)\b/i',
                'Material' => '/\b(material|chemical|kimia|larutan|bath|ph|konsentrasi|chromate|sealer|zinc|nickel|part|bahan|kotor|kontaminasi)\b/i',
                'Method' => '/\b(metode|method|sop|wi|prosedur|interval|jadwal|parameter|setting|dosing|waktu|loading|proses|standar)\b/i',
                'Environment' => '/\b(lingkungan|suhu|temperatur|air|rinse|debu|kelembapan|ventilasi|area|lantai)\b/i',
            ];
            foreach ($sections as $sec) {
                if (! preg_match('/root\s*cause|akar\s*penyebab|fishbone|ishikawa|4m|masalah|problem/i', $sec['title'])) {
                    continue;
                }
                foreach ($sec['bullets'] as $bullet) {
                    foreach ($keywordMap as $cat => $rx) {
                        if (preg_match($rx, $bullet) && count($categories[$cat]) < 3) {
                            $categories[$cat][] = Str::limit($bullet, 110, '...');
                            break;
                        }
                    }
                }
            }
        }

        // Buang Measurement jika kosong agar fokus 5 cabang utama (4M1E) kecuali terisi
        if ($categories['Measurement'] === []) {
            unset($categories['Measurement']);
        }

        $nonEmpty = count(array_filter($categories, fn ($arr) => $arr !== []));
        if ($nonEmpty < 2) {
            return null;
        }

        // Isi kategori yang kosong dengan placeholder ringkas agar struktur 4M1E tetap utuh
        foreach ($categories as $cat => $items) {
            if ($items === []) {
                $categories[$cat] = ['Tidak ditemukan penyimpangan signifikan'];
            }
        }

        return [
            'effect' => Str::limit($title, 85, '...'),
            'categories' => $categories,
        ];
    }

    /**
     * Susun array slide siap render (Cover + Content slides terpaginasi + Evidence slide).
     *
     * @param  array<string, mixed>  $report
     * @return array<int, array{kind: string, title: string, subtitle?: string, meta?: array<int, string>, bullets?: array<int, string>}>
     */
    private function buildSlides(array $report): array
    {
        $slides = [];

        // Slide 1: Cover
        $slides[] = [
            'kind' => 'cover',
            'title' => $report['title'],
            'subtitle' => $report['subtitle'],
            'meta' => [
                'No. Dokumen: '.$report['doc_code'],
                'Disusun Oleh: '.$report['author'],
                'Tanggal: '.$report['generated_at'].'  |  Engine: '.$report['model'],
            ],
        ];

        // Slide 2..N: Sections (maks 8 bullet per slide agar rapi & mudah dibaca)
        $maxBulletsPerSlide = 8;
        $fishboneInserted = false;
        $fishbone = $report['fishbone'] ?? null;

        foreach ($report['sections'] as $sec) {
            $chunks = array_chunk($sec['bullets'], $maxBulletsPerSlide);
            foreach ($chunks as $idx => $chunk) {
                $heading = count($chunks) > 1
                    ? $sec['title'].' ('.($idx + 1).'/'.count($chunks).')'
                    : $sec['title'];

                $slides[] = [
                    'kind' => 'content',
                    'title' => $heading,
                    'bullets' => array_map(fn ($b) => Str::limit($b, 260, '...'), $chunk),
                ];
            }

            // Sisipkan slide visual Fishbone tepat setelah seksi Root Cause / 4M1E
            if (! $fishboneInserted && is_array($fishbone) && preg_match('/root\s*cause|akar\s*penyebab|fishbone|ishikawa|4m/i', $sec['title'])) {
                $slides[] = [
                    'kind' => 'fishbone',
                    'title' => 'Diagram Fishbone (Ishikawa — Analisis 4M1E)',
                    'effect' => $fishbone['effect'],
                    'categories' => $fishbone['categories'],
                ];
                $fishboneInserted = true;
            }
        }

        if (! $fishboneInserted && is_array($fishbone)) {
            $slides[] = [
                'kind' => 'fishbone',
                'title' => 'Diagram Fishbone (Ishikawa — Analisis 4M1E)',
                'effect' => $fishbone['effect'],
                'categories' => $fishbone['categories'],
            ];
        }

        // Slide terakhir: Sumber Data & Evidence (jika ada)
        if (! empty($report['evidences'])) {
            $slides[] = [
                'kind' => 'content',
                'title' => 'Evidence & Sumber Data Internal (Audit Trail)',
                'bullets' => array_slice($report['evidences'], 0, 10),
            ];
        }

        return $slides;
    }

    /**
     * Tulis arsip PPTX OpenXML 16:9 (13.333 x 7.5 inchi) menggunakan ZipArchive.
     *
     * @param  array<int, array<string, mixed>>  $slides
     * @param  array<string, mixed>  $report
     */
    private function writePptxFile(string $path, array $slides, array $report): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat file PPTX: '.$path);
        }

        $slideCount = count($slides);

        // [Content_Types].xml
        $slideOverrides = '';
        for ($i = 1; $i <= $slideCount; $i++) {
            $slideOverrides .= '<Override PartName="/ppt/slides/slide'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>'
            .'<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/>'
            .'<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/>'
            .'<Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .$slideOverrides
            .'</Types>');

        // _rels/.rels
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'</Relationships>');

        // docProps/core.xml
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/">'
            .'<dc:title>'.$this->xml($report['title']).'</dc:title>'
            .'<dc:creator>'.$this->xml($report['author']).'</dc:creator>'
            .'</cp:coreProperties>');

        // ppt/presentation.xml & ppt/_rels/presentation.xml.rels
        $sldIdLst = '';
        $presRels = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="slideMasters/slideMaster1.xml"/>';
        for ($i = 1; $i <= $slideCount; $i++) {
            $rId = 'rId'.($i + 1);
            $sldIdLst .= '<p:sldId id="'.(255 + $i).'" r:id="'.$rId.'"/>';
            $presRels .= '<Relationship Id="'.$rId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide'.$i.'.xml"/>';
        }

        $zip->addFromString('ppt/presentation.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:presentation xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>'
            .'<p:sldIdLst>'.$sldIdLst.'</p:sldIdLst>'
            .'<p:sldSz cx="12192000" cy="6858000"/>'
            .'<p:notesSz cx="6858000" cy="9144000"/>'
            .'</p:presentation>');

        $zip->addFromString('ppt/_rels/presentation.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$presRels.'</Relationships>');

        // Minimal Theme, Master & Layout
        $zip->addFromString('ppt/theme/theme1.xml', $this->themeXml());
        $zip->addFromString('ppt/slideMasters/slideMaster1.xml', $this->slideMasterXml());
        $zip->addFromString('ppt/slideMasters/_rels/slideMaster1.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="../theme/theme1.xml"/>'
            .'</Relationships>');
        $zip->addFromString('ppt/slideLayouts/slideLayout1.xml', $this->slideLayoutXml());
        $zip->addFromString('ppt/slideLayouts/_rels/slideLayout1.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="../slideMasters/slideMaster1.xml"/>'
            .'</Relationships>');

        // Slides
        $slideRelXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
            .'</Relationships>';

        foreach ($slides as $idx => $slide) {
            $num = $idx + 1;
            $xml = ($slide['kind'] ?? 'content') === 'cover'
                ? $this->buildCoverSlideXml($slide)
                : $this->buildContentSlideXml($slide, $num, $slideCount, $report['doc_code']);
            $zip->addFromString("ppt/slides/slide{$num}.xml", $xml);
            $zip->addFromString("ppt/slides/_rels/slide{$num}.xml.rels", $slideRelXml);
        }

        $zip->close();
    }

    /**
     * @param  array<string, mixed>  $slide
     */
    private function buildCoverSlideXml(array $slide): string
    {
        $title = $this->xml((string) ($slide['title'] ?? 'Engineering Report'));
        $subtitle = $this->xml((string) ($slide['subtitle'] ?? ''));
        $metaParas = '';
        foreach ((array) ($slide['meta'] ?? []) as $m) {
            $metaParas .= '<a:p><a:r><a:rPr lang="id-ID" sz="1300" dirty="0"><a:solidFill><a:srgbClr val="CBD5E1"/></a:solidFill></a:rPr><a:t>'.$this->xml((string) $m).'</a:t></a:r></a:p>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:cSld>'
            .'<p:bg><p:bgPr><a:solidFill><a:srgbClr val="1E3A8A"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>'
            .'<p:spTree>'
            .'<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            // Accent bar
            .$this->rectShape(2, 'AccentBar', 762000, 914400, 1828800, 91440, '10B981')
            // Badge
            .$this->textBox(3, 'Badge', 762000, 1143000, 10668000, 457200,
                '<a:p><a:r><a:rPr lang="id-ID" sz="1300" b="1"><a:solidFill><a:srgbClr val="34D399"/></a:solidFill></a:rPr><a:t>PT EPINDO  ·  ENGINEERING TECHNICAL REPORT</a:t></a:r></a:p>')
            // Main Title
            .$this->textBox(4, 'Title', 762000, 1752600, 10668000, 2133600,
                '<a:p><a:r><a:rPr lang="id-ID" sz="3200" b="1"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:rPr><a:t>'.$title.'</a:t></a:r></a:p>')
            // Subtitle
            .$this->textBox(5, 'Subtitle', 762000, 4038600, 10668000, 685800,
                '<a:p><a:r><a:rPr lang="id-ID" sz="1600"><a:solidFill><a:srgbClr val="93C5FD"/></a:solidFill></a:rPr><a:t>'.$subtitle.'</a:t></a:r></a:p>')
            // Meta footer
            .$this->textBox(6, 'Meta', 762000, 5181600, 10668000, 1143000, $metaParas)
            .'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
    }

    /**
     * @param  array<string, mixed>  $slide
     */
    private function buildContentSlideXml(array $slide, int $slideNum, int $totalSlides, string $docCode): string
    {
        $title = $this->xml((string) ($slide['title'] ?? ''));
        $bulletParas = '';
        foreach ((array) ($slide['bullets'] ?? []) as $b) {
            $bulletParas .= '<a:p>'
                .'<a:pPr marL="285750" indent="-228600"><a:spcBef><a:spcPts val="600"/></a:spcBef><a:buChar char="•"/></a:pPr>'
                .'<a:r><a:rPr lang="id-ID" sz="1500"><a:solidFill><a:srgbClr val="1E293B"/></a:solidFill></a:rPr><a:t>'.$this->xml((string) $b).'</a:t></a:r>'
                .'</a:p>';
        }
        if ($bulletParas === '') {
            $bulletParas = '<a:p><a:r><a:rPr lang="id-ID" sz="1500"><a:solidFill><a:srgbClr val="64748B"/></a:solidFill></a:rPr><a:t>-</a:t></a:r></a:p>';
        }

        $footerText = $this->xml("PT EPINDO  ·  {$docCode}  ·  Slide {$slideNum} / {$totalSlides}");

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:cSld>'
            .'<p:bg><p:bgPr><a:solidFill><a:srgbClr val="F8FAFC"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>'
            .'<p:spTree>'
            .'<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            // Top Header Bar
            .$this->rectShape(2, 'HeaderBar', 0, 0, 12192000, 1066800, '1E3A8A')
            .$this->rectShape(3, 'HeaderAccent', 0, 1066800, 12192000, 57150, '10B981')
            // Slide Title
            .$this->textBox(4, 'SlideTitle', 533400, 228600, 11125200, 685800,
                '<a:p><a:r><a:rPr lang="id-ID" sz="2200" b="1"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:rPr><a:t>'.$title.'</a:t></a:r></a:p>')
            // Content White Card
            .$this->rectShape(5, 'ContentCard', 533400, 1371600, 11125200, 4876800, 'FFFFFF')
            // Bullets
            .$this->textBox(6, 'ContentBody', 762000, 1524000, 10668000, 4572000, $bulletParas)
            // Footer
            .$this->textBox(7, 'Footer', 533400, 6362700, 11125200, 342900,
                '<a:p><a:pPr algn="r"/><a:r><a:rPr lang="id-ID" sz="1000"><a:solidFill><a:srgbClr val="64748B"/></a:solidFill></a:rPr><a:t>'.$footerText.'</a:t></a:r></a:p>')
            .'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
    }

    private function rectShape(int $id, string $name, int $x, int $y, int $cx, int $cy, string $hexColor): string
    {
        return '<p:sp>'
            .'<p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$this->xml($name).'"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
            .'<p:spPr><a:xfrm><a:off x="'.$x.'" y="'.$y.'"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm>'
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            .'<a:solidFill><a:srgbClr val="'.$hexColor.'"/></a:solidFill>'
            .'<a:ln><a:noFill/></a:ln></p:spPr>'
            .'</p:sp>';
    }

    private function textBox(int $id, string $name, int $x, int $y, int $cx, int $cy, string $paragraphsXml): string
    {
        return '<p:sp>'
            .'<p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$this->xml($name).'"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>'
            .'<p:spPr><a:xfrm><a:off x="'.$x.'" y="'.$y.'"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm>'
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            .'<p:txBody><a:bodyPr wrap="square" lIns="76200" tIns="45720" rIns="76200" bIns="45720"/><a:lstStyle/>'.$paragraphsXml.'</p:txBody>'
            .'</p:sp>';
    }

    private function xml(string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? $text;

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function themeXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="EPINDO">'
            .'<a:themeElements>'
            .'<a:clrScheme name="EPINDO">'
            .'<a:dk1><a:srgbClr val="0F172A"/></a:dk1><a:lt1><a:srgbClr val="FFFFFF"/></a:lt1>'
            .'<a:dk2><a:srgbClr val="1E3A8A"/></a:dk2><a:lt2><a:srgbClr val="F8FAFC"/></a:lt2>'
            .'<a:accent1><a:srgbClr val="2563EB"/></a:accent1><a:accent2><a:srgbClr val="10B981"/></a:accent2>'
            .'<a:accent3><a:srgbClr val="F59E0B"/></a:accent3><a:accent4><a:srgbClr val="EF4444"/></a:accent4>'
            .'<a:accent5><a:srgbClr val="6366F1"/></a:accent5><a:accent6><a:srgbClr val="0EA5E9"/></a:accent6>'
            .'<a:hlink><a:srgbClr val="2563EB"/></a:hlink><a:folHlink><a:srgbClr val="7C3AED"/></a:folHlink>'
            .'</a:clrScheme>'
            .'<a:fontScheme name="EPINDO"><a:majorFont><a:latin typeface="Calibri"/></a:majorFont><a:minorFont><a:latin typeface="Calibri"/></a:minorFont></a:fontScheme>'
            .'<a:fmtScheme name="EPINDO"><a:fillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:fillStyleLst><a:lnStyleLst><a:ln w="9525"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln></a:lnStyleLst><a:effectStyleLst><a:effectStyle><a:effectLst/></a:effectStyle></a:effectStyleLst><a:bgFillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:bgFillStyleLst></a:fmtScheme>'
            .'</a:themeElements></a:theme>';
    }

    private function slideMasterXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sldMaster xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree></p:cSld>'
            .'<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/>'
            .'<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>'
            .'</p:sldMaster>';
    }

    private function slideLayoutXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sldLayout xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" type="blank" preserve="1">'
            .'<p:cSld name="Blank"><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree></p:cSld>'
            .'<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr>'
            .'</p:sldLayout>';
    }
}
