<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HrdPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_hrd_page_renders_every_tab_with_replica_employees(): void
    {
        $this->makeReplicaKaryawan();
        $admin = $this->makeSuperAdmin();

        foreach (['employees', 'attendance', 'leave-overtime', 'development'] as $tab) {
            $this->actingAs($admin)
                ->get(route('hrd.index', ['tab' => $tab, 'year' => 2026, 'month' => 12]))
                ->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('hrd.index', ['tab' => 'employees', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('ALAMSYAH LUBIS');
    }

    public function test_period_defaults_to_the_current_year_and_month(): void
    {
        $this->travelTo(Carbon::create(2026, 3, 15, 10));
        $this->makeReplicaKaryawan();
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)
            ->get(route('hrd.index'))
            ->assertOk()
            ->assertViewHas('year', 2026)
            ->assertViewHas('month', 3);
    }

    public function test_employee_contracts_ending_within_thirty_days_are_reported(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 18, 10));
        $this->makeReplicaKaryawan([
            'nama' => 'KONTRAK AKAN HABIS',
            'tgl_berakhir_kontrak' => '2026-12-28',
        ]);
        $admin = $this->makeSuperAdmin();

        $analysis = $this->actingAs($admin)
            ->get(route('hrd.index', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->viewData('analysis');

        $this->assertTrue(
            collect($analysis)->contains(fn (string $line): bool => str_contains($line, 'KONTRAK AKAN HABIS')),
        );
    }

    public function test_employee_list_is_cached_for_the_hrd_page(): void
    {
        $this->makeReplicaKaryawan();
        $admin = $this->makeSuperAdmin();

        $this->assertFalse(Cache::has('hrd.karyawan_all'));

        $this->actingAs($admin)->get(route('hrd.index', ['year' => 2026, 'month' => 12]))->assertOk();

        $this->assertTrue(Cache::has('hrd.karyawan_all'));
    }

    private function makeReplicaKaryawan(array $overrides = []): void
    {
        Schema::connection(MasterReplica::connection()->getName())->create('karyawan_all', function ($table): void {
            $table->id();
            $table->string('nik')->nullable();
            $table->string('nama');
            $table->string('no_hp')->nullable();
            $table->date('tgl_lahir')->nullable();
            $table->string('divisi')->nullable();
            $table->string('sub_departemen')->nullable();
            $table->string('jabatan')->nullable();
            $table->string('posisi')->nullable();
            $table->string('lane')->nullable();
            $table->string('status')->nullable();
            $table->string('keterangan')->nullable();
            $table->date('waktu_bergabung')->nullable();
            $table->date('tgl_mulai_kontrak')->nullable();
            $table->date('tgl_berakhir_kontrak')->nullable();
            $table->integer('cuti_total')->nullable();
            $table->integer('cuti_terpakai')->nullable();
            $table->integer('cuti_sisa')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        MasterReplica::connection()->table('karyawan_all')->insert(array_merge([
            'nik' => '1001',
            'nama' => 'ALAMSYAH LUBIS',
            'divisi' => 'PRODUKSI',
            'lane' => 'PBR',
            'jabatan' => 'SUPERVISOR',
            'keterangan' => 'AKTIF',
            'waktu_bergabung' => '2020-01-01',
            'cuti_total' => 12,
            'cuti_terpakai' => 0,
            'cuti_sisa' => 12,
        ], $overrides));
    }

    private function makeSuperAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin',
            'email' => 'admin.hrd@test.local',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);
    }
}
