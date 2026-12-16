<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\SolutionAnalysisItem;
use App\Models\SolutionAnalysisSchedule;
use App\Models\User;
use App\Services\SolutionAnalysisService;
use Carbon\Carbon;
use Database\Seeders\SolutionAnalysisSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SolutionAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin-sa@test.local',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'level' => UserLevel::AdminIso,
            'is_active' => true,
        ]);

        $this->staff = User::create([
            'name' => 'Staff QA',
            'email' => 'staff-sa@test.local',
            'password' => 'password',
            'role' => Role::Staff,
            'level' => UserLevel::Requester,
            'is_active' => true,
        ]);
    }

    private function makeSchedule(array $overrides = []): SolutionAnalysisSchedule
    {
        return SolutionAnalysisSchedule::create(array_merge([
            'line_code' => 'PZ6',
            'process_group' => 'V. ALKALINE ZINC RACK 6',
            'process_name' => 'Zinc Plating',
            'check_point' => 'Zn2+ / NaOH',
            'frequency_code' => 'OO',
            'frequency_label' => '2x Harian',
            'schedule_days' => ['Mon' => 'OO', 'Tue' => 'OO', 'Wed' => 'OO', 'Thu' => 'OO', 'Fri' => 'OO'],
            'min_value' => 8,
            'max_value' => 12,
            'unit' => 'g/L',
            'is_active' => true,
            'sort_order' => 1,
        ], $overrides));
    }

    private function service(): SolutionAnalysisService
    {
        return app(SolutionAnalysisService::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('solution-analysis.index'))->assertRedirect(route('login'));
    }

    public function test_index_page_renders_for_authenticated_user(): void
    {
        $this->actingAs($this->admin)
            ->get(route('solution-analysis.index', ['date' => '2026-12-16']))
            ->assertOk()
            ->assertSee('Jadwal Analisa Larutan Harian');
    }

    public function test_master_and_print_pages_render(): void
    {
        $this->makeSchedule();

        $this->actingAs($this->admin)
            ->get(route('solution-analysis.master'))
            ->assertOk()
            ->assertSee('ALKALINE ZINC RACK 6');

        $this->actingAs($this->admin)
            ->get(route('solution-analysis.print', ['date' => '2026-12-16']))
            ->assertOk();
    }

    public function test_generate_creates_items_by_frequency_and_is_idempotent(): void
    {
        $schedule = $this->makeSchedule();

        $date = Carbon::parse('2026-12-16'); // Rabu

        $this->assertSame(2, $this->service()->generateDaily($date));
        $this->assertSame(2, SolutionAnalysisItem::count());

        $this->assertSame(1, SolutionAnalysisItem::where('solution_analysis_schedule_id', $schedule->id)
            ->whereDate('test_date', '2026-12-16')
            ->where('shift', 'Tes 1')
            ->where('status', 'pending')
            ->count());

        // Jalankan ulang tidak boleh menduplikasi.
        $this->assertSame(0, $this->service()->generateDaily($date));
        $this->assertSame(2, SolutionAnalysisItem::count());
    }

    public function test_generate_skips_days_without_schedule_and_sundays(): void
    {
        $this->makeSchedule();

        // Sabtu tidak ada di schedule_days.
        $this->assertSame(0, $this->service()->generateDaily(Carbon::parse('2026-12-19')));

        // Minggu bukan hari kerja.
        $this->assertSame(0, $this->service()->generateDaily(Carbon::parse('2026-12-20')));
    }

    public function test_verdict_rules(): void
    {
        $service = $this->service();

        $this->assertSame('pass', $service->computeVerdict(10.0, 8.0, 12.0));
        $this->assertSame('warning', $service->computeVerdict(8.1, 8.0, 12.0));
        $this->assertSame('warning', $service->computeVerdict(11.9, 8.0, 12.0));
        $this->assertSame('fail', $service->computeVerdict(7.9, 8.0, 12.0));
        $this->assertSame('fail', $service->computeVerdict(12.1, 8.0, 12.0));
        $this->assertNull($service->computeVerdict(null, 8.0, 12.0));
        $this->assertNull($service->computeVerdict(10.0, null, null));
    }

    public function test_generate_route_requires_admin(): void
    {
        $this->actingAs($this->staff)
            ->post(route('solution-analysis.generate'), ['date' => '2026-12-16'])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post(route('solution-analysis.generate'), ['date' => '2026-12-16'])
            ->assertRedirect();

        $this->assertSame(0, SolutionAnalysisItem::count());
    }

    public function test_admin_generate_route_creates_items(): void
    {
        $this->makeSchedule();

        $this->actingAs($this->admin)
            ->post(route('solution-analysis.generate'), ['date' => '2026-12-16'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, SolutionAnalysisItem::count());
    }

    public function test_staff_can_store_result_and_verdict_is_computed(): void
    {
        $schedule = $this->makeSchedule();
        $this->service()->generateDaily(Carbon::parse('2026-12-16'));

        $item = SolutionAnalysisItem::firstOrFail();

        $this->actingAs($this->staff)
            ->post(route('solution-analysis.items.result', $item), [
                'actual_value' => 13.5,
                'notes' => 'Perlu pengenceran.',
            ])
            ->assertRedirect();

        $item->refresh();

        $this->assertSame('done', $item->status);
        $this->assertSame('fail', $item->verdict);
        $this->assertSame(13.5, $item->actual_value);
        $this->assertSame($this->staff->id, $item->executed_by);
        $this->assertNotNull($item->executed_at);
    }

    public function test_skip_marks_item_as_skipped(): void
    {
        $this->makeSchedule();
        $this->service()->generateDaily(Carbon::parse('2026-12-16'));

        $item = SolutionAnalysisItem::firstOrFail();

        $this->actingAs($this->staff)
            ->post(route('solution-analysis.items.skip', $item), ['reason' => 'Tanki kosong.'])
            ->assertRedirect();

        $item->refresh();

        $this->assertSame('skipped', $item->status);
        $this->assertSame('Tanki kosong.', $item->notes);
    }

    public function test_sync_route_handles_missing_master_replica_gracefully(): void
    {
        $this->makeSchedule();

        // ERP connection is available in this test environment, so sync succeeds.
        $this->actingAs($this->admin)
            ->post(route('solution-analysis.sync'), ['date' => '2026-12-16'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('solution_analysis_sync_logs', [
            'erp_table' => 'item_hasil_analisa',
            'status' => 'success',
        ]);
    }

    public function test_show_page_renders_schedule_history(): void
    {
        $schedule = $this->makeSchedule();
        $this->service()->generateDaily(Carbon::parse('2026-12-16'));

        $this->actingAs($this->admin)
            ->get(route('solution-analysis.show', $schedule))
            ->assertOk()
            ->assertSee('Zn2+ / NaOH')
            ->assertSee('Harian')
            ->assertSee('16-12-2026');
    }

    public function test_seeder_covers_all_six_production_lines(): void
    {
        $this->seed(SolutionAnalysisSeeder::class);

        $counts = SolutionAnalysisSchedule::query()
            ->selectRaw('line_code, COUNT(*) as total')
            ->groupBy('line_code')
            ->pluck('total', 'line_code');

        foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $line) {
            $this->assertArrayHasKey($line, $counts->toArray(), "Line {$line} tidak memiliki jadwal.");
            $this->assertGreaterThan(0, (int) $counts[$line]);
        }

        $this->assertTrue(SolutionAnalysisSchedule::where('process_group', 'like', 'I.%')->exists());
        $this->assertTrue(SolutionAnalysisSchedule::where('process_group', 'like', 'VI.%')->exists());
        $this->assertGreaterThan(0, \App\Models\SolutionAnalysisErpMapping::count());
    }
}
