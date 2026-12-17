{{-- TAB PER LINE PRODUKSI UNTUK ANALISA LARUTAN --}}
<div class="bg-white border border-slate-300 rounded-lg px-3 py-2 flex flex-wrap items-center justify-between gap-2">
    <div class="flex flex-wrap items-center gap-1.5">
        <span class="text-[10px] font-extrabold uppercase text-slate-400 mr-1">Tab Line:</span>
        <a href="{{ route('qa-schedule.index', ['tab' => 'analisa', 'sub' => $sub, 'year' => $year, 'month' => $month]) }}"
           class="px-2.5 py-1 rounded text-xs font-extrabold border transition {{ ! $lineFilter ? 'bg-[#1F3864] text-white border-[#1F3864]' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50' }}">
            Semua Line
        </a>
        @foreach(['PN1', 'PZ6', 'PZIR', 'PBR', 'PHC', 'PEN'] as $aLc)
            <a href="{{ route('qa-schedule.index', ['tab' => 'analisa', 'sub' => $sub, 'year' => $year, 'month' => $month, 'line' => $aLc]) }}"
               class="px-2.5 py-1 rounded font-mono text-xs font-extrabold border transition {{ $lineFilter === $aLc ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50' }}">
                {{ $aLc }}
            </a>
        @endforeach
    </div>
    <div class="flex flex-wrap items-center gap-1.5">
        @if(!empty($canManageQaSchedule))
            <form method="POST" action="{{ route('solution-analysis.sync-year') }}"
                  onsubmit="return confirm('Sinkronkan seluruh hasil analisa laboratorium tahun {{ $year }} dari ERP project_epindo? Proses membutuhkan beberapa detik.')">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                @if($lineFilter)
                    <input type="hidden" name="line" value="{{ $lineFilter }}">
                @endif
                <button type="submit" class="px-3 py-1 rounded bg-[#4e73df] hover:bg-[#3c5fc2] text-white text-[11px] font-bold flex items-center gap-1.5">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                    Sinkron Lab {{ $year }}
                </button>
            </form>
        @endif
        <a href="{{ route('qa-schedule.export-excel', array_filter(['tab' => $tab, 'year' => $year, 'month' => $month, 'line' => $lineFilter])) }}"
           class="px-3 py-1 rounded bg-teal-700 hover:bg-teal-800 text-white text-[11px] font-bold flex items-center gap-1.5">
            <i data-lucide="download" class="w-3.5 h-3.5"></i>
            Export Excel (.xlsx)
        </a>
        <a href="{{ route('solution-analysis.print', array_filter(['date' => $from, 'line' => $lineFilter])) }}" target="_blank"
           class="px-3 py-1 rounded bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-bold flex items-center gap-1.5">
            <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
            Report Analisa Harian (FES-PLB-2-008)
        </a>
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-5 gap-2.5">
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-slate-500">Total Schedule Analisa</div>
        <div class="text-xl font-extrabold font-mono text-slate-900">{{ $analisaStats['total'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-amber-700">Belum Diinput</div>
        <div class="text-xl font-extrabold font-mono text-amber-700">{{ $analisaStats['pending'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-emerald-700">Selesai Analisa</div>
        <div class="text-xl font-extrabold font-mono text-emerald-700">{{ $analisaStats['done'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-rose-700">Out of Spec (NG)</div>
        <div class="text-xl font-extrabold font-mono text-rose-700">{{ $analisaStats['fail'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-blue-700">Approved &amp; Terkunci</div>
        <div class="text-xl font-extrabold font-mono text-blue-800">{{ $analisaStats['approved'] }}</div>
    </div>
</div>

@if($sub === 'schedule')
    {{-- MATRIKS RANGKUMAN MASTER SCHEDULE ANALISA LARUTAN 1 BULAN (BARIS = LINE & CHECK POINT, KOLOM = TANGGAL 1..31) --}}
    <div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
        <div class="bg-slate-800 text-white px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
            <div>
                <span>Rangkuman Master Schedule ANALISA LARUTAN — {{ $monthNames[$month] }} {{ $year }} (Sesuai Aturan O/OO/OOO/OOOO)</span>
                <span class="ml-2 text-[10px] font-normal text-slate-300">Hari kerja: Senin–Jumat · Sabtu, Minggu &amp; Libur Nasional OFF</span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 text-[10px] font-semibold">
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-blue-50 border border-dashed border-[#4e73df]"></span> Aturan (Belum Generate)</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-white border-2 border-[#4e73df]"></span> Terjadwal</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-amber-500 border border-amber-600"></span> Sebagian / Warning</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-green-500 border border-green-600" style="background-color:#22c55e;border-color:#16a34a;"></span> OK (Pass)</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-rose-600 border border-rose-700"></span> NG (Fail)</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-slate-300 border border-slate-400"></span> Skip</span>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-[10px]">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                        <th class="py-1.5 px-2 border-r border-slate-300 sticky left-0 bg-slate-100 z-10 min-w-[54px]">Line</th>
                        <th class="py-1.5 px-2 border-r border-slate-300 min-w-[165px]">Proses &amp; Check Point</th>
                        <th class="py-1.5 px-2 border-r border-slate-300 text-center whitespace-nowrap min-w-[54px]">Capaian</th>
                        @foreach($daysInMonth ?? [] as $dInfo)
                            <th title="{{ $dInfo['off_reason'] ?? '' }}" class="py-1 px-0.5 border-r border-slate-200 text-center min-w-[28px] {{ $dInfo['is_sunday'] ? 'bg-rose-50 text-rose-600' : ($dInfo['is_today'] ? 'bg-blue-100 text-[#4e73df]' : '') }}">
                                <div class="font-mono leading-none">{{ sprintf('%02d', $dInfo['day']) }}</div>
                                <div class="text-[8px] font-normal mt-0.5 leading-none opacity-80">{{ $dInfo['dow'] }}</div>
                                @if(!empty($dInfo['is_holiday']))
                                    <div class="text-[7px] font-extrabold leading-none mt-0.5 text-rose-700">LIBUR</div>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($analisaMatrixGroups ?? [] as $aGroup)
                        <tr class="bg-slate-100/90 border-t border-slate-300">
                            <td colspan="{{ count($daysInMonth ?? []) + 3 }}" class="py-1 px-2.5 text-[10px] font-extrabold uppercase tracking-wide text-slate-700">
                                <span class="px-1.5 py-0.5 rounded bg-blue-100 text-[#4e73df] font-mono mr-1.5">{{ $aGroup['line_code'] }}</span>
                                {{ $aGroup['process_group'] }}
                                <span class="ml-1.5 font-mono font-normal text-slate-500">({{ count($aGroup['rows']) }} check point)</span>
                            </td>
                        </tr>
                        @foreach($aGroup['rows'] as $aRow)
                            <tr class="hover:bg-slate-50">
                                <td class="py-1 px-2 border-r border-slate-300 sticky left-0 bg-white z-10 font-mono font-extrabold text-[#4e73df] whitespace-nowrap">
                                    {{ $aRow['line_code'] }}
                                </td>
                                <td class="py-1 px-2 border-r border-slate-300 whitespace-nowrap">
                                    <a href="{{ route('solution-analysis.show', $aRow['schedule_id']) }}" class="font-bold text-slate-800 hover:text-[#4e73df] hover:underline">
                                        {{ $aRow['process_name'] }} — {{ $aRow['check_point'] }}
                                    </a>
                                    <div class="text-[9px] text-slate-500">
                                        {{ $aRow['frequency_label'] }}@if($aRow['std_text'] !== '—') · <span class="font-mono">{{ $aRow['std_text'] }}</span>@endif
                                    </div>
                                </td>
                                <td class="py-1 px-1.5 border-r border-slate-300 text-center font-mono whitespace-nowrap">
                                    @if($aRow['total'] > 0)
                                        <span class="font-bold {{ $aRow['done'] === $aRow['total'] ? 'text-emerald-700' : 'text-slate-700' }}">
                                            {{ $aRow['done'] }}/{{ $aRow['total'] }}
                                        </span>
                                    @elseif($aRow['planned_total'] > 0)
                                        <span class="text-slate-400" title="Belum di-generate">0/{{ $aRow['planned_total'] }}</span>
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>
                                @foreach($daysInMonth ?? [] as $dNum => $dInfo)
                                    @php $cell = $aRow['cells'][$dNum] ?? null; @endphp
                                    <td class="p-0.5 border-r border-slate-200 text-center align-middle {{ $dInfo['is_sunday'] ? 'bg-rose-50/60' : ($dInfo['is_today'] ? 'bg-blue-50/60' : '') }}">
                                        @if($cell)
                                            @php
                                                $cCls = match ($cell['state']) {
                                                    'fail' => 'bg-rose-600 text-white border-rose-700',
                                                    'pass' => 'bg-green-500 text-white border-green-600',
                                                    'warning' => 'bg-amber-500 text-white border-amber-600',
                                                    'skipped' => 'bg-slate-300 text-slate-600 border-slate-400',
                                                    'planned' => 'bg-blue-50/70 text-[#4e73df] border border-dashed border-[#4e73df]/70',
                                                    default => 'bg-white text-[#4e73df] border-2 border-[#4e73df]',
                                                };
                                                $targetUrl = $cell['generated']
                                                    ? route('solution-analysis.index', ['date' => $cell['date_iso'], 'line' => $aRow['line_code']])
                                                    : route('solution-analysis.show', $aRow['schedule_id']);
                                            @endphp
                                            <a href="{{ $targetUrl }}"
                                               title="{{ $cell['tip'] }}"
                                               @if($cell['state'] === 'pass') style="background-color:#22c55e;border-color:#16a34a;" @endif
                                               class="inline-flex items-center justify-center min-w-[20px] h-5 px-1 rounded-full border text-[7.5px] font-extrabold leading-none hover:opacity-80 {{ $cCls }}">
                                                {{ $cell['mark'] }}
                                            </a>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="{{ count($daysInMonth ?? []) + 3 }}" class="py-8 text-center text-slate-400">
                                Belum ada master titik analisa larutan aktif. Jalankan seeder <code>SolutionAnalysisSeeder</code> atau cek <strong>Master Titik Analisa</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- RINCIAN ITEM ANALISA LARUTAN (COLLAPSIBLE SEPERTI SST) --}}
    <details class="bg-white border border-slate-300 rounded-lg overflow-hidden" {{ $analisaItems->isNotEmpty() && $analisaItems->count() <= 15 ? 'open' : '' }}>
        <summary class="px-3.5 py-2 bg-slate-50 hover:bg-slate-100 cursor-pointer text-xs font-extrabold text-slate-700 flex items-center justify-between">
            <span>Daftar Rincian &amp; Aksi Analisa Larutan ({{ $analisaItems->count() }} item) — Klik untuk Input / Pindah / Approve</span>
            <span class="text-[10px] font-mono text-slate-500">Buka / Tutup</span>
        </summary>
        <div class="overflow-x-auto border-t border-slate-200">
@else
<div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
    <div class="bg-slate-800 text-white px-3.5 py-2 flex items-center justify-between text-xs font-bold">
        <span>{{ $currentSubs[$sub] ?? 'Analisa Chemical' }} — {{ $monthNames[$month] }} {{ $year }}</span>
        <span class="font-mono text-[11px] text-slate-300">{{ $analisaItems->count() }} item</span>
    </div>
    <div class="overflow-x-auto">
@endif
        <table class="w-full text-left border-collapse text-[11px]">
            <thead>
                <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                    <th class="py-2 px-2.5 border-r border-slate-200">No. Dokumen</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">Tgl</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">Line</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">Bak / Check Point</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">Standar</th>
                    <th class="py-2 px-2.5 border-r border-slate-200 text-center">Hasil &amp; Verdict</th>
                    <th class="py-2 px-2.5 border-r border-slate-200 text-center">Approval</th>
                    <th class="py-2 px-2.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($analisaItems as $it)
                    @php
                        $locked = $it->isApprovedLocked();
                        $canEditRow = $it->canBeEditedBy(auth()->user());
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono text-[10px] font-bold text-slate-800">
                            {{ $it->document_no ?: sprintf('QA-CHM-%s-%04d', $it->test_date->format('Ym'), $it->id) }}
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono whitespace-nowrap">{{ $it->test_date->format('Y-m-d') }}</td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono font-bold text-[#4e73df]">{{ $it->schedule?->line_code }}</td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200">
                            <div class="font-bold text-slate-800">{{ $it->schedule?->check_point }}</div>
                            <div class="text-[10px] text-slate-500">{{ $it->schedule?->process_name }} · {{ $it->parameter ?: $it->schedule?->parameter }}</div>
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono text-[10px] text-slate-600">
                            {{ $it->schedule?->min_value ?? '-' }} ~ {{ $it->schedule?->max_value ?? '-' }} {{ $it->schedule?->unit }}
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 text-center font-mono">
                            @if($it->actual_value !== null)
                                <span class="font-bold text-slate-900">{{ $it->actual_value }}</span>
                                @if($it->verdict)
                                    <span class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-extrabold {{ $it->verdict === 'pass' ? 'bg-emerald-100 text-emerald-800' : ($it->verdict === 'warning' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                        {{ strtoupper($it->verdict) }}
                                    </span>
                                @endif
                            @else
                                <span class="text-slate-400">Belum diinput</span>
                            @endif
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 text-center">
                            @if($locked)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-900 text-white text-[9px] font-bold">
                                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> TERKUNCI
                                </span>
                                <div class="text-[9px] text-slate-500">{{ $it->approvedBy?->name }}</div>
                            @else
                                <span class="text-[10px] text-slate-400">Draft</span>
                            @endif
                        </td>
                        <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                            @if($canEditRow)
                                <form method="POST" action="{{ route('solution-analysis.items.result', $it) }}" class="inline-flex items-center gap-1">
                                    @csrf
                                    <input type="number" step="0.01" name="actual_value" value="{{ $it->actual_value }}" required placeholder="Nilai" class="w-20 px-1.5 py-1 border border-slate-300 rounded text-[11px] font-mono">
                                    <button type="submit" class="px-2 py-1 rounded bg-[#4e73df] text-white text-[10px] font-bold">Simpan</button>
                                </form>
                                @if(!empty($canManageQaSchedule) && $it->status !== 'done')
                                    @php
                                        $rescheduleAnalisaPayload = [
                                            'action' => route('solution-analysis.items.reschedule', $it),
                                            'method' => 'PATCH',
                                            'title' => ($it->schedule?->line_code ?? '').' · '.($it->schedule?->check_point ?? 'Analisa'),
                                            'from_date' => $it->test_date->format('Y-m-d'),
                                        ];
                                    @endphp
                                    <button type="button"
                                            onclick="openRescheduleQaModal({{ \Illuminate\Support\Js::from($rescheduleAnalisaPayload) }})"
                                            class="px-2 py-1 rounded bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-800 text-[10px] font-bold ml-1">
                                        Pindah
                                    </button>
                                @endif
                            @endif
                            @if(! $locked && $canApproveQa && $it->status === 'done')
                                <form method="POST" action="{{ route('solution-analysis.items.approve', $it) }}" class="inline ml-1">
                                    @csrf
                                    <button type="submit" class="px-2 py-1 rounded bg-slate-900 text-white text-[10px] font-bold">Approve</button>
                                </form>
                            @endif
                            @if($locked && $isSuperAdmin)
                                <form method="POST" action="{{ route('solution-analysis.items.unlock', $it) }}" class="inline ml-1">
                                    @csrf
                                    <button type="submit" class="px-2 py-1 rounded bg-rose-600 text-white text-[10px] font-bold">Unlock</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="py-8 text-center text-slate-400">
                            Belum ada jadwal analisa chemical untuk {{ $monthNames[$month] }} {{ $year }}. Klik <strong>Generate Jadwal {{ $monthNames[$month] }} {{ $year }}</strong> di atas.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@if($sub === 'schedule')
    </details>
@else
</div>
@endif
