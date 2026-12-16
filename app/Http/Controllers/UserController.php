<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with(['division', 'department'])
            ->when($request->filled('q'), fn ($q) => $q->where(function ($w) use ($request) {
                $term = '%'.$request->string('q').'%';
                $w->where('name', 'like', $term)->orWhere('email', 'like', $term);
            }))
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->string('role')))
            ->orderBy('name')
            ->get();

        return view('users.index', [
            'users' => $users,
            'roles' => Role::cases(),
        ]);
    }

    public function create()
    {
        $divisions = Division::active()->ordered()->get();
        $departments = Department::with('division')->active()->ordered()->get();

        return view('users.form', [
            'user' => new User(['is_active' => true, 'role' => Role::Staff]),
            'roles' => Role::cases(),
            'divisions' => $divisions,
            'departments' => $departments,
            'hrdEmployees' => $this->hrdActiveEmployees($divisions, $departments),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['password'] = $data['password'];
        $user = User::create($data);

        AuditLogger::log('create', $user, "Membuat pengguna {$user->name} ({$user->email})", [], \Illuminate\Support\Arr::except($data, ['password']));

        return redirect()->route('users.index')->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function edit(User $user)
    {
        $divisions = Division::active()->ordered()->get();
        $departments = Department::with('division')->active()->ordered()->get();

        return view('users.form', [
            'user' => $user,
            'roles' => Role::cases(),
            'divisions' => $divisions,
            'departments' => $departments,
            'hrdEmployees' => $this->hrdActiveEmployees($divisions, $departments),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        $old = $user->only(['name', 'email', 'role', 'division_id', 'department_id', 'is_active']);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        if ($user->is($request->user()) && ! ($data['is_active'] ?? false)) {
            $data['is_active'] = true;
        }

        if ($user->role === Role::SuperAdmin && ($data['role'] ?? null) !== Role::SuperAdmin) {
            if (User::where('role', Role::SuperAdmin)->where('is_active', true)->count() <= 1) {
                return back()->withErrors(['role' => 'Tidak dapat mengubah role super admin terakhir.'])->withInput();
            }
        }

        $user->update($data);

        AuditLogger::log('update', $user, "Mengubah pengguna {$user->name}", $old, \Illuminate\Support\Arr::except($data, ['password']));

        return redirect()->route('users.index')->with('status', 'Pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->is($request->user())) {
            return back()->withErrors(['user' => 'Anda tidak dapat menghapus akun sendiri.']);
        }

        if ($user->role === Role::SuperAdmin && User::where('role', Role::SuperAdmin)->count() <= 1) {
            return back()->withErrors(['user' => 'Tidak dapat menghapus super admin terakhir.']);
        }

        AuditLogger::log('delete', $user, "Menghapus pengguna {$user->name}");
        $user->delete();

        return redirect()->route('users.index')->with('status', 'Pengguna berhasil dihapus.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'role' => ['required', Rule::enum(Role::class)],
            'job_title' => ['nullable', 'string', 'max:255'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['department_id'])) {
            $department = Department::find($data['department_id']);
            if ($department) {
                $data['division_id'] = $department->division_id;
            }
        }

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /**
     * Ambil daftar karyawan aktif dari HRD (`project_epindo.karyawan_all`, read-only)
     * beserta pemetaan otomatis ke Role, Jabatan, Divisi, Departemen, dan saran Email.
     *
     * @return array<int, array<string, mixed>>
     */
    private function hrdActiveEmployees(Collection $divisions, Collection $departments): array
    {
        if (! (bool) config('epindo_master.enabled', false)) {
            return [];
        }

        try {
            $rows = DB::connection('epindo_master')
                ->table('karyawan_all')
                ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                ->orderBy('nama')
                ->get(['id', 'nik', 'nama', 'divisi', 'jabatan', 'lane', 'sub_departemen', 'posisi', 'no_hp']);
        } catch (\Throwable) {
            return [];
        }

        $divByCode = $divisions->keyBy(fn ($d) => strtoupper((string) $d->code));
        $deptByCode = $departments->keyBy(fn ($d) => strtoupper((string) $d->code));

        $prodLines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC1', 'PHC', 'PEN'];

        return $rows->map(function ($e) use ($divByCode, $deptByCode, $prodLines): array {
            $name = trim((string) $e->nama);
            $nik = trim((string) ($e->nik ?? ''));
            $divisi = strtoupper(trim((string) ($e->divisi ?? '')));
            $jabatan = strtoupper(trim((string) ($e->jabatan ?? '')));
            $lane = strtoupper(trim((string) ($e->lane ?? '')));
            $laneClean = $lane === 'PHC1' ? 'PHC' : $lane;

            // Pemetaan Divisi HRD -> local division code
            $divCode = match ($divisi) {
                'MARKETING, CSO' => 'MKT-CSO',
                'PRODUKSI' => 'PROD',
                'QA, QC, WAREHOUSE' => 'MSQA',
                'ADMINISTRASI' => 'ADM',
                'HCM', 'PLANT MANAGER' => 'HRGA',
                'MAINTENANCE' => 'MNT',
                default => null,
            };

            // Pemetaan Lane HRD -> local department code
            $deptCode = match (true) {
                $lane === 'MARKETING' => 'MKT',
                $lane === 'CSO' => 'CSO',
                $lane === 'PZ6' => 'PZ6',
                $lane === 'PZIR' => 'PZIR',
                in_array($lane, ['PN1', 'NIKEL'], true) => 'PN1',
                in_array($lane, ['PBR', 'BARREL'], true) => 'PBR',
                in_array($lane, ['PHC1', 'PHC'], true) => 'PHC',
                $lane === 'PEN' => 'PEN',
                in_array($lane, ['ENGINEER', 'ENGINEERING', 'UTILITY'], true) => 'ENG',
                in_array($lane, ['QA', 'QC', 'SR'], true) => 'QA',
                $lane === 'PURCHASING' => 'PUR',
                in_array($lane, ['FINANCE', 'ACCOUNTING', 'FAKTUR'], true) => 'FIN',
                in_array($lane, ['GA', 'PAYROLL'], true) => 'HRD',
                str_contains($lane, 'MTC') => 'MNT',
                $lane === 'WAREHOUSE' => 'IFD',
                default => null,
            };

            $divisionId = $divCode ? ($divByCode->get($divCode)?->id) : null;
            $departmentId = $deptCode ? ($deptByCode->get($deptCode)?->id) : null;
            if ($departmentId && ! $divisionId) {
                $divisionId = $deptByCode->get($deptCode)?->division_id;
            }

            // Pemetaan Role berdasarkan jabatan HRD
            $roleValue = match (true) {
                $divisi === 'PLANT MANAGER' => Role::Management->value,
                $jabatan === 'MANAGER' => Role::DivisionHead->value,
                $jabatan === 'SUPERVISOR' => Role::DepartmentHead->value,
                default => Role::Staff->value,
            };

            // Pemetaan Jabatan (di line produksi: Supervisor = Kepala Line Produksi)
            if ($divisi === 'PRODUKSI' && $jabatan === 'SUPERVISOR' && in_array($lane, $prodLines, true)) {
                $jobTitle = "Kepala Line Produksi {$laneClean}";
            } elseif ($divisi === 'PLANT MANAGER') {
                $jobTitle = 'Plant Manager';
            } else {
                $titleParts = array_filter([
                    $jabatan !== '' ? Str::title(strtolower($jabatan)) : null,
                    $laneClean !== '' ? $laneClean : ($divisi !== '' ? Str::title(strtolower($divisi)) : null),
                ]);
                $jobTitle = implode(' ', $titleParts);
            }

            // Saran email standar dari nama + NIK
            $slug = Str::slug(Str::words($name, 2, ''), '.');
            $slug = $slug !== '' ? $slug : ('emp'.$nik);
            $suggestedEmail = strtolower($slug.($nik !== '' ? '.'.$nik : '').'@epindo.co.id');

            return [
                'id' => (int) $e->id,
                'nik' => $nik,
                'name' => $name,
                'email' => $suggestedEmail,
                'role' => $roleValue,
                'job_title' => $jobTitle,
                'division_id' => $divisionId,
                'department_id' => $departmentId,
                'hrd_divisi' => $divisi !== '' ? $divisi : '-',
                'hrd_lane' => $laneClean !== '' ? $laneClean : '-',
                'hrd_jabatan' => $jabatan !== '' ? $jabatan : '-',
                'no_hp' => trim((string) ($e->no_hp ?? '')),
                'label' => ($nik !== '' ? "[{$nik}] " : '').$name
                    .($jabatan !== '' || $laneClean !== '' ? ' — '.trim($jabatan.($laneClean !== '' ? ' / '.$laneClean : '')) : '')
                    .($divisi !== '' ? " ({$divisi})" : ''),
            ];
        })->values()->all();
    }
}
