<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

class ViewAssetsAreLocalTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Aplikasi harus berjalan tanpa internet: setiap aset yang dirujuk view harus ada di public/.
     */
    public function test_every_literal_asset_reference_points_to_an_existing_public_file(): void
    {
        $missing = [];

        foreach ($this->bladeFiles() as $file) {
            preg_match_all('/asset\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $file->getContents(), $matches);

            foreach ($matches[1] as $path) {
                if (! File::exists(public_path($path))) {
                    $missing[] = $file->getRelativePathname().' -> '.$path;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * Tidak boleh ada tag atau konfigurasi di view yang meminta resource dari host luar.
     */
    public function test_views_do_not_reference_external_resources(): void
    {
        $pattern = '#(<(script|link|img|iframe|source)\b[^>]*\s(src|href)\s*=\s*[\'"]?(https?:)?//)'
            .'|("url"\s*:\s*"(https?:)?//)'
            .'|(workerSrc\s*=\s*["\']https?://)'
            .'|(@import\s+url\(\s*[\'"]?(https?:)?//)#i';

        $offenders = [];

        foreach ($this->bladeFiles() as $file) {
            if (preg_match($pattern, $file->getContents())) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_rendered_pages_load_resources_only_from_the_application_host(): void
    {
        $appHost = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $appPort = parse_url((string) config('app.url'), PHP_URL_PORT);
        $allowedHosts = array_values(array_filter([
            $appHost,
            $appPort ? "{$appHost}:{$appPort}" : null,
        ]));

        $pages = [
            'login' => $this->get(route('login')),
            'cbd' => $this->actingAs(User::factory()->create(['is_active' => true, 'role' => Role::SuperAdmin]))->get(route('cbd.index')),
        ];

        foreach ($pages as $name => $response) {
            $response->assertOk();

            preg_match_all(
                '#<(?:script|link|img|iframe|source)\b[^>]*\s(?:src|href)\s*=\s*[\'"]?(?:https?:)?//([^/"\'\s>]+)#i',
                $response->getContent(),
                $matches,
            );

            $foreignHosts = array_values(array_unique(array_diff($matches[1], $allowedHosts)));

            $this->assertSame([], $foreignHosts, "Halaman {$name} memuat resource dari host lain.");
        }

        if (File::exists(public_path('build/fonts-manifest.json'))) {
            $pages['login']->assertSee('@font-face', escape: false);
        }
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function bladeFiles(): iterable
    {
        return File::allFiles(resource_path('views'));
    }
}
