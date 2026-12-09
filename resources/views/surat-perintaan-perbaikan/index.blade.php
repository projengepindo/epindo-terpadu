@extends('layouts.erp')

@section('title', 'Register Surat Permintaan Perbaikan — EPINDO ISO 9001 (FES-AGA-0-007)')

@section('content')
@php
    $user = auth()->user();
@endphp

<section class="space-y-5">
    {{-- OEE Executive Dashboard Panel --}}
    @if(isset($oee))
        @include('partials.oee-widget', ['oee' => $oee, 'filters' => $filters])
    @endif

    {{-- Filter Card (Matching EPINDO Portal Style) --}}
    <div class="epindo-card">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-[#5a5c69]">Filter</h2>
            <div class="flex items-center gap-2 flex-wrap">
                @can('create', \App\Models\RepairOrder::class)
                    <a href="{{ route('surat-perintaan-perbaikan.create') }}" class="px-3.5 py-1.5 btn-epindo-blue rounded-md text-xs font-bold flex items-center gap-1.5 shadow-2xs transition">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i><span>Input Permohonan Baru</span>
                    </a>
                @endcan
                <a href="{{ route('export.excel') }}" class="px-3.5 py-1.5 bg-white hover:bg-slate-50 text-[#1cc88a] border border-[#1cc88a] rounded-md text-xs font-bold flex items-center gap-1.5 transition">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i><span>Export Excel (.xlsx)</span>
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('surat-perintaan-perbaikan.index') }}" class="p-5 space-y-4">
            {{-- Row 1: Dari Tanggal & Sampai Tanggal --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1.5">Dari Tanggal</label>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="w-full px-3.5 py-2 bg-white border border-[#d1d3e2] rounded-md text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1.5">Sampai Tanggal</label>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="w-full px-3.5 py-2 bg-white border border-[#d1d3e2] rounded-md text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">
                </div>
            </div>

            {{-- Row 2: Pencarian, Line, Status, SLA --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Cari No. Surat Permintaan Perbaikan, Line, pekerjaan..." class="px-3 py-2 bg-white border border-[#d1d3e2] rounded-md text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">
                <select name="line" class="px-3 py-2 bg-white border border-[#d1d3e2] rounded-md text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="ALL">Semua Line</option>
                    @foreach($lines as $line)
                        <option value="{{ $line }}" @selected($filters['line'] === $line)>Line {{ $line }}</option>
                    @endforeach
                </select>
                <select name="status" class="px-3 py-2 bg-white border border-[#d1d3e2] rounded-md text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="ALL">Semua Status SPK</option>
                    @foreach(\App\Enums\RepairStatus::cases() as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->value }}</option>
                    @endforeach
                </select>
                <select name="sla" class="px-3 py-2 bg-white border border-[#d1d3e2] rounded-md text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="ALL" @selected($filters['sla'] === 'ALL')>Semua Status Jatuh Tempo</option>
                    <option value="OVERDUE" @selected($filters['sla'] === 'OVERDUE')>Terlambat (Overdue)</option>
                    <option value="DUE_TODAY" @selected($filters['sla'] === 'DUE_TODAY')>Jatuh Tempo Hari Ini</option>
                    <option value="PENDING_RESCHEDULE" @selected($filters['sla'] === 'PENDING_RESCHEDULE')>Menunggu Approval Reschedule</option>
                    <option value="RESCHEDULED" @selected($filters['sla'] === 'RESCHEDULED')>Sudah Di-Reschedule</option>
                    <option value="ON_TRACK" @selected($filters['sla'] === 'ON_TRACK')>On-Track</option>
                </select>
            </div>

            <div class="flex items-center gap-2 pt-1">
                <button type="submit" class="px-4 py-2 btn-epindo-green rounded-md text-xs font-bold flex items-center gap-1.5 shadow-2xs transition">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i><span>Tampilkan</span>
                </button>
                @if($filters['date_from'] || $filters['date_to'] || $filters['q'] || $filters['line'] !== 'ALL' || $filters['status'] !== 'ALL' || $filters['sla'] !== 'ALL')
                    <a href="{{ route('surat-perintaan-perbaikan.index') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-md text-xs font-semibold transition">Reset</a>
                @endif
            </div>
        </form>
    </div>

    {{-- Status Pekerjaan per Line (Matching EPINDO "Status Mesin (Jumlah Kasus)") --}}
    <div class="epindo-card overflow-hidden">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-[#5a5c69]">Status Perbaikan per Line (Jumlah Kasus)</h2>
            <div class="flex items-center gap-3 text-[11px] font-semibold">
                <span class="text-slate-600">Total SPK: <b class="text-[#4e73df] font-mono">{{ $kpi['total'] }}</b></span>
                <span class="text-slate-600">Overdue: <b class="text-[#e74a3b] font-mono">{{ $kpi['overdue'] }}</b></span>
                <span class="text-slate-600">Pending Reschedule: <b class="text-purple-700 font-mono">{{ $kpi['pending_reschedule'] }}</b></span>
                <span class="text-slate-600">SLA: <b class="text-[#1cc88a] font-mono">{{ $kpi['sla_pct'] }}%</b></span>
            </div>
        </div>
        <div class="p-4 overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                <thead>
                    <tr class="bg-white text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-3 px-4 border-r border-[#e3e6f0] w-14">NO</th>
                        <th class="py-3 px-4 border-r border-[#e3e6f0]">Line</th>
                        <th class="py-3 px-4 border-r border-[#e3e6f0]">Belum Mulai <span class="status-dot status-dot-red ml-1"></span></th>
                        <th class="py-3 px-4 border-r border-[#e3e6f0]">On Progress <span class="status-dot status-dot-yellow ml-1"></span></th>
                        <th class="py-3 px-4 border-r border-[#e3e6f0]">Finish <span class="status-dot status-dot-green ml-1"></span></th>
                        <th class="py-3 px-4 border-r border-[#e3e6f0]">Overdue</th>
                        <th class="py-3 px-4">Reschedule</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#e3e6f0] text-slate-600">
                    @forelse($lineSummary as $idx => $ls)
                        <tr class="hover:bg-[#f8f9fc] transition">
                            <td class="py-2.5 px-4 border-r border-[#e3e6f0]">{{ $idx + 1 }}</td>
                            <td class="py-2.5 px-4 border-r border-[#e3e6f0] font-bold text-[#4e73df]">
                                <a href="{{ route('surat-perintaan-perbaikan.index', ['line' => $ls['line']]) }}" class="hover:underline">{{ $ls['line'] }}</a>
                            </td>
                            <td class="py-2.5 px-4 border-r border-[#e3e6f0] font-mono {{ $ls['belum_mulai'] > 0 ? 'font-bold text-[#e74a3b]' : '' }}">{{ $ls['belum_mulai'] }}</td>
                            <td class="py-2.5 px-4 border-r border-[#e3e6f0] font-mono {{ $ls['on_progress'] > 0 ? 'font-bold text-amber-600' : '' }}">{{ $ls['on_progress'] }}</td>
                            <td class="py-2.5 px-4 border-r border-[#e3e6f0] font-mono {{ $ls['finish'] > 0 ? 'font-bold text-[#1cc88a]' : '' }}">{{ $ls['finish'] }}</td>
                            <td class="py-2.5 px-4 border-r border-[#e3e6f0] font-mono {{ $ls['overdue'] > 0 ? 'font-bold text-[#e74a3b]' : '' }}">{{ $ls['overdue'] }}</td>
                            <td class="py-2.5 px-4 font-mono {{ $ls['reschedule'] > 0 ? 'font-bold text-purple-700' : '' }}">{{ $ls['reschedule'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-5 text-center text-slate-400">Belum ada kasus pada rentang filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Register Table Card --}}
    <div class="epindo-card overflow-hidden">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-[#4e73df]">Register Surat Permohonan Perbaikan — Kontrol Kesanggupan &amp; Reschedule</h2>
            <span class="text-xs font-mono text-slate-500">{{ $rows->count() }} dari {{ $totalCount }} Dokumen</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-[#f8f9fc] text-slate-600 border-b border-[#e3e6f0] font-bold text-[11px]">
                        <th class="py-3 px-3.5 border-r border-[#e3e6f0]">1. No. Surat Permintaan Perbaikan &amp; Tgl Request</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0]">2. Dari → Kepada</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0] min-w-[220px]">3. Uraian Pekerjaan &amp; Unit</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0] min-w-[185px]">4. Kesanggupan Tgl Perbaikan</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0] w-36">5. Progress &amp; Status</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0] min-w-[185px]">6. Reschedule &amp; Aksi</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0] text-center">7. Otorisasi</th>
                        <th class="py-3 px-3.5 text-right">8. Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#e3e6f0]">
                    @forelse($rows as $item)
                        @php
                            /** @var \App\Models\RepairOrder $order */
                            $order = $item['order'];
                            $sla = $item['sla'];
                            $pct = $order->progress_percent;
                            $completed = $order->isCompleted();
                            $pendingRs = $order->pendingReschedule();
                            $isDefaultCommit = ! $order->commitment_set_by_spk && $order->effective_commitment_date->equalTo($order->tanggal_request);
                            $minNextDate = $sla['target_date']->copy()->addDay();
                            $suggestedRsDate = ($sla['target_date']->gt($today) ? $sla['target_date'] : $today)->copy()->addDays(3);
                        @endphp
                        <tr class="{{ $sla['code'] === 'OVERDUE' ? 'bg-rose-50/40 hover:bg-rose-50/70' : 'bg-white hover:bg-[#f8f9fc]' }} transition">
                            <td class="py-3 px-3.5 align-top border-r border-[#e3e6f0]">
                                <div class="font-mono font-bold text-[#4e73df]">{{ $order->nomor }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">Req: <b>{{ $order->tanggal_request->format('d-m-Y') }}</b> ({{ $order->waktu_request }})</div>
                            </td>
                            <td class="py-3 px-3 align-top border-r border-[#e3e6f0]">
                                <span class="px-2 py-0.5 bg-[#4e73df] text-white rounded font-bold text-[10.5px]">{{ $order->dari_line }}</span>
                                <span class="text-slate-400 mx-0.5">→</span>
                                <span class="px-2 py-0.5 bg-slate-100 text-slate-700 border border-[#e3e6f0] rounded font-bold text-[10.5px]">{{ $order->kepada }}</span>
                            </td>
                            <td class="py-3 px-3 align-top border-r border-[#e3e6f0]">
                                @foreach($order->jobs as $jIdx => $job)
                                    <div class="leading-snug {{ $jIdx > 0 ? 'mt-1 pt-1 border-t border-slate-100' : '' }}">
                                        <span class="font-semibold text-slate-700">{{ $jIdx + 1 }}. {{ $job->jenis_pekerjaan }}</span>
                                        <span class="ml-1 px-1.5 py-0.5 bg-slate-100 text-slate-600 rounded font-mono text-[10px]">({{ $job->realisasi }}/{{ $job->unit }} {{ $job->satuan }})</span>
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-3 px-3 align-top border-r border-[#e3e6f0]">
                                @can('updateCommitmentDate', $order)
                                    <form method="POST" action="{{ route('surat-perintaan-perbaikan.commitment', $order) }}" class="space-y-1.5">
                                        @csrf
                                        @method('PATCH')
                                        <input type="date" name="commitment_date" value="{{ $sla['target_date']->format('Y-m-d') }}" min="{{ $order->tanggal_request->format('Y-m-d') }}" onchange="this.form.submit()" class="w-full px-2 py-1 bg-white border border-[#d1d3e2] rounded text-xs font-mono font-bold text-[#4e73df] focus:border-[#4e73df]">
                                        <div class="flex flex-wrap gap-1">
                                            @if($isDefaultCommit)
                                                <span class="px-1.5 py-0.5 bg-slate-100 text-slate-600 rounded text-[9.5px] font-semibold">Default Tgl Request</span>
                                            @else
                                                <span class="px-1.5 py-0.5 bg-blue-50 text-[#4e73df] rounded text-[9.5px] font-semibold">Ditetapkan SPK</span>
                                            @endif
                                            @if($sla['approved_count'] > 0)
                                                <span class="px-1.5 py-0.5 bg-purple-50 text-purple-700 rounded text-[9.5px] font-bold">Awal: {{ $order->initial_commitment_date->format('d-m-Y') }}</span>
                                            @endif
                                        </div>
                                        <span class="inline-block px-2 py-0.5 rounded border text-[10px] font-bold {{ $sla['badge_class'] }}">{{ $sla['label'] }}</span>
                                    </form>
                                @else
                                    <div class="space-y-1">
                                        <div class="font-mono font-bold text-xs text-slate-800">{{ $sla['target_date']->format('d-m-Y') }}</div>
                                        @if($isDefaultCommit)
                                            <div class="text-[10px] text-slate-400">(Default Tgl Request)</div>
                                        @endif
                                        @if($sla['approved_count'] > 0)
                                            <div class="text-[10px] text-purple-700 font-semibold">Awal: {{ $order->initial_commitment_date->format('d-m-Y') }}</div>
                                        @endif
                                        <span class="inline-block px-2 py-0.5 rounded border text-[10px] font-bold {{ $sla['badge_class'] }}">{{ $sla['label'] }}</span>
                                    </div>
                                @endcan
                            </td>
                            <td class="py-3 px-3 align-top border-r border-[#e3e6f0]">
                                <span class="inline-block px-2 py-0.5 rounded border text-[10px] font-bold mb-1.5 {{ $order->status->badgeClasses() }}">{{ $order->status->value }}</span>
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 bg-slate-200 h-2 rounded-full overflow-hidden">
                                        <div class="{{ $pct >= 100 ? 'bg-[#1cc88a]' : 'bg-[#4e73df]' }} h-full rounded-full" style="width: {{ $pct }}%"></div>
                                    </div>
                                    <span class="font-mono font-bold text-[11px] text-slate-700">{{ $pct }}%</span>
                                </div>
                            </td>
                            <td class="py-3 px-3 align-top border-r border-[#e3e6f0]">
                                @if($completed)
                                    <span class="text-[11px] text-[#1cc88a] font-bold">Finish ✓</span>
                                @elseif($pendingRs)
                                    @php
                                        $canDecide = $user->canApproveRescheduleFor($order);
                                        $approvePayload = [
                                            'actionUrl' => route('surat-perintaan-perbaikan.reschedule.decide', $order),
                                            'nomor' => $order->nomor,
                                            'line' => $order->dari_line,
                                            'category' => $pendingRs->category,
                                            'jobTitle' => $order->nama_alat ?: ($order->jobs->first()?->jenis_pekerjaan ?? ''),
                                            'proposedBy' => $pendingRs->proposed_by_name,
                                            'proposedAt' => $pendingRs->proposed_at->format('d-m-Y H:i'),
                                            'oldDate' => $pendingRs->old_date->format('d-m-Y'),
                                            'newDate' => $pendingRs->new_date->format('d-m-Y'),
                                            'daysAdded' => $pendingRs->days_added,
                                            'reason' => $pendingRs->reason,
                                            'evidenceUrl' => $pendingRs->evidence_photo_url,
                                            'canDecide' => $canDecide,
                                        ];
                                    @endphp
                                    <div class="space-y-1.5 bg-purple-50/70 p-2 rounded border border-purple-200">
                                        <div class="text-[10px] font-bold text-purple-800">Menunggu App. Requester</div>
                                        <div class="text-[10px] text-slate-600">Usulan: <b class="font-mono text-purple-900">{{ $pendingRs->new_date->format('d-m-Y') }}</b></div>
                                        <button type="button"
                                            onclick="openRescheduleApprovalModal({{ \Illuminate\Support\Js::from($approvePayload) }})"
                                            class="w-full py-1 px-2 {{ $canDecide ? 'bg-purple-600 hover:bg-purple-700 text-white' : 'bg-white text-purple-700 border border-purple-300' }} rounded text-[10px] font-bold transition">
                                            {{ $canDecide ? 'Review & Approve' : 'Lihat Usulan' }}
                                        </button>
                                    </div>
                                @else
                                    <div class="space-y-1.5">
                                        @if($sla['approved_count'] > 0)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded text-[10px] font-bold">
                                                Disetujui ({{ $sla['approved_count'] }}x)
                                            </span>
                                        @else
                                            <span class="text-[10px] text-slate-400 block">Jadwal Normal</span>
                                        @endif

                                        @can('proposeReschedule', $order)
                                            @php
                                                $requestPayload = [
                                                    'actionUrl' => route('surat-perintaan-perbaikan.reschedule.store', $order),
                                                    'nomor' => $order->nomor,
                                                    'requester' => ($order->diminta_name ?? '-').' ('.$order->dari_line.')',
                                                    'tanggalRequest' => $order->tanggal_request->format('d-m-Y'),
                                                    'currentTargetLabel' => $sla['target_date']->format('d-m-Y'),
                                                    'currentTargetIso' => $sla['target_date']->format('Y-m-d'),
                                                    'minNewDate' => $minNextDate->format('Y-m-d'),
                                                    'suggestedDate' => $suggestedRsDate->format('Y-m-d'),
                                                    'progress' => $pct,
                                                ];
                                            @endphp
                                            <button type="button"
                                                onclick="openRescheduleRequestModal({{ \Illuminate\Support\Js::from($requestPayload) }})"
                                                class="px-2.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 rounded text-[10px] font-bold flex items-center gap-1 transition">
                                                <i data-lucide="calendar-plus" class="w-3 h-3"></i> Ajukan Reschedule
                                            </button>
                                        @endcan
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-3 align-top text-center border-r border-[#e3e6f0]">
                                <div class="flex flex-col gap-1 items-center">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] {{ $order->diminta_at ? 'bg-emerald-100 text-emerald-800 font-bold' : 'bg-slate-100 text-slate-400' }}" title="{{ $order->diminta_name }}">Diminta {{ $order->diminta_at ? '✓' : '' }}</span>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] {{ $order->diperiksa_at ? 'bg-emerald-100 text-emerald-800 font-bold' : 'bg-slate-100 text-slate-400' }}" title="{{ $order->diperiksa_name }}">Diperiksa {{ $order->diperiksa_at ? '✓' : '' }}</span>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] {{ $order->diterima_at ? 'bg-emerald-100 text-emerald-800 font-bold' : 'bg-slate-100 text-slate-400' }}" title="{{ $order->diterima_name }}">Diterima {{ $order->diterima_at ? '✓' : '' }}</span>
                                </div>
                            </td>
                            <td class="py-3 px-3.5 align-top text-right">
                                <div class="flex flex-col gap-1 items-end">
                                    <a href="{{ route('surat-perintaan-perbaikan.edit', $order) }}" class="px-2.5 py-1 bg-slate-100 hover:bg-[#4e73df] hover:text-white text-slate-700 rounded text-[11px] font-bold transition w-20 text-center">Detail</a>
                                    <a href="{{ route('progress.show', $order) }}" class="px-2.5 py-1 bg-blue-50 hover:bg-[#4e73df] hover:text-white text-[#4e73df] rounded text-[11px] font-bold transition w-20 text-center">Progress</a>
                                    <a href="{{ route('surat-perintaan-perbaikan.print', $order) }}" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-700 hover:text-white text-slate-700 rounded text-[11px] font-bold transition w-20 text-center">PDF ISO</a>
                                    @can('delete', $order)
                                        <form method="POST" action="{{ route('surat-perintaan-perbaikan.destroy', $order) }}" onsubmit="return confirm('Hapus dokumen {{ $order->nomor }} dari register?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[10px] text-[#e74a3b] hover:underline mt-0.5">Hapus</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 text-center text-slate-400">Tidak ada dokumen Surat Permintaan Perbaikan yang sesuai kriteria filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection
