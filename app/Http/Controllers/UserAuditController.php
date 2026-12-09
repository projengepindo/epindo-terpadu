<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserAuditController extends Controller
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function index(): View
    {
        Gate::authorize('viewAny', User::class);

        $users = User::orderBy('level')->orderBy('name')->get();
        $logs = AuditLog::latest('created_at')->paginate(30);

        return view('user-audit.index', [
            'users' => $users,
            'logs' => $logs,
            'levels' => UserLevel::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'department_label' => ['required', 'string', 'max:120'],
            'production_line' => ['nullable', 'string', 'max:30'],
            'role_title' => ['nullable', 'string', 'max:120'],
            'level' => ['required', 'integer', Rule::in([1, 2, 3, 4])],
        ]);

        $level = UserLevel::from((int) $validated['level']);
        $role = match ($level) {
            UserLevel::AdminIso => Role::SuperAdmin,
            UserLevel::ReceiverSpk => Role::Management,
            UserLevel::Examiner => Role::DepartmentHead,
            default => Role::Staff,
        };
        $productionLine = $validated['production_line'] ? strtoupper(trim($validated['production_line'])) : null;
        $department = $productionLine
            ? Department::where('code', 'PRD')->first()
            : null;

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'department_label' => trim($validated['department_label']),
            'production_line' => $productionLine,
            'role_title' => trim($validated['role_title'] ?? '') ?: $level->shortLabel(),
            'job_title' => trim($validated['role_title'] ?? '') ?: $level->shortLabel(),
            'level' => $level,
            'role' => $role,
            'division_id' => $department?->division_id,
            'department_id' => $department?->id,
            'is_active' => true,
        ]);

        $this->audit->record("Menambahkan user baru: {$user->name} ({$user->department_label}) sebagai {$level->label()}");

        return back()->with('success', "User {$user->name} berhasil ditambahkan.");
    }

    public function toggleActive(User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        if ($user->id === request()->user()->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $user->update(['is_active' => ! $user->is_active]);
        $state = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';
        $this->audit->record("Akun user {$user->name} {$state}");

        return back()->with('success', "Akun {$user->name} berhasil {$state}.");
    }

    public function destroy(User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);
        $name = $user->name;
        $user->delete();
        $this->audit->record("Menghapus user {$name}");

        return back()->with('success', "User {$name} dihapus.");
    }
}
