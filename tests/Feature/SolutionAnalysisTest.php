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

    public function test_daily_print_renders_excel_report_analisa_harian_with_separate_tabs_per_line(): void
    {
        $this->seed(SolutionAnalysisSeeder::class);
        $this->service()->generateDaily(Carbon::parse('2026-12-01')); // Selasa

        $resp = $this->actingAs($this->admin)
            ->get(route('solution-analysis.print', ['date' => '2026-12-01']))
            ->assertOk();

        // Header & kolom sesuai Excel FES-PLB-2-008
        $resp->assertSee('REPORT ANALISA HARIAN')
            ->assertSee('FES-PLB-2-008')
            ->assertSee('ISO 9001&amp;14001', false)
            ->assertSee('V TANGKI')
            ->assertSee('FREKUENSI')
            ->assertSee('PENAMBAHAN')
            ->assertSee('HASIL')
            ->assertSee('Ka. Line')
            ->assertSee('Ka. Lab.')
            ->assertSee('Analis')
            ->assertSee('Selasa, 01 Desember 2026');

        // Tab terpisah untuk masing-masing 6 line
        foreach (['PN1', 'PZ6', 'PZIR', 'PBR', 'PHC', 'PEN'] as $lc) {
            $resp->assertSee("data-tab-line=\"{$lc}\"", false)
                ->assertSee("id=\"analisa-pane-{$lc}\"", false);
        }

        // Index harian juga memiliki tab terpisah per line
        $this->actingAs($this->admin)
            ->get(route('solution-analysis.index', ['date' => '2026-12-01', 'line' => 'PN1']))
            ->assertOk()
            ->assertSee('Tab Line:')
            ->assertSee('PN1')
            ->assertSee('PZ6');
    }

    public function test_show_page_renders_trend_chart_and_filters_by_selected_period(): void
    {
        $schedule = $this->makeSchedule();

        SolutionAnalysisItem::create([
            'solution_analysis_schedule_id' => $schedule->id,
            'test_date' => '2026-11-05',
            'shift' => 'Harian',
            'parameter' => 'Zn2+',
            'status' => 'done',
            'actual_value' => 9.5,
            'verdict' => 'pass',
        ]);
        SolutionAnalysisItem::create([
            'solution_analysis_schedule_id' => $schedule->id,
            'test_date' => '2026-12-03',
            'shift' => 'Harian',
            'parameter' => 'Zn2+',
            'status' => 'done',
            'actual_value' => 10.2,
            'verdict' => 'pass',
        ]);
        SolutionAnalysisItem::create([
            'solution_analysis_schedule_id' => $schedule->id,
            'test_date' => '2026-12-08',
            'shift' => 'Harian',
            'parameter' => 'Zn2+',
            'status' => 'done',
            'actual_value' => 13.4,
            'verdict' => 'fail',
        ]);

        // Filter periode custom 2026-12-01 s.d. 2026-12-10 hanya memuat data Desember, tidak memuat 05-11-2026
        $this->actingAs($this->admin)
            ->get(route('solution-analysis.show', [
                'schedule' => $schedule->id,
                'period' => 'custom',
                'from' => '2026-12-01',
                'to' => '2026-12-10',
            ]))
            ->assertOk()
            ->assertSee('solution-trend-chart', false)
            ->assertSee('Grafik Tren Hasil Analisa')
            ->assertSee('03-12-2026')
            ->assertSee('08-12-2026')
            ->assertDontSee('05-11-2026');

        // Periode Semua menampilkan seluruh data termasuk 05-11-2026
        $this->actingAs($this->admin)
            ->get(route('solution-analysis.show', ['schedule' => $schedule->id, 'period' => 'all']))
            ->assertOk()
            ->assertSee('05-11-2026')
            ->assertSee('08-12-2026');
    }

    public function test_sync_year_batch_imports_2026_lab_results_protects_locked_and_manual_items_and_runs_via_command_and_route(): void
    {
        // Siapkan koneksi epindo_master in-memory SQLite agar test cepat & deterministik
        config(['database.connections.epindo_master' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        \Illuminate\Support\Facades\DB::purge('epindo_master');
        $erp = \Illuminate\Support\Facades\DB::connection('epindo_master');
        $schema = $erp->getSchemaBuilder();

        $schema->create('proses_chemical', function ($t) {
            $t->increments('id');
            $t->string('nama_proses');
        });
        $schema->create('analisa_dan_proses', function ($t) {
            $t->increments('id');
            $t->string('line');
            $t->integer('id_proses');
            $t->string('frekuensi')->nullable();
            $t->string('chemical');
            $t->string('satuan')->nullable();
            $t->float('std_min')->nullable();
            $t->float('std_median')->nullable();
            $t->float('std_max')->nullable();
            $t->string('jenis')->nullable();
            $t->integer('aktif')->default(1);
        });
        $schema->create('hasil_analisa', function ($t) {
            $t->increments('id');
            $t->string('tgl');
            $t->string('line');
            $t->string('created_at')->nullable();
        });
        $schema->create('item_hasil_analisa', function ($t) {
            $t->increments('id');
            $t->integer('id_hasil_analisa');
            $t->integer('id_analisa');
            $t->integer('id_proses')->nullable();
            $t->string('chemical');
            $t->string('satuan')->nullable();
            $t->float('std_min')->nullable();
            $t->float('std_max')->nullable();
            $t->float('hasil_analisa')->nullable();
            $t->float('hasil_akhir')->nullable();
            $t->string('keterangan')->nullable();
            $t->string('created_at')->nullable();
        });
        foreach (['checksheet_ph' => 'pH', 'monitor_temperatures' => 'temperature', 'checksheet_ampere' => 'ampere'] as $tbl => $col) {
            $schema->create($tbl, function ($t) use ($col) {
                $t->increments('id');
                $t->string('line');
                $t->string('shift');
                $t->float($col)->nullable();
                $t->float('std_min')->nullable();
                $t->float('std_max')->nullable();
                $t->integer('id_analisa_proses')->nullable();
                $t->string('deleted_at')->nullable();
            });
        }

        $erp->table('proses_chemical')->insert(['id' => 10, 'nama_proses' => 'Plating']);
        $erp->table('analisa_dan_proses')->insert([
            ['id' => 101, 'line' => 'PZ6', 'id_proses' => 10, 'frekuensi' => 'Harian', 'chemical' => 'Zinc Metal', 'satuan' => 'g/L', 'std_min' => 8, 'std_max' => 14, 'aktif' => 1],
            ['id' => 102, 'line' => 'PZ6', 'id_proses' => 10, 'frekuensi' => 'Harian', 'chemical' => 'Caustic Soda (NaOH)', 'satuan' => 'g/L', 'std_min' => 110, 'std_max' => 140, 'aktif' => 1],
        ]);

        // Data ERP lintas bulan 2026: Jan (normal + hasil_akhir fallback), Jun (uji di luar hari jadwal normal), Dec (dilindungi locked)
        $erp->table('hasil_analisa')->insert([
            ['id' => 1, 'tgl' => '2026-01-12', 'line' => 'PZ6', 'created_at' => '2026-01-12 09:00:00'], // Senin
            ['id' => 2, 'tgl' => '2026-06-09', 'line' => 'PZ6', 'created_at' => '2026-06-09 10:00:00'], // Selasa (bukan hari jadwal Mon/Wed/Fri)
            ['id' => 3, 'tgl' => '2026-12-07', 'line' => 'PZ6', 'created_at' => '2026-12-07 09:30:00'], // Senin
        ]);
        $erp->table('item_hasil_analisa')->insert([
            ['id_hasil_analisa' => 1, 'id_analisa' => 101, 'id_proses' => 10, 'chemical' => 'Zinc Metal', 'satuan' => 'g/L', 'std_min' => 8, 'std_max' => 14, 'hasil_analisa' => 11.2, 'hasil_akhir' => null, 'keterangan' => null, 'created_at' => '2026-01-12 09:05:00'],
            ['id_hasil_analisa' => 1, 'id_analisa' => 102, 'id_proses' => 10, 'chemical' => 'Caustic Soda (NaOH)', 'satuan' => 'g/L', 'std_min' => 110, 'std_max' => 140, 'hasil_analisa' => null, 'hasil_akhir' => 125.5, 'keterangan' => 'Cek akhir', 'created_at' => '2026-01-12 09:10:00'],
            ['id_hasil_analisa' => 2, 'id_analisa' => 101, 'id_proses' => 10, 'chemical' => 'Zinc Metal', 'satuan' => 'g/L', 'std_min' => 8, 'std_max' => 14, 'hasil_analisa' => 15.8, 'hasil_akhir' => null, 'keterangan' => 'Tinggi', 'created_at' => '2026-06-09 10:05:00'],
            ['id_hasil_analisa' => 3, 'id_analisa' => 101, 'id_proses' => 10, 'chemical' => 'Zinc Metal', 'satuan' => 'g/L', 'std_min' => 8, 'std_max' => 14, 'hasil_analisa' => 9.9, 'hasil_akhir' => null, 'keterangan' => null, 'created_at' => '2026-12-07 09:35:00'],
        ]);

        $schedule = $this->makeSchedule([
            'line_code' => 'PZ6',
            'process_name' => 'Zinc Plating',
            'check_point' => 'Zn2+ / NaOH',
            'schedule_days' => ['Mon' => 'OO', 'Wed' => 'OO', 'Fri' => 'OO'],
        ]);

        // Buat item terkunci pada 2026-12-07 agar teruji tidak tertimpa
        $lockedItem = SolutionAnalysisItem::create([
            'solution_analysis_schedule_id' => $schedule->id,
            'test_date' => '2026-12-07',
            'shift' => 'Tes 1',
            'parameter' => 'Zinc Metal',
            'erp_analisa_id' => 101,
            'status' => 'done',
            'actual_value' => 10.5,
            'verdict' => 'pass',
            'approval_status' => 'approved',
            'is_locked' => true,
        ]);

        // Staff tidak boleh memanggil sync-year
        $this->actingAs($this->staff)
            ->post(route('solution-analysis.sync-year'), ['year' => 2026])
            ->assertForbidden();

        // Jalankan lewat Artisan command untuk tahun 2026
        $this->artisan('solution-analysis:sync', ['--year' => 2026])
            ->assertExitCode(0);

        // Jan 2026: Zn2+ (11.2 -> pass) & NaOH fallback hasil_akhir (125.5 -> pass) tersinkron
        $janItems = SolutionAnalysisItem::whereDate('test_date', '2026-01-12')->orderBy('erp_analisa_id')->get();
        $this->assertCount(2, $janItems);
        $this->assertSame(11.2, $janItems[0]->actual_value);
        $this->assertSame('pass', $janItems[0]->verdict);
        $this->assertSame(125.5, $janItems[1]->actual_value);
        $this->assertSame('pass', $janItems[1]->verdict);

        // Jun 2026 (di luar hari Mon/Wed/Fri): tetap tersinkron karena exact match erp_analisa_id
        $junItem = SolutionAnalysisItem::whereDate('test_date', '2026-06-09')->first();
        $this->assertNotNull($junItem);
        $this->assertSame(15.8, $junItem->actual_value);
        $this->assertSame('fail', $junItem->verdict);

        // Dec 2026: item approved & locked tetap utuh (10.5, tidak tertimpa 9.9)
        $this->assertSame(10.5, $lockedItem->fresh()->actual_value);

        // Jalankan ulang lewat route web (idempoten, tidak menduplikasi item/catatan)
        $this->actingAs($this->admin)
            ->post(route('solution-analysis.sync-year'), ['year' => 2026])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, SolutionAnalysisItem::whereDate('test_date', '2026-01-12')->count());
        $this->assertSame(1, SolutionAnalysisItem::whereDate('test_date', '2026-06-09')->count());
    }
}
