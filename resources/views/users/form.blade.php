@extends('layouts.app')

@section('title', $user->exists ? 'Edit Pengguna' : 'Tambah Pengguna')
@section('subtitle', 'Akun dan hak akses')

@section('content')
    <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}"
          class="max-w-3xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        @csrf
        @if ($user->exists) @method('PUT') @endif

        @if (! empty($hrdEmployees))
            <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <label for="hrd-employee-select" class="block text-sm font-semibold text-emerald-900">
                            Pilih dari Daftar Karyawan Aktif HRD ({{ count($hrdEmployees) }} Karyawan)
                        </label>
                        <p class="text-xs text-emerald-700">
                            Pilih karyawan untuk mengisi otomatis Nama Lengkap, saran Email, Role, Jabatan, Divisi, dan Departemen sesuai data HRD.
                        </p>
                    </div>
                </div>
                <div class="mt-3 grid gap-2 sm:grid-cols-3">
                    <input type="text" id="hrd-employee-search" placeholder="Cari nama, NIK, line, atau divisi..."
                           class="rounded-xl border border-emerald-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <select id="hrd-employee-select"
                            class="sm:col-span-2 rounded-xl border border-emerald-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                        <option value="">— Pilih Karyawan Aktif HRD —</option>
                        @foreach ($hrdEmployees as $emp)
                            <option value="{{ $emp['id'] }}">{{ $emp['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div id="hrd-employee-info" class="mt-2 hidden rounded-lg border border-emerald-200 bg-white px-3 py-2 text-xs text-slate-700"></div>
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Nama Lengkap</label>
                <input id="user-name" name="name" value="{{ old('name', $user->name) }}" required
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Email</label>
                <input id="user-email" type="email" name="email" value="{{ old('email', $user->email) }}" required
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Password</label>
                <input type="password" name="password" {{ $user->exists ? '' : 'required' }} autocomplete="new-password"
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <p class="mt-1 text-[11px] text-slate-400">{{ $user->exists ? 'Kosongkan jika tidak ingin mengubah password.' : 'Minimal 8 karakter.' }}</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Role</label>
                <select id="user-role" name="role" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($roles as $role)
                        <option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>{{ $role->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Jabatan</label>
                <input id="user-job-title" name="job_title" value="{{ old('job_title', $user->job_title) }}"
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Divisi</label>
                <select id="user-division" name="division_id" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="">—</option>
                    @foreach ($divisions as $division)
                        <option value="{{ $division->id }}" @selected(old('division_id', $user->division_id) == $division->id)>{{ $division->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Departemen</label>
                <select id="user-department" name="department_id" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="">— (level divisi / perusahaan)</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected(old('department_id', $user->department_id) == $department->id)>
                            {{ $department->division->name }} — {{ $department->name }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11px] text-slate-400">Jika departemen dipilih, divisi otomatis mengikuti departemen tersebut.</p>
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-600 sm:col-span-2">
                <input id="user-is-active" type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))
                       class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                Akun aktif
            </label>
        </div>

        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Simpan</button>
            <a href="{{ route('users.index') }}" class="text-sm font-medium text-slate-500 hover:text-slate-700">Batal</a>
        </div>
    </form>

    @if (! empty($hrdEmployees))
        <script>
            (() => {
                const employees = @json($hrdEmployees);
                const byId = new Map(employees.map(e => [String(e.id), e]));
                const searchInput = document.getElementById('hrd-employee-search');
                const selectEl = document.getElementById('hrd-employee-select');
                const infoEl = document.getElementById('hrd-employee-info');
                const isEditMode = @json($user->exists);

                function renderOptions(term) {
                    const q = (term || '').trim().toLowerCase();
                    const prev = selectEl.value;
                    selectEl.innerHTML = '<option value="">— Pilih Karyawan Aktif HRD —</option>';
                    let matched = 0;
                    for (const emp of employees) {
                        const hay = `${emp.nik} ${emp.name} ${emp.hrd_divisi} ${emp.hrd_lane} ${emp.hrd_jabatan}`.toLowerCase();
                        if (q !== '' && !hay.includes(q)) continue;
                        const opt = document.createElement('option');
                        opt.value = String(emp.id);
                        opt.textContent = emp.label;
                        selectEl.appendChild(opt);
                        matched++;
                    }
                    if (prev && Array.from(selectEl.options).some(o => o.value === prev)) {
                        selectEl.value = prev;
                    }
                    if (q !== '' && matched === 1) {
                        selectEl.selectedIndex = 1;
                        applyEmployee(selectEl.value);
                    }
                }

                function applyEmployee(id) {
                    const emp = byId.get(String(id));
                    if (!emp) {
                        infoEl.classList.add('hidden');
                        return;
                    }
                    document.getElementById('user-name').value = emp.name || '';
                    const emailEl = document.getElementById('user-email');
                    if (!isEditMode || !emailEl.value) {
                        emailEl.value = emp.email || '';
                    }
                    document.getElementById('user-role').value = emp.role || 'staff';
                    document.getElementById('user-job-title').value = emp.job_title || '';
                    document.getElementById('user-division').value = emp.division_id ? String(emp.division_id) : '';
                    document.getElementById('user-department').value = emp.department_id ? String(emp.department_id) : '';
                    document.getElementById('user-is-active').checked = true;

                    infoEl.textContent = `Data HRD: NIK ${emp.nik || '-'} · Divisi ${emp.hrd_divisi} · Lane ${emp.hrd_lane} · Jabatan ${emp.hrd_jabatan}` + (emp.no_hp ? ` · HP ${emp.no_hp}` : '');
                    infoEl.classList.remove('hidden');
                }

                searchInput?.addEventListener('input', (e) => renderOptions(e.target.value));
                selectEl?.addEventListener('change', (e) => applyEmployee(e.target.value));
            })();
        </script>
    @endif
@endsection
