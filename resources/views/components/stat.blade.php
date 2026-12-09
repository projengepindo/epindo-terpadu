@props(['label', 'value', 'hint' => null, 'tone' => 'emerald'])

@php
    $tones = [
        'emerald' => 'bg-emerald-500',
        'sky' => 'bg-sky-500',
        'amber' => 'bg-amber-500',
        'rose' => 'bg-rose-500',
        'violet' => 'bg-violet-500',
        'slate' => 'bg-slate-400',
    ];
@endphp

<div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
    <div class="flex items-center justify-between gap-3">
        <p class="text-sm font-medium text-slate-500">{{ $label }}</p>
        <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $tones[$tone] ?? $tones['slate'] }}"></span>
    </div>
    <p class="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
