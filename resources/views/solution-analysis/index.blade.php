@extends('layouts.erp')

@section('title', 'Jadwal Analisa Larutan — EPINDO')

@section('content')
@php
    $statusBadge = [
        'pending' => 'bg-blue-50 text-[#4e73df] border border-blue-100',
        'done' => 'bg-emerald-100 text-emerald-800 border border-emerald-100',
        'skipped' => 'bg-slate-200 text-slate-700 border border-slate-200',
        'overdue' => 'bg-rose-100 text-rose-800 border border-rose-100',
    ];
    $statusLabel = [
        'pending' => 'Pending',
        'done' => 'Selesai',
        'skipped' => 'Dilewati',
        'overdue' => 'Overdue',
    ];
    $verdictBadge = [
        'pass' => 'bg-emerald-100 text-emerald-800',
        'warning' => 'bg-amber-100 text-amber-800',
        'fail' => 'bg-rose-100 text-rose-800',
    ];
    $canManage = (bool) (auth()->user()?->role?->canManageMaster());
    $canSyncYear = in_array(auth()->user()?->role, [
        \App\Enums\Role::SuperAdmin,
        \App\Enums\Role::Management,
        \App\Enums\Role::DivisionHead,
    ], true);
    $canInput = (bool) (auth()->user()?->role?->canInput() || $canManage);
@endphp

