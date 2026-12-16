<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * EPI Text-to-Speech service menggunakan Microsoft Edge TTS (edge-tts)
 * dengan suara native Indonesia perempuan: id-ID-GadisNeural (serta
 * en-US-AriaNeural otomatis saat teks dominan berbahasa Inggris).
 *
 * Hasil audio di-cache ke storage/app/epi_tts_cache agar tidak perlu
 * synthesize ulang teks yang sama.
 */
class EpiTtsService
{
    private string $cacheDir;

    // Profil EPI: perempuan usia 25 tahun yang cerdas, ramah, dan supel.
    // Rate & pitch 0% / 0Hz menjaga kualitas neural id-ID-GadisNeural tetap paling alami seperti manusia.
    private const VOICE = 'id-ID-GadisNeural';
    private const VOICE_EN = 'en-US-AriaNeural';
    private const RATE = '+0%';
    private const PITCH = '+0Hz';
    private const VOLUME = '+0%';
    private const STYLE_VERSION = 'natural-warm-v4';

    // Lokasi python.exe untuk Windows Store
    private const PYTHON_STORE_PATH = 'C:\Users\sudad\AppData\Local\Microsoft\WindowsApps\python.exe';

    public function __construct(
        private readonly ?EpiLearningService $learning = null,
    ) {
        $this->cacheDir = storage_path('app/epi_tts_cache');
        File::ensureDirectoryExists($this->cacheDir);
    }

    /**
     * Cek apakah python dan edge-tts tersedia di sistem.
     */
    public function isAvailable(): bool
    {
        $output = shell_exec('cmd /c "python -m edge_tts --version" 2>&1');
        Log::info('EpiTts isAvailable check: output='.var_export($output, true));

        return $output !== null && strpos($output, 'edge-tts') !== false;
    }

    /**
     * Sintesis teks ke MP3 menggunakan suara Indonesia native (GadisNeural)
     * atau en-US-AriaNeural bila teks dominan berbahasa Inggris.
     *
     * @throws \RuntimeException jika gagal sintetis
     */
    public function synthesize(string $text): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
        if ($clean === '') {
            throw new \RuntimeException('Teks kosong tidak dapat disintesis.');
        }

        $voice = $this->isPredominantlyEnglish($clean) ? self::VOICE_EN : self::VOICE;
        if ($voice === self::VOICE) {
            $clean = $this->normalizeForSpeech($clean);
        } else {
            $clean = trim(preg_replace('/[*_`#>|~]+/u', '', $clean));
        }

        $learned = ($this->learning ?? app(EpiLearningService::class))->pronunciations();
        $hash = md5($clean.'|'.$voice.'|'.self::RATE.'|'.self::PITCH.'|'.self::STYLE_VERSION.'|'.md5(json_encode($learned)));
        $outFile = $this->cacheDir.'/'.$hash.'.mp3';

        if (File::exists($outFile) && File::size($outFile) > 1000) {
            return $outFile;
        }

        $tempText = $this->cacheDir.'/tmp_text_'.uniqid().'.txt';
        $tempAudio = $this->cacheDir.'/tmp_audio_'.uniqid().'.mp3';

