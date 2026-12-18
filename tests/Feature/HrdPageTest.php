<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Support\MasterReplica;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function makeReplicaKaryawan(): void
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

        MasterReplica::connection()->table('karyawan_all')->insert([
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
        ]);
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
