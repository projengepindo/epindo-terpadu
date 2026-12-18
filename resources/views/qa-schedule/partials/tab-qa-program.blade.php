<div class="grid grid-cols-2 lg:grid-cols-5 gap-2.5">
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-slate-500">Total Jadwal Bulan Ini</div>
        <div class="text-xl font-extrabold font-mono text-slate-900">{{ $stats['total'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-slate-500">Scheduled</div>
        <div class="text-xl font-extrabold font-mono text-slate-700">{{ $stats['scheduled'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-amber-700">In Progress</div>
        <div class="text-xl font-extrabold font-mono text-amber-700">{{ $stats['in_progress'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-emerald-700">Selesai (Hasil)</div>
        <div class="text-xl font-extrabold font-mono text-emerald-700">{{ $stats['done'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-blue-700">Approved &amp; Terkunci</div>
        <div class="text-xl font-extrabold font-mono text-blue-800">{{ $stats['approved'] }}</div>
    </div>
</div>

@if($sub === 'schedule')
    {{-- MATRIKS RANGKUMAN SCHEDULE 1 BULAN (BARIS = LINE, KOLOM = TANGGAL 1..31 KE KANAN) --}}
    <div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
        <div class="bg-slate-800 text-white px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
            <div>
                <span>Rangkuman Master Schedule {{ strtoupper($tab) }} — {{ $monthNames[$month] }} {{ $year }} (Per Line Produksi)</span>
                <span class="ml-2 text-[10px] font-normal text-slate-300">Hari kerja: Senin–Jumat · Sabtu, Minggu &amp; Libur Nasional OFF</span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 text-[10px] font-semibold">
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-white border-2 border-[#4e73df]"></span> Terjadwal</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-amber-500 border border-amber-600"></span> In Progress</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-green-500 border border-green-600" style="background-color:#22c55e;border-color:#16a34a;"></span> OK (Pass)</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-rose-600 border border-rose-700"></span> NG (Fail)</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3.5 h-3.5 rounded-full bg-slate-300 border border-slate-400"></span> Skip</span>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-[10px]">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                        <th class="py-1.5 px-2.5 border-r border-slate-300 sticky left-0 bg-slate-100 z-10 min-w-[70px]">Line</th>
                        @if($tab === 'sst')
                            <th class="py-1.5 px-2.5 border-r border-slate-300 min-w-[100px]">Grup Warna</th>
                        @endif
                        <th class="py-1.5 px-2 border-r border-slate-300 text-center whitespace-nowrap">Capaian</th>
                        @foreach($daysInMonth ?? [] as $dInfo)
                            <th title="{{ $dInfo['off_reason'] ?? '' }}" class="py-1 px-1 border-r border-slate-200 text-center min-w-[28px] {{ $dInfo['is_sunday'] ? 'bg-rose-50 text-rose-600' : ($dInfo['is_today'] ? 'bg-blue-100 text-[#4e73df]' : '') }}">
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
                    @forelse($matrixRows ?? [] as $mRow)
                        <tr class="hover:bg-slate-50">
                            <td class="py-1.5 px-2.5 border-r border-slate-300 sticky left-0 bg-white z-10 font-mono font-extrabold text-[#4e73df] whitespace-nowrap">
                                {{ $mRow['line_code'] }}
                            </td>
                            @if($tab === 'sst')
                                <td class="py-1.5 px-2.5 border-r border-slate-300 font-semibold text-slate-700 whitespace-nowrap">
                                    {{ $mRow['sub_label'] ?: '-' }}
                                </td>
                            @endif
                            <td class="py-1.5 px-2 border-r border-slate-300 text-center font-mono whitespace-nowrap">
                                <span class="font-bold {{ $mRow['total'] > 0 && $mRow['done'] === $mRow['total'] ? 'text-emerald-700' : 'text-slate-700' }}">
                                    {{ $mRow['done'] }}/{{ $mRow['total'] }}
                                </span>
                            </td>
                            @foreach($daysInMonth ?? [] as $dNum => $dInfo)
                                @php
                                    $dayItems = $mRow['cells'][$dNum] ?? [];
                                @endphp
                                <td class="p-0.5 border-r border-slate-200 text-center align-middle {{ $dInfo['is_sunday'] ? 'bg-rose-50/60' : ($dInfo['is_today'] ? 'bg-blue-50/60' : '') }}">
                                    @if(!empty($dayItems))
                                        <div class="flex flex-col items-center gap-0.5">
                                            @foreach($dayItems as $sc)
                                                @php
                                                    $v = $sc->result?->verdict;
                                                    if ($v === 'fail') {
                                                        $cellCls = 'bg-rose-600 text-white border-rose-700';
                                                        $sym = 'NG';
                                                    } elseif ($v === 'pass' || $sc->status === 'done') {
                                                        $cellCls = 'bg-green-500 text-white border-green-600';
                                                        $sym = 'OK';
                                                    } elseif ($sc->status === 'in_progress') {
                                                        $cellCls = 'bg-amber-500 text-white border-amber-600';
                                                        $sym = '▶';
                                                    } elseif ($sc->status === 'skipped') {
                                                        $cellCls = 'bg-slate-300 text-slate-600 border-slate-400';
                                                        $sym = '×';
                                                    } else {
                                                        $cellCls = 'bg-white text-[#4e73df] border-2 border-[#4e73df]';
                                                        $sym = '';
                                                    }
                                                    $tip = ($sc->document_no ?: '#'.$sc->id)
                                                        .' · '.$sc->line_code
                                                        .($sc->colorGroup ? ' · '.$sc->colorGroup->group_name : '')
                                                        .($sc->part_name ? ' · '.$sc->part_name : '')
                                                        .' · Status: '.strtoupper($sc->status)
                                                        .($v ? ' ('.($v === 'pass' ? 'OK' : 'NG').')' : '')
                                                        .($sc->isApprovedLocked() ? ' [TERKUNCI]' : '');
                                                @endphp
                                                <a href="{{ route('qa-schedule.show', $sc) }}"
                                                   title="{{ $tip }}"
                                                   @if($v === 'pass' || ($v !== 'fail' && $sc->status === 'done')) style="background-color:#22c55e;border-color:#16a34a;" @endif
                                                   class="inline-flex items-center justify-center w-5 h-5 rounded-full border text-[8px] font-extrabold leading-none hover:opacity-80 {{ $cellCls }}">
                                                    {{ $sym }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($daysInMonth ?? []) + ($tab === 'sst' ? 3 : 2) }}" class="py-8 text-center text-slate-400">
                                Belum ada data line untuk {{ strtoupper($tab) }} pada {{ $monthNames[$month] }} {{ $year }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- TOMBOL BUKA PAGE BARU FORM SCHEDULE & INPUT THICKNESS HARIAN (FES-PQA-1-017) --}}
    @if($tab === 'thickness')
        <div class="bg-white border-2 border-slate-800 rounded-lg p-3.5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
            <div>
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded bg-slate-900 text-white font-mono text-[10px] font-bold">FES-PQA-1-017</span>
                    <h3 class="text-xs font-extrabold uppercase text-slate-900">Form Schedule &amp; Penginputan Thickness Harian</h3>
                </div>
                <p class="text-[11px] text-slate-600 mt-0.5">
                    Buka halaman khusus penginputan <strong>Laporan Pengechekan Thickness Harian</strong> (popup selector Customer &amp; Part dari database part, spesifikasi &amp; standar otomatis, hingga <strong>10 titik pengukuran</strong>, alat ukur QA, &amp; lampiran).
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('qa-schedule.thickness-daily.index', array_filter(['year' => $year, 'month' => $month, 'line' => $lineFilter])) }}"
                   style="background:#047857; color:#ffffff; padding:8px 14px; border-radius:5px; font-size:12px; font-weight:800; text-decoration:none; display:inline-flex; align-items:center; gap:6px;">
                    📋 Input Thickness Harian (FES-PQA-1-017) →
                </a>
                <a href="{{ route('qa-schedule.thickness-customer.index') }}"
                   style="background:#1d4ed8; color:#ffffff; padding:8px 14px; border-radius:5px; font-size:12px; font-weight:800; text-decoration:none; display:inline-flex; align-items:center; gap:6px;">
                    📄 Thickness Test Report Request Customer (FES-PQA-0-009) →
                </a>
            </div>
        </div>
    @endif

    {{-- RINCIAN & AKSI CEPAT (EDIT / PINDAH / MULAI / APPROVE) --}}
    <details class="bg-white border border-slate-300 rounded-lg overflow-hidden" {{ $schedules->isNotEmpty() && $schedules->count() <= 15 ? 'open' : '' }}>
        <summary class="px-3.5 py-2 bg-slate-50 hover:bg-slate-100 cursor-pointer text-xs font-extrabold text-slate-700 flex items-center justify-between">
            <span>Daftar Rincian &amp; Aksi Jadwal {{ strtoupper($tab) }} ({{ $schedules->count() }} dokumen) — Klik untuk Edit / Pindah / Mulai / Approve</span>
            <span class="text-[10px] font-mono text-slate-500">Buka / Tutup</span>
        </summary>
        <div class="overflow-x-auto border-t border-slate-200">
@else
<div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
    <div class="bg-slate-800 text-white px-3.5 py-2 flex items-center justify-between text-xs font-bold">
        <span>{{ $currentSubs[$sub] ?? strtoupper($tab) }} — {{ $monthNames[$month] }} {{ $year }}</span>
        <span class="font-mono text-[11px] text-slate-300">{{ $schedules->count() }} dokumen</span>
    </div>
    <div class="overflow-x-auto">
@endif
        <table class="w-full text-left border-collapse text-[11px]">
            <thead>
                <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                    <th class="py-2 px-2.5 border-r border-slate-200">No. Dokumen</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">Tgl Uji</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">Line</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">{{ $tab === 'sst' ? 'Grup Warna & Part' : 'Part / Target' }}</th>
                    <th class="py-2 px-2.5 border-r border-slate-200 text-center">Status</th>
                    <th class="py-2 px-2.5 border-r border-slate-200 text-center">Hasil / Verdict</th>
                    <th class="py-2 px-2.5 border-r border-slate-200 text-center">Approval / Kunci</th>
                    <th class="py-2 px-2.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($schedules as $s)
                    @php
                        $locked = $s->isApprovedLocked();
                        $canEditRow = $s->canBeEditedBy(auth()->user());
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono text-[10px] font-bold text-slate-800">
                            {{ $s->document_no ?: sprintf('QA-%s-%s-%04d', strtoupper(substr($tab, 0, 3)), $s->test_date->format('Ym'), $s->id) }}
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono whitespace-nowrap">
                            {{ $s->test_date->format('Y-m-d') }}
                            @if($s->due_date)
                                <div class="text-[9px] text-slate-500">Due: {{ $s->due_date->format('Y-m-d') }}</div>
                            @endif
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono font-bold text-[#4e73df]">{{ $s->line_code }}</td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200">
                            @if($s->colorGroup)<span class="font-bold text-slate-800">{{ $s->colorGroup->group_name }}</span> · @endif
                            <span class="text-slate-600">{{ $s->part_name ?: ($s->part_id ?: 'Sesuai line aktif') }}</span>
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 text-center">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $statusBadge[$s->status] ?? 'bg-slate-100 text-slate-600' }}">
                                {{ $statusLabel[$s->status] ?? strtoupper($s->status) }}
                            </span>
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 text-center font-mono">
                            @if($s->result && $s->result->verdict !== null)
                                <span class="px-2 py-0.5 rounded font-extrabold text-[10px] {{ $s->result->verdict === 'pass' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $s->result->verdict === 'pass' ? 'OK (PASS)' : 'NG (FAIL)' }}
                                </span>
                                @if($s->result->measured_mikron !== null)
                                    <div class="text-[10px] text-slate-600 mt-0.5">{{ $s->result->measured_mikron }} μm</div>
                                @elseif($s->result->actual_hours !== null)
                                    <div class="text-[10px] text-slate-600 mt-0.5">{{ $s->result->actual_hours }} jam</div>
                                @endif
                            @elseif($s->status === 'in_progress' || $s->result)
                                <span class="px-2 py-0.5 rounded font-extrabold text-[10px] bg-amber-100 text-amber-800">
                                    IN PROGRESS
                                </span>
                                <div class="text-[9px] text-amber-700 mt-0.5">Belum Judgement</div>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 text-center">
                            @if($locked)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-900 text-white text-[9px] font-bold">
                                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> TERKUNCI
                                </span>
                                <div class="text-[9px] text-slate-500 mt-0.5">{{ $s->approvedBy?->name }}</div>
                            @else
                                <span class="text-[10px] text-slate-400">Draft</span>
                            @endif
                        </td>
                        <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('qa-schedule.show', $s) }}" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-800 text-[10px] font-bold">Detail</a>
                                @if(!empty($canManageQaSchedule) && $canEditRow)
                                    @php
                                        $editQaPayload = [
                                            'action' => route('qa-schedule.schedule.update', $s),
                                            'delete_action' => route('qa-schedule.destroy', $s),
                                            'title' => ($s->document_no ?: '#'.$s->id).' · Line '.$s->line_code,
                                            'test_date' => $s->test_date->format('Y-m-d'),
                                            'due_date' => $s->due_date?->format('Y-m-d') ?? '',
                                            'line_code' => $s->line_code,
                                            'part_id' => $s->part_id ?? '',
                                            'part_name' => $s->part_name ?? '',
                                            'notes' => $s->notes ?? '',
                                            'has_result' => ($s->status === 'done' || $s->result !== null),
                                        ];
                                        $rescheduleQaPayload = [
                                            'action' => route('qa-schedule.reschedule', $s),
                                            'method' => 'POST',
                                            'title' => ($s->document_no ?: '#'.$s->id).' · Line '.$s->line_code,
                                            'from_date' => $s->test_date->format('Y-m-d'),
                                        ];
                                    @endphp
                                    <button type="button"
                                            onclick="openEditQaScheduleModal({{ \Illuminate\Support\Js::from($editQaPayload) }})"
                                            class="px-2 py-1 rounded bg-white hover:bg-blue-50 border border-slate-300 text-[#4e73df] text-[10px] font-bold">
                                        Edit
                                    </button>
                                    @if($s->status !== 'done' && $s->result === null)
                                        <button type="button"
                                                onclick="openRescheduleQaModal({{ \Illuminate\Support\Js::from($rescheduleQaPayload) }})"
                                                class="px-2 py-1 rounded bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-800 text-[10px] font-bold">
                                            Pindah
                                        </button>
                                    @endif
                                @endif
                                @if($canEditRow && $s->status === 'scheduled' && in_array($tab, ['sst', 'cass', 'thickness'], true))
                                    <form method="POST" action="{{ route('qa-schedule.start', $s) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2 py-1 rounded bg-amber-600 hover:bg-amber-700 text-white text-[10px] font-bold">Mulai</button>
                                    </form>
                                @endif
                                @if($canEditRow && in_array($s->status, ['scheduled', 'in_progress'], true))
                                    <form method="POST" action="{{ route('qa-schedule.execute', $s) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-bold">Selesai</button>
                                    </form>
                                @endif
                                @if(! $locked && $canApproveQa && $s->status === 'done')
                                    <form method="POST" action="{{ route('qa-schedule.approve', $s) }}" class="inline">
                                        @csrf
                                        <button type="submit" onclick="return confirm('Approve & kunci dokumen ini? Setelah terkunci hanya Super Admin yang dapat mengedit.')" class="px-2 py-1 rounded bg-slate-900 hover:bg-slate-800 text-white text-[10px] font-bold">Approve</button>
                                    </form>
                                @endif
                                @if($locked && $isSuperAdmin)
                                    <form method="POST" action="{{ route('qa-schedule.unlock', $s) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2 py-1 rounded bg-rose-600 hover:bg-rose-700 text-white text-[10px] font-bold">Unlock</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="py-8 text-center text-slate-400">
                            Belum ada dokumen {{ strtoupper($tab) }} untuk {{ $monthNames[$month] }} {{ $year }}. Klik <strong>Generate Jadwal {{ $monthNames[$month] }} {{ $year }}</strong> di atas.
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
