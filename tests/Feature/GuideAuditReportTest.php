<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuideAuditReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_before_downloading_the_audit_report(): void
    {
        $this->get(route('guide.audit-report'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_downloads_the_audit_report_as_pdf(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]))
            ->get(route('guide.audit-report'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('EPINDO-Laporan-Audit.pdf');
    }

    public function test_audit_report_is_not_stored_in_the_public_directory(): void
    {
        $this->assertFileDoesNotExist(public_path('audit/EPINDO-Laporan-Audit.pdf'));
        $this->assertFileExists(base_path('docs/audit/EPINDO-Laporan-Audit.pdf'));
    }
}
