@props([
    'name',
    'selected' => null,
    'employees' => [],
    'placeholder' => '— Pilih karyawan —',
])

@php
    $employees = collect($employees)->unique('name')->values();
    $selected = (string) ($selected ?? '');
    $isLegacy = $selected !== '' && ! $employees->contains(fn ($employee) => $employee->name === $selected);
    $groups = $employees->groupBy(fn ($employee) => $employee->division?->name ?? 'Tanpa Divisi')->sortKeys();
@endphp

<select name="{{ $name }}" {{ $attributes->merge(['class' => 'mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none']) }}>
    <option value="">{{ $placeholder }}</option>
    @foreach ($groups as $divisionName => $group)
        <optgroup label="{{ $divisionName }}">
            @foreach ($group as $employee)
                <option value="{{ $employee->name }}" @selected($selected === $employee->name)>
                    {{ $employee->name }}@if ($employee->job_title) — {{ $employee->job_title }}@else — {{ $employee->role?->label() ?? 'Karyawan' }}@endif
                </option>
            @endforeach
        </optgroup>
    @endforeach
    @if ($isLegacy)
        <option value="{{ $selected }}" selected>{{ $selected }} (data lama)</option>
    @endif
</select>
