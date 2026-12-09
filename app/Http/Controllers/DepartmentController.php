<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Division;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function index(Request $request)
    {
        $departments = Department::with('division')
            ->when($request->filled('division'), fn ($q) => $q->where('division_id', $request->integer('division')))
            ->withCount('kpis')
            ->ordered()
            ->get();

        $divisions = Division::ordered()->get();

        return view('departments.index', compact('departments', 'divisions'));
    }

    public function create(Request $request)
    {
        $divisions = Division::active()->ordered()->get();

        $selectedDivisionId = (int) ($request->old('division_id') ?: $request->integer('division'));
        if (! $divisions->contains('id', $selectedDivisionId)) {
            $selectedDivisionId = $divisions->first()?->id;
        }

        $maxByDivision = Department::query()
            ->selectRaw('division_id, MAX(sort_order) as max_sort')
            ->groupBy('division_id')
            ->pluck('max_sort', 'division_id');

        $nextSortOrderByDivision = $divisions->mapWithKeys(
            fn (Division $division) => [$division->id => ((int) ($maxByDivision[$division->id] ?? 0)) + 1]
        );

        return view('departments.form', [
            'department' => new Department([
                'is_active' => true,
                'division_id' => $selectedDivisionId,
                'sort_order' => $nextSortOrderByDivision[$selectedDivisionId] ?? 1,
            ]),
            'divisions' => $divisions,
            'employees' => User::employeeDirectory(),
            'nextSortOrderByDivision' => $nextSortOrderByDivision,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['sort_order'] = ((int) Department::where('division_id', $data['division_id'])->max('sort_order')) + 1;

        $department = Department::create($data);

        AuditLogger::log('create', $department, "Membuat departemen {$department->name}", [], $data);

        return redirect()->route('departments.index')->with('status', 'Departemen berhasil ditambahkan.');
    }

    public function edit(Department $department)
    {
        return view('departments.form', [
            'department' => $department,
            'divisions' => Division::active()->ordered()->get(),
            'employees' => User::employeeDirectory(),
            'nextSortOrderByDivision' => collect(),
        ]);
    }

    public function update(Request $request, Department $department)
    {
        $old = $department->toArray();
        $data = $this->validated($request, $department);
        $department->update($data);

        AuditLogger::log('update', $department, "Mengubah departemen {$department->name}", $old, $data);

        return redirect()->route('departments.index')->with('status', 'Departemen berhasil diperbarui.');
    }

    public function destroy(Department $department)
    {
        if ($department->kpis()->exists()) {
            return back()->withErrors(['department' => 'Departemen masih memiliki KPI. Hapus KPI terlebih dahulu.']);
        }

        AuditLogger::log('delete', $department, "Menghapus departemen {$department->name}");
        $department->delete();

        return redirect()->route('departments.index')->with('status', 'Departemen berhasil dihapus.');
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $data = $request->validate([
            'division_id' => ['required', 'exists:divisions,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('departments', 'code')->ignore($department?->id)],
            'name' => ['required', 'string', 'max:255'],
            'head_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['sort_order'] = $data['sort_order'] ?? $department?->sort_order ?? 0;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
