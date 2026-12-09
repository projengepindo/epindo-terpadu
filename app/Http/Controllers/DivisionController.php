<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DivisionController extends Controller
{
    public function index()
    {
        $divisions = Division::withCount('departments')->ordered()->get();

        return view('divisions.index', compact('divisions'));
    }

    public function create()
    {
        $nextSortOrder = ((int) Division::max('sort_order')) + 1;

        return view('divisions.form', [
            'division' => new Division(['is_active' => true, 'sort_order' => $nextSortOrder]),
            'employees' => User::employeeDirectory(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['sort_order'] = ((int) Division::max('sort_order')) + 1;

        $division = Division::create($data);

        AuditLogger::log('create', $division, "Membuat divisi {$division->name}", [], $data);

        return redirect()->route('divisions.index')->with('status', 'Divisi berhasil ditambahkan.');
    }

    public function edit(Division $division)
    {
        return view('divisions.form', [
            'division' => $division,
            'employees' => User::employeeDirectory(),
        ]);
    }

    public function update(Request $request, Division $division)
    {
        $old = $division->toArray();
        $data = $this->validated($request, $division);
        $division->update($data);

        AuditLogger::log('update', $division, "Mengubah divisi {$division->name}", $old, $data);

        return redirect()->route('divisions.index')->with('status', 'Divisi berhasil diperbarui.');
    }

    public function destroy(Division $division)
    {
        if ($division->departments()->exists()) {
            return back()->withErrors(['division' => 'Divisi masih memiliki departemen. Hapus/pindahkan departemen terlebih dahulu.']);
        }

        AuditLogger::log('delete', $division, "Menghapus divisi {$division->name}");
        $division->delete();

        return redirect()->route('divisions.index')->with('status', 'Divisi berhasil dihapus.');
    }

    private function validated(Request $request, ?Division $division = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('divisions', 'code')->ignore($division?->id)],
            'name' => ['required', 'string', 'max:255'],
            'head_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['sort_order'] = $data['sort_order'] ?? $division?->sort_order ?? 0;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
