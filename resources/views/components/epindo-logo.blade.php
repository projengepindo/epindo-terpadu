@props(['class' => 'h-10 w-10'])

{{-- Logo resmi EPINDO: mark segitiga biru dengan segitiga merah di dalamnya. --}}
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-xl bg-white p-1.5 shadow-sm ring-1 ring-slate-900/5 ' . $class]) }}>
    <img src="{{ asset('images/epindo-logo.svg') }}" alt="Logo EPINDO" class="h-full w-full object-contain">
</span>