<div class="space-y-4">
    {{-- Page Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                <i data-lucide="beaker" class="w-4 h-4"></i>
                Jadwal Analisa Larutan Harian
            </h2>
            <p class="text-[11px] text-slate-500">
                Checklist analisa kimia larutan seluruh line produksi (FES-PLB-0-002), sinkronisasi hasil lab ERP.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('solution-analysis.master', request()->only(['line'])) }}"
               class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="table" class="w-3.5 h-3.5"></i> Master Jadwal
            </a>
            <a href="{{ route('solution-analysis.print', array_filter(['date' => $date->format('Y-m-d'), 'line' => $lineFilter])) }}"
               target="_blank"
               class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak
            </a>
            @if($canManage)
                <form method="POST" action="{{ route('solution-analysis.generate') }}" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date->format('Y-m-d') }}">
                    <button type="submit" class="px-3.5 py-2 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                        <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i> Generate Hari Ini
                    </button>
                </form>
                <form method="POST" action="{{ route('solution-analysis.sync') }}">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date->format('Y-m-d') }}">
                    <button type="submit" class="px-3 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sinkron ERP
                    </button>
                </form>
            @endif
            @if($canSyncYear)
                <form method="POST" action="{{ route('solution-analysis.sync-year') }}"
                      onsubmit="return confirm('Sinkronkan seluruh hasil analisa laboratorium tahun {{ $date->year }} dari ERP project_epindo? Proses membutuhkan beberapa detik.')">
                    @csrf
                    <input type="hidden" name="year" value="{{ $date->year }}">
                    <button type="submit" class="px-3 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                        <i data-lucide="database" class="w-3.5 h-3.5"></i> Sinkron Lab {{ $date->year }}
                    </button>
                </form>
            @endif
        </div>
    </div>

    {{-- Flash --}}
    @if(session('success'))
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border-l-4 border-[#1cc88a] text-emerald-900 text-xs font-semibold flex items-center justify-between gap-2 shadow-2xs">
            <div class="flex items-center gap-2">
                <i data-lucide="check-circle-2" class="w-4 h-4 text-[#1cc88a] shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
    @endif
    @if($errors->any())
        <div class="px-4 py-3 rounded-lg bg-rose-50 border-l-4 border-[#e74a3b] text-rose-900 text-xs">
            <div class="font-bold mb-1">Periksa input berikut:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- KPI --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Total Item</div>
            <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $stats['total'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $date->format('d-m-Y') }}</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Selesai</div>
            <div class="text-xl font-extrabold font-mono text-emerald-700 mt-0.5">{{ $stats['done'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $stats['total'] > 0 ? round(($stats['done'] / $stats['total']) * 100) : 0 }}% tercapai</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Pending</div>
            <div class="text-xl font-extrabold font-mono text-[#4e73df] mt-0.5">{{ $stats['pending'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Menunggu pengujian</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-amber-500 p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Warning</div>
            <div class="text-xl font-extrabold font-mono text-amber-700 mt-0.5">{{ $stats['warning'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Mendekati batas</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Fail</div>
            <div class="text-xl font-extrabold font-mono text-rose-700 mt-0.5">{{ $stats['fail'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Di luar spesifikasi</div>
        </div>
    </div>

    {{-- TAB MASING-MASING LINE (LIST ANALISA HARIAN PER LINE) --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] px-3 py-2.5 flex flex-wrap items-center gap-1.5 shadow-2xs">
        <span class="text-[10px] font-extrabold uppercase text-slate-400 mr-1">Tab Line:</span>
        <a href="{{ route('solution-analysis.index', array_filter(['date' => $date->format('Y-m-d'), 'status' => $statusFilter])) }}"
           class="px-3 py-1.5 rounded-lg text-xs font-extrabold border transition flex items-center gap-1.5 {{ ! $lineFilter ? 'bg-[#1F3864] text-white border-[#1F3864]' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50 hover:border-[#4e73df]' }}">
            <span>Semua Line</span>
            <span class="px-1.5 py-0.5 rounded font-mono text-[9px] {{ ! $lineFilter ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700' }}">{{ $allDateTotal ?? $stats['total'] }}</span>
        </a>
        @foreach($lines as $lc)
            @php
                $lcStat = $lineCounts[$lc] ?? ['total' => 0, 'done' => 0, 'fail' => 0];
                $isActiveTab = $lineFilter === $lc;
            @endphp
            <a href="{{ route('solution-analysis.index', array_filter(['date' => $date->format('Y-m-d'), 'line' => $lc, 'status' => $statusFilter])) }}"
               title="{{ $lineTitles[$lc] ?? $lc }}"
               class="px-3 py-1.5 rounded-lg text-xs font-extrabold border transition flex items-center gap-1.5 {{ $isActiveTab ? 'bg-[#4e73df] text-white border-[#4e73df] shadow-xs' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50 hover:border-[#4e73df]' }}">
                <span class="font-mono">{{ $lc }}</span>
                <span class="px-1.5 py-0.5 rounded font-mono text-[9px] font-bold {{ $lcStat['fail'] > 0 ? 'bg-rose-500 text-white' : ($lcStat['total'] > 0 && $lcStat['done'] === $lcStat['total'] ? 'bg-emerald-600 text-white' : ($isActiveTab ? 'bg-white/20 text-white' : 'bg-blue-100 text-[#4e73df]')) }}">
                    {{ $lcStat['done'] }}/{{ $lcStat['total'] }}
                </span>
            </a>
        @endforeach
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
        <form method="GET" action="{{ route('solution-analysis.index') }}" class="px-4 py-3 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            <div class="sm:col-span-3">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tanggal</label>
                <input type="date" name="date" value="{{ $date->format('Y-m-d') }}"
                    class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
            </div>
            <div class="sm:col-span-3">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Line Produksi</label>
                <select name="line" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua Line</option>
                    @foreach($lines as $lc)
                        <option value="{{ $lc }}" @selected($lineFilter === $lc)>{{ $lc }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua Status</option>
                    <option value="pending" @selected($statusFilter === 'pending')>Pending</option>
                    <option value="done" @selected($statusFilter === 'done')>Selesai</option>
                    <option value="skipped" @selected($statusFilter === 'skipped')>Dilewati</option>
                </select>
            </div>
            <div class="sm:col-span-3 flex gap-2">
                <button type="submit" class="flex-1 px-4 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 shadow-xs transition">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i> Tampilkan
                </button>
                <a href="{{ route('solution-analysis.index') }}"
                    class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Reset
                </a>
            </div>
        </form>
    </div>

    @if($items->isEmpty())
        <div class="bg-white rounded-xl border border-[#e3e6f0] px-6 py-10 text-center">
            <div class="w-12 h-12 rounded-full bg-slate-100 flex items-center justify-center mx-auto mb-3">
                <i data-lucide="beaker" class="w-6 h-6 text-slate-400"></i>
            </div>
            <p class="text-xs font-bold text-slate-500">Belum ada item analisa untuk {{ $date->format('d-m-Y') }}</p>
            <p class="text-[10px] text-slate-400 mt-1">
                {{ $canManage ? 'Klik "Generate Hari Ini" untuk membuat checklist dari master jadwal.' : 'Hubungi admin QA untuk generate jadwal.' }}
            </p>
        </div>
    @else
        @foreach($items->groupBy(fn ($i) => $i->schedule?->line_code ?? '-') as $lineCode => $lineItems)
            <div class="bg-white rounded-xl border border-[#e3e6f0] overflow-hidden">
                <div class="border-b border-[#eef0f6] px-4 py-2.5 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] text-[10px] font-bold font-mono">{{ $lineCode }}</span>
                        <span class="text-xs font-bold uppercase text-slate-500">
                            {{ $lineItems->first()?->schedule?->process_group ?? 'Analisa Larutan' }}
                        </span>
                    </div>
                    <span class="text-[10px] font-mono text-slate-400">
                        {{ $lineItems->where('status', 'done')->count() }}/{{ $lineItems->count() }} selesai
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-[11px]">
                        <thead>
                            <tr class="text-slate-500 font-bold bg-white border-b border-[#eef0f6]">
                                <th class="py-1.5 px-3">Proses</th>
                                <th class="py-1.5 px-3">Check Point</th>
                                <th class="py-1.5 px-3">Frekuensi</th>
                                <th class="py-1.5 px-3 text-right">Standar</th>
                                <th class="py-1.5 px-3 text-right">Hasil</th>
                                <th class="py-1.5 px-3 text-center">Verdict</th>
                                <th class="py-1.5 px-3 text-center">Status</th>
                                <th class="py-1.5 px-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef0f6]">
                            @foreach($lineItems as $item)
                                @php
                                    $schedule = $item->schedule;
                                    $parameters = collect($schedule?->standard_parameters ?? []);
                                    $parameter = $parameters->firstWhere('analisa_id', (int) $item->erp_analisa_id)
                                        ?? $parameters->first();
                                    $standardMin = $parameter['min'] ?? $schedule?->min_value;
                                    $standardMax = $parameter['max'] ?? $schedule?->max_value;
                                    $standardUnit = $parameter['unit'] ?? $schedule?->unit;
                                    $standard = ($standardMin !== null || $standardMax !== null)
                                        ? trim(($standardMin ?? '-').' s.d. '.($standardMax ?? '-').' '.($standardUnit ?? ''))
                                        : '-';
                                    $checkPointLabel = $item->parameter ?: ($schedule?->check_point ?? '-');
                                @endphp
                                <tr class="hover:bg-blue-25">
                                    <td class="py-1.5 px-3">
                                        <div class="font-semibold text-slate-700">{{ $schedule?->process_name ?? '-' }}</div>
                                        @if($item->shift && $item->shift !== 'Harian')
                                            <div class="text-[10px] text-slate-400">{{ $item->shift }}</div>
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-3 font-mono text-slate-700">
                                        <a href="{{ route('solution-analysis.show', $schedule) }}" class="hover:text-[#4e73df] hover:underline">
                                            {{ $checkPointLabel }}
                                        </a>
                                        @if($item->parameter && $item->parameter !== $schedule?->check_point)
                                            <div class="text-[10px] text-slate-400">{{ $schedule?->check_point }}</div>
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-3 text-slate-600">{{ $schedule?->frequency_label ?? $schedule?->frequency_code ?? '-' }}</td>
                                    <td class="py-1.5 px-3 text-right font-mono text-slate-600">{{ $standard }}</td>
                                    <td class="py-1.5 px-3 text-right font-mono font-bold text-slate-800">
                                        {{ $item->actual_value !== null ? rtrim(rtrim(number_format((float) $item->actual_value, 4, ',', ''), '0'), ',') : '—' }}
                                    </td>
                                    <td class="py-1.5 px-3 text-center">
                                        @if($item->verdict)
                                            <span class="px-2 py-0.5 rounded {{ $verdictBadge[$item->verdict] ?? 'bg-slate-100 text-slate-600' }} text-[10px] font-bold">
                                                {{ strtoupper($item->verdict) }}
                                            </span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-3 text-center">
                                        <span class="px-2 py-0.5 rounded {{ $statusBadge[$item->status] ?? 'bg-slate-100 text-slate-600' }} text-[10px] font-bold">
                                            {{ $statusLabel[$item->status] ?? $item->status }}
                                        </span>
                                    </td>
                                    <td class="py-1.5 px-3 text-right">
                                        @if($item->status === 'pending' && $canInput)
                                            <div class="flex items-center justify-end gap-1.5">
                                                <form method="POST" action="{{ route('solution-analysis.items.result', $item) }}" class="flex items-center gap-1">
                                                    @csrf
                                                    <input type="number" name="actual_value" step="0.0001" required placeholder="Hasil"
                                                        class="w-24 px-2 py-1 border border-[#d1d3e2] rounded text-[11px] font-mono focus:outline-none focus:border-[#4e73df]">
                                                    <button type="submit" class="px-2 py-1 rounded bg-emerald-600 text-white text-[10px] font-bold hover:bg-emerald-700">Simpan</button>
                                                </form>
                                                <form method="POST" action="{{ route('solution-analysis.items.skip', $item) }}" class="inline">
                                                    @csrf
                                                    <button type="submit" class="px-2 py-1 rounded bg-slate-200 text-slate-700 text-[10px] font-bold hover:bg-slate-300" onclick="return confirm('Tandai item ini tidak diuji?')">Skip</button>
                                                </form>
                                            </div>
                                        @else
                                            <a href="{{ route('solution-analysis.show', $schedule) }}" class="text-[10px] font-bold text-[#4e73df] hover:underline">Riwayat</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    @endif
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
@endsection
