<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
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
        return view('users.form', [
            'user' => new User(['is_active' => true, 'role' => Role::Staff]),
            'roles' => Role::cases(),
            'divisions' => Division::active()->ordered()->get(),
            'departments' => Department::with('division')->active()->ordered()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['password'] = $data['password'];
        $user = User::create($data);

        AuditLogger::log('create', $user, "Membuat pengguna {$user->name} ({$user->email})", [], $data);

        return redirect()->route('users.index')->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function edit(User $user)
    {
        return view('users.form', [
            'user' => $user,
            'roles' => Role::cases(),
            'divisions' => Division::active()->ordered()->get(),
            'departments' => Department::with('division')->active()->ordered()->get(),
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

        AuditLogger::log('update', $user, "Mengubah pengguna {$user->name}", $old, $data);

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
}