        try {
            File::put($tempText, $clean);

            $cmd = [
                self::PYTHON_STORE_PATH, '-m', 'edge_tts',
                '--voice', $voice,
                '--rate='.self::RATE,
                '--pitch='.self::PITCH,
                '--volume='.self::VOLUME,
                '--file', $tempText,
                '--write-media', $tempAudio,
            ];

            // Array command (tanpa shell) agar karakter % dan spasi aman di Windows.
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $output = '';
            if (is_resource($proc)) {
                $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
            }

            if (! file_exists($tempAudio) || filesize($tempAudio) < 1000) {
                $err = $output ?? 'unknown error';
                Log::warning('edge-tts output file missing or empty: '.$tempAudio.' | stderr: '.$err);
                throw new \RuntimeException('edge-tts gagal: '.$err);
            }

            File::move($tempAudio, $outFile);

            return $outFile;
        } catch (\Throwable $e) {
            @unlink($tempText);
            @unlink($tempAudio);
            Log::warning('edge-tts Throwable: '.$e->getMessage());
            throw $e;
        } finally {
            @unlink($tempText);
        }
    }

    /**
     * Ubah teks chat agar dibaca natural oleh penyiar Indonesia:
     * hapus markdown/emoji, baca singkatan dan simbol, serta terapkan aturan
     * pelafalan bahasa Inggris (termasuk istilah plating & yang diajarkan user).
     */
    public function normalizeForSpeech(string $text): string
    {
        $text = preg_replace('/[*_`#>|~]+/u', '', $text);
        $text = preg_replace('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $text);
        $text = preg_replace('~https?://\S+~i', 'tautan', $text);

        // Terapkan pelafalan kustom yang diajarkan oleh user terlebih dahulu (kata terpanjang dulu)
        $learned = ($this->learning ?? app(EpiLearningService::class))->pronunciations();
        foreach ($learned as $eng => $phonetic) {
            if ($eng !== '' && $phonetic !== '') {
                $text = preg_replace('/\b'.preg_quote($eng, '/').'\b/iu', $phonetic, $text);
            }
        }

        $map = [
            '/(\d+(?:[.,]\d+)?)\s*%/u' => '$1 persen',
            '/\bdm\s*[²2]\b/iu' => 'desimeter persegi',
            '/\bDM\b/u' => 'desimeter',
            '/\bOEE\b/u' => 'O E E',
            '/\bKPI\b/u' => 'ka pe i',
            '/\bOPAC\b/u' => 'opak',
            '/\bNG\b/u' => 'en ge',
            '/\bQCPC\b/u' => 'ki si pi si',
            '/\bSPP\b/u' => 'es pe pe',
            '/\bCSO\b/u' => 'si es o',
            '/\bERP\b/u' => 'i er pe',
            '/\bPT\b/u' => 'pe te',
            '/\bCBD\b/u' => 'si bi di',
            '/\bISO\b/u' => 'aiso',
            '/\bSOP\b/u' => 'es o pe',
            '/\bPPM\b/u' => 'pi pi em',
            '/\bMTBF\b/u' => 'em te be ef',
            '/\bMTTR\b/u' => 'em te te er',
            '/\bSLA\b/u' => 'es el a',
            '/\bWWTP\b/u' => 'we we te pe',
            '/\bAPD\b/u' => 'a pe de',
            '/\bHIRADC\b/u' => 'hiradsi',
            '/\bB3\b/u' => 'be tiga',
            '/\s*&\s*/u' => ' dan ',
            '~\s*/\s*~u' => ' per ',
            '/\s*[→➜]\s*/u' => ', ',
            '/\s+[-–—]\s+/u' => ', ',
            // Istilah plating, kimia, & warna (pelafalan Inggris alami di dalam kalimat Indonesia)
            '/\bchromate\b/iu' => 'kromeit',
            '/\bchromating\b/iu' => 'kromeiting',
            '/\byellow\b/iu' => 'yelou',
            '/\bblack\b/iu' => 'blek',
            '/\bblue\b/iu' => 'blu',
            '/\bclear\b/iu' => 'klir',
            '/\bwhite\b/iu' => 'wait',
            '/\bolive\b/iu' => 'olif',
            '/\bsealing\b/iu' => 'siling',
            '/\bsealer\b/iu' => 'siler',
            '/\bpassivation\b/iu' => 'pasiveisyen',
            '/\bpassivate\b/iu' => 'pasiveit',
            '/\btrivalent\b/iu' => 'traivalent',
            '/\bhexavalent\b/iu' => 'heksavalent',
            '/\bbrightener\b/iu' => 'braitener',
            '/\bcarrier\b/iu' => 'kerier',
            '/\badditive\b/iu' => 'editif',
            '/\bwetting\b/iu' => 'weting',
            '/\bdegreasing\b/iu' => 'digrising',
            '/\bdegreaser\b/iu' => 'digriser',
            '/\bpickling\b/iu' => 'pikling',
            '/\bactivation\b/iu' => 'aktiveisyen',
            '/\belectroclean(?:ing)?\b/iu' => 'elektroklin',
            '/\brinsing\b/iu' => 'rinsing',
            '/\brinse\b/iu' => 'rins',
            '/\bdrag\s*out\b/iu' => 'dreg aut',
            '/\balkaline\b/iu' => 'alkalain',
            '/\bacid\b/iu' => 'esid',
            '/\bcyanide\b/iu' => 'sayanait',
            '/\belectroless\b/iu' => 'elektroles',
            '/\bthickness\b/iu' => 'tiknes',
            '/\bcorrosion\b/iu' => 'korosyen',
            '/\bsalt\s*spray\b/iu' => 'solt sprei',
            '/\bpeeling\b/iu' => 'piling',
            '/\broughness\b/iu' => 'rafnes',
            '/\bpitting\b/iu' => 'piting',
            '/\bfinish\s+good\b/iu' => 'finis gud',
            '/\bcost\s+down\b/iu' => 'kos daun',
            '/\blead\s+time\b/iu' => 'lid taim',
            '/\bcycle\s+time\b/iu' => 'saikel taim',
            '/\bcheck\s*sheet\b/iu' => 'cek sit',
            '/\btake\s*time\b/iu' => 'tek taim',
            '/\bhard\s*chrome\b/iu' => 'hard krom',
            '/\bstop\s*line\b/iu' => 'stop lain',
            '/\bcarry[\s-]*over\b/iu' => 'keri over',
            '/\bmaster\s+schedule\b/iu' => 'master skejul',
            '/\bschedule\b/iu' => 'skejul',
            '/\breschedule\b/iu' => 'riskejul',
            '/\bmachine\b/iu' => 'mesin',
            '/\bchiller\b/iu' => 'ciler',
            '/\brectifier\b/iu' => 'rektifaier',
            '/\bblower\b/iu' => 'blouer',
            '/\bpump\b/iu' => 'pam',
            '/\bheater\b/iu' => 'hiter',
            '/\bvalve\b/iu' => 'valf',
            '/\bgauge\b/iu' => 'geij',
            '/\boverhaul\b/iu' => 'overhol',
            '/\bbreakdown\b/iu' => 'brekdaun',
            '/\bspare\s*part\b/iu' => 'sperpart',
            '/\bpreventive\b/iu' => 'priventif',
            '/\bcorrective\b/iu' => 'korektif',
            '/\bpredictive\b/iu' => 'prediktif',
            '/\bchrome\b/iu' => 'krom',
            '/\bzinc\b/iu' => 'zing',
            '/\bnickel\b/iu' => 'nikel',
            '/\bcopper\b/iu' => 'kaper',
            '/\bguide\b/iu' => 'gaid',
            '/\bsurface\b/iu' => 'serfes',
            '/\bqueue\b/iu' => 'kyu',
            '/\bthroughput\b/iu' => 'truput',
            '/\bracking\b/iu' => 'reking',
            '/\brack\b/iu' => 'rek',
            '/\bbarrel\b/iu' => 'berel',
            '/\bplating\b/iu' => 'pleting',
            '/\bcoating\b/iu' => 'koting',
            '/\belectroplating\b/iu' => 'elektropleting',
            '/\btroubleshooting\b/iu' => 'trabelsuting',
            '/\bdowntime\b/iu' => 'daun taim',
            '/\bovertime\b/iu' => 'overtaim',
            '/\boverdue\b/iu' => 'overdyu',
            '/\bforecast\b/iu' => 'forkes',
            '/\binvoice\b/iu' => 'invois',
            '/\brevenue\b/iu' => 'revenyu',
            '/\bbudget\b/iu' => 'bajet',
            '/\bmaintenance\b/iu' => 'meintenens',
            '/\bavailability\b/iu' => 'eveilebiliti',
            '/\bperformance\b/iu' => 'performens',
            '/\bquality\b/iu' => 'kwaliti',
            '/\bdelivery\b/iu' => 'deliveri',
            '/\bincoming\b/iu' => 'inkaming',
            '/\btracking\b/iu' => 'treking',
            '/\btrace\b/iu' => 'treis',
            '/\bdashboard\b/iu' => 'dasbord',
            '/\breport\b/iu' => 'riport',
            '/\bupdate\b/iu' => 'apdet',
            '/\bupload\b/iu' => 'aplod',
            '/\bdownload\b/iu' => 'daunlod',
            '/\bexport\b/iu' => 'eksport',
            '/\bbypass\b/iu' => 'baipas',
            '/\bheadset\b/iu' => 'hedset',
            '/\bserver\b/iu' => 'serfer',
            '/\bbrowser\b/iu' => 'brauser',
            '/\bonline\b/iu' => 'onlain',
            '/\boffline\b/iu' => 'oflain',
            '/\bnear\s+miss\b/iu' => 'nir mis',
            '/\bsafety\b/iu' => 'seifti',
            '/\bwastewater\b/iu' => 'weistwoter',
            '/\bsludge\b/iu' => 'slaj',
            '/\baudit\b/iu' => 'odit',
            '/\bcompliance\b/iu' => 'komplaiens',
            '/\bactual\b/iu' => 'ekcual',
            '/\bachievement\b/iu' => 'ecivmen',
            '/\bpolicy\b/iu' => 'polisi',
            '/\bchallenge\b/iu' => 'celenj',
            '/\breject\b/iu' => 'rijek',
            '/\brework\b/iu' => 'riwerk',
            '/\bclaim\b/iu' => 'kleim',
            '/\boutflow\b/iu' => 'autflou',
            '/\bcustomer\b/iu' => 'kastemer',
            '/\bsupplier\b/iu' => 'suplaier',
            '/\bpurchasing\b/iu' => 'purcesing',
            '/\bfinance\b/iu' => 'fainens',
            '/\bmargin\b/iu' => 'marjin',
            '/\bcash\s+flow\b/iu' => 'kes flou',
            '/\btraining\b/iu' => 'treining',
            '/\bskill\s+matrix\b/iu' => 'skil matriks',
            '/\bappraisal\b/iu' => 'epreisal',
            '/\bsuggestion\b/iu' => 'sajesyen',
            '/\bengagement\b/iu' => 'engeijmen',
            '/\bturnover\b/iu' => 'ternover',
            '/\babsenteeism\b/iu' => 'ebsentiisem',
            '/\btrial\b/iu' => 'traial',
            '/\bsample\b/iu' => 'sempel',
            '/\bapproval\b/iu' => 'apruval',
            '/\bwarning\b/iu' => 'worning',
            '/\bbackup\b/iu' => 'bekap',
            '/\bnetwork\b/iu' => 'netwerk',
            '/\bdatabase\b/iu' => 'deitabeis',
            '/\bhardware\b/iu' => 'hardwer',
            '/\bsoftware\b/iu' => 'softwer',
            '/\bbottleneck\b/iu' => 'botelnek',
            '/\bshortage\b/iu' => 'syortej',
            '/\bbacklog\b/iu' => 'beklog',
            '/\binventory\b/iu' => 'inventori',
            '/\breview\b/iu' => 'rivyu',
            '/\bsummary\b/iu' => 'sameri',
            '/\bdetail\b/iu' => 'diteil',
            '/\bissue\b/iu' => 'isyu',
            '/\bFG\b/u' => 'finis gud',
        ];
        $text = preg_replace(array_keys($map), array_values($map), $text);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Deteksi apakah teks dominan berbahasa Inggris agar dibaca dengan suara English native.
     */
    private function isPredominantlyEnglish(string $text): bool
    {
        $en = preg_match_all('/\b(the|is|are|was|were|what|how|why|when|where|which|with|from|this|that|have|has|will|can|could|should|would|about|please|thank|hello|good|morning|afternoon)\b/i', $text);
        $id = preg_match_all('/\b(yang|dan|di|ke|dari|untuk|ini|itu|adalah|dengan|pada|atau|tidak|bisa|akan|sudah|belum|bagaimana|apa|kenapa|berapa|siapa|bulan|hari|selamat)\b/i', $text);

        return $en >= 3 && $en > $id * 2;
    }

    /**
     * Hapus cache TTS yang lebih lama dari $hours jam.
     */
    public function gcCache(int $hours = 24): int
    {
        $deleted = 0;
        $cutoff = time() - ($hours * 3600);

        foreach (File::files($this->cacheDir) as $file) {
            if ($file->getMTime() < $cutoff) {
                @unlink($file->getPathname());
                $deleted++;
            }
        }

        return $deleted;
    }
}
