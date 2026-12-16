<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\ProductionLineSupervisor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sinkronisasi data Manpower (Kepala Divisi, Kepala Departemen, Kepala Line / Supervisor,
 * dan nama Staff) dari master HRD `project_epindo.karyawan_all` (status AKTIF).
 *
 * Aturan khusus Line Produksi:
 *   Supervisor = Kepala Line Produksi = Kepala Line.
 */
class HrdManpowerSyncService
{
    /**
     * Jalankan sinkronisasi penuh dari HRD `project_epindo.karyawan_all` (read-only).
     *
     * @return array<string, mixed>
     */
    public function syncAll(): array
    {
        $employees = DB::connection('epindo_master')
            ->table('karyawan_all')
            ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
            ->orderBy('nik')
            ->get(['id', 'nik', 'nama', 'divisi', 'jabatan', 'lane']);

        if ($employees->isEmpty()) {
            return [
                'ok' => false,
                'message' => 'Data karyawan aktif di HRD (karyawan_all) kosong atau tidak terjangkau.',
            ];
        }

        // 1. Sinkronkan Kepala Line / Supervisor Produksi (Supervisor = Kepala Line Produksi = Kepala Line)
        $lineResult = ProductionLineSupervisor::syncFromHrd($employees);

        // 2. Sinkronkan Kepala Divisi (divisions.head_name + users division_head)
        $divisionUpdates = $this->syncDivisions($employees);

        // 3. Sinkronkan Kepala Departemen & Staff (departments.head_name + users)
        $departmentUpdates = $this->syncDepartmentsAndUsers($employees);

        return [
            'ok' => true,
            'hrd_active_count' => $employees->count(),
            'line_supervisors' => $lineResult,
            'divisions_updated' => $divisionUpdates,
            'departments_and_users_updated' => $departmentUpdates,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $employees
     * @return array<string, string>
     */
    private function syncDivisions($employees): array
    {
        $findByDiv = function (string $divisi, string $jabatan = 'MANAGER') use ($employees): ?string {
            $row = $employees->first(fn ($e) => strtoupper(trim((string) $e->divisi)) === strtoupper($divisi)
                && strtoupper(trim((string) $e->jabatan)) === strtoupper($jabatan));

            return $row ? trim((string) $row->nama) : null;
        };

        $map = [
            'MKT-CSO' => $findByDiv('MARKETING, CSO', 'MANAGER'),
            'PROD' => $findByDiv('PRODUKSI', 'MANAGER'),
            'MSQA' => $employees->first(fn ($e) => strtoupper(trim((string) $e->lane)) === 'QA' && strtoupper(trim((string) $e->jabatan)) === 'SUPERVISOR')?->nama,
            'ADM' => $findByDiv('ADMINISTRASI', 'MANAGER'),
            'HRGA' => $findByDiv('PLANT MANAGER', 'MANAGER'),
            'MNT' => $findByDiv('MAINTENANCE', 'MANAGER'),
        ];

        $updated = [];
        foreach ($map as $code => $hrdName) {
            if (! $hrdName) {
                continue;
            }
            $hrdName = trim((string) $hrdName);
            $div = Division::where('code', $code)->first();
            if (! $div) {
                continue;
            }
            if ($div->head_name !== $hrdName) {
                $div->update(['head_name' => $hrdName]);
                $updated[$code] = $hrdName;
            }
            User::where('role', Role::DivisionHead->value)
                ->where('division_id', $div->id)
                ->where('name', '!=', $hrdName)
                ->update(['name' => $hrdName]);
        }

        return $updated;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $employees
     * @return array<string, string>
     */
    private function syncDepartmentsAndUsers($employees): array
    {
        $byNik = $employees->keyBy(fn ($e) => (string) $e->nik);

        // Pemetaan kode departemen -> NIK karyawan HRD yang bersesuaian (terverifikasi dari karyawan_all AKTIF)
        $deptNikMap = [
            'MKT' => '1560', // ALVIN ALFARISY ZULFIKAR
            'CSO' => '1567', // IKRAR BAGUS ISLAMI
            'ENG' => '1585', // JUMARI AGUSTARIA
            'QA' => '415',   // YUDIK MENDIYASKORO
            'FIN' => '1578', // FAJAR SETYANING BUDI
            'IT' => '1533',  // ADAM SOLEHUDDIN
            'HRD' => '1563', // ARFI ALEXTA
            'SHE' => '1568', // TEGAR KURNIA SANDI
            'MNT' => '1587', // KASMIN GURNING
            'IFD' => '1587', // KASMIN GURNING
        ];

        $updated = [];
        foreach ($deptNikMap as $code => $nik) {
            $emp = $byNik->get($nik);
            if (! $emp) {
                continue;
            }
            $hrdName = trim((string) $emp->nama);
            $dept = Department::where('code', $code)->first();
            if (! $dept) {
                continue;
            }
            if ($dept->head_name !== $hrdName) {
                $dept->update(['head_name' => $hrdName]);
                $updated["dept:{$code}"] = $hrdName;
            }
            User::where('role', Role::DepartmentHead->value)
                ->where('department_id', $dept->id)
                ->where('name', '!=', $hrdName)
                ->update(['name' => $hrdName]);
        }

        // Sinkronkan juga nama user staf & akun line yang singkat/dummy ke nama lengkap HRD
        $userEmailToNik = [
            'staff.purchasing@kpi.test' => '1496', // DEFIKA TRISILIA
            'staff.finance@kpi.test' => '764',     // DENIX AHMAD RIFA'I
            'staff.engineering@kpi.test' => '810', // NEJI NURJALI
            'staff.it@kpi.test' => '1533',         // ADAM SOLEHUDDIN
            'staff.she@kpi.test' => '9712',        // SUNARSO
            'rudi.pz6@epindo.co.id' => '331',      // DENI ARIPIANDI (Supervisor / Kepala Line PZ6)
            'hendra.spv@epindo.co.id' => '449',    // SUPRI WIBOWO (Supervisor / Kepala Line PN1)
            'dedi.phc@epindo.co.id' => '1136',     // SUROSO (Leader / Kepala Line PHC)
            'enta.pzir@epindo.co.id' => '95',      // SAEPUDIN (Line PZIR)
        ];

        foreach ($userEmailToNik as $email => $nik) {
            $emp = $byNik->get($nik);
            if (! $emp) {
                continue;
            }
            $hrdName = trim((string) $emp->nama);
            $u = User::where('email', $email)->first();
            if ($u && $u->name !== $hrdName) {
                $u->update(['name' => $hrdName]);
                $updated["user:{$email}"] = $hrdName;
            }
        }

        // Sinkronkan kepala departemen 6 Line Produksi dari ProductionLineSupervisor (HRD karyawan_all)
        foreach (ProductionLineSupervisor::where('is_active', true)->get() as $sup) {
            $dept = Department::where('code', $sup->line)->first();
            if ($dept && $dept->head_name !== $sup->supervisor_name) {
                $dept->update(['head_name' => $sup->supervisor_name]);
                $updated["dept:{$sup->line}"] = $sup->supervisor_name;
            }
        }

        // Tautkan supervisor_user_id jika email/nama cocok
        foreach (ProductionLineSupervisor::where('is_active', true)->get() as $sup) {
            $u = User::whereRaw('UPPER(name) = ?', [Str::upper($sup->supervisor_name)])->first();
            if ($u && $sup->supervisor_user_id !== $u->id) {
                $sup->update([
                    'supervisor_user_id' => $u->id,
                    'supervisor_email' => $u->email,
                ]);
            }
        }

        return $updated;
    }
}
