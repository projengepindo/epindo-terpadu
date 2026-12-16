<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\EngAiQuery;
use App\Models\EngAiSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class EngAiReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_export_eng_ai_report_as_pptx_and_pdf(): void
    {
        $user = User::factory()->create([
            'role' => Role::DepartmentHead,
            'is_active' => true,
        ]);

        $session = EngAiSession::create([
            'user_id' => $user->id,
            'title' => 'Analisis Line PZ6',
            'line_context' => 'PZ6',
            'last_activity_at' => now(),
        ]);

        $query = EngAiQuery::create([
            'session_id' => $session->id,
            'user_id' => $user->id,
            'question' => 'Buatkan laporan 8D standar industri dan PPT untuk kenaikan NG Line PZ6',
            'answer' => <<<MD
## 1. Executive Summary
- NG loading Line PZ6 Desember 2026 mencapai 0.85% (target <= 0.50%).
- Fokus utama pada kontrol pH chromate dan filtrasi bak plating.

## 2. Root Cause Analysis (4M1E)
- Method: Interval ganti filter plating terlambat 2 hari.
- Machine: Pompa dosing chromate mengalami drift aliran -12%.

## 3. Corrective & Preventive Action
- Kalibrasi pompa dosing chromate (PIC: Maintenance, Target: 18/12/2026).
- Standarisasi jadwal ganti cartridge filter setiap 7 hari (PIC: Leader PZ6).
MD,
            'retrieved_context' => [
                ['source_type' => 'qcpc', 'title' => 'QCPC Line PZ6 Desember 2026'],
                ['source_type' => 'loading', 'title' => 'Rekap Loading Shift PZ6'],
            ],
            'metadata' => [
                'context' => ['line' => 'PZ6', 'period' => '2026-12'],
            ],
            'model_used' => 'gemini-3.5-flash-lite',
            'answered_at' => now(),
        ]);

        // Export PPTX
        $resPptx = $this->actingAs($user)->get(route('eng-ai.export.pptx', $query));
        $resPptx->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            (string) $resPptx->headers->get('Content-Type')
        );

        // Pastikan file hasil PPTX adalah arsip OpenXML valid dengan slide cover + konten
        $tmpFile = tempnam(sys_get_temp_dir(), 'eng_ai_pptx_test_');
        file_put_contents($tmpFile, $resPptx->getFile()->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmpFile) === true);
        $this->assertNotFalse($zip->locateName('ppt/presentation.xml'));
        $this->assertNotFalse($zip->locateName('ppt/slides/slide1.xml'));
        $this->assertNotFalse($zip->locateName('ppt/slides/slide2.xml'));
        $zip->close();
        @unlink($tmpFile);

        // Export PDF
        $resPdf = $this->actingAs($user)->get(route('eng-ai.export.pdf', $query));
        $resPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $resPdf->headers->get('Content-Type'));

        // Pastikan struktur laporan otomatis mendeteksi diagram Fishbone 4M1E
        $structure = app(\App\Services\EngAi\EngAiReportExportService::class)->buildReportStructure($query);
        $this->assertNotNull($structure['fishbone']);
        $this->assertArrayHasKey('Method', $structure['fishbone']['categories']);
        $this->assertArrayHasKey('Machine', $structure['fishbone']['categories']);
    }

    public function test_other_staff_cannot_export_another_users_query(): void
    {
        $owner = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $other = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);

        $session = EngAiSession::create([
            'user_id' => $owner->id,
            'title' => 'Sesi Pribadi',
            'last_activity_at' => now(),
        ]);

        $query = EngAiQuery::create([
            'session_id' => $session->id,
            'user_id' => $owner->id,
            'question' => 'Ringkasan NG',
            'answer' => '## Ringkasan\n- Data OK.',
            'answered_at' => now(),
        ]);

        $this->actingAs($other)
            ->get(route('eng-ai.export.pptx', $query))
            ->assertForbidden();
    }
}
