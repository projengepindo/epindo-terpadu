<div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-slate-500">Total Meeting Bulan Ini</div>
        <div class="text-xl font-extrabold font-mono text-slate-900">{{ $meetingStats['total'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-[#4e73df]">Meeting Internal</div>
        <div class="text-xl font-extrabold font-mono text-[#4e73df]">{{ $meetingStats['internal'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-amber-700">Meeting Eksternal</div>
        <div class="text-xl font-extrabold font-mono text-amber-700">{{ $meetingStats['external'] }}</div>
    </div>
    <div class="bg-white border border-slate-300 rounded p-3">
        <div class="text-[10px] font-bold uppercase text-emerald-700">Approved &amp; Terkunci</div>
        <div class="text-xl font-extrabold font-mono text-emerald-700">{{ $meetingStats['approved'] }}</div>
    </div>
</div>

<div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
    <div class="bg-slate-800 text-white px-3.5 py-2 flex items-center justify-between text-xs font-bold">
        <span>{{ $sub === 'external' ? 'Meeting Eksternal (Customer)' : 'Meeting Internal' }} — {{ $monthNames[$month] }} {{ $year }}</span>
        <span class="font-mono text-[11px] text-slate-300">{{ $meetings->count() }} dokumen</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-[11px]">
            <thead>
                <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                    <th class="py-2 px-2.5 border-r border-slate-200">Kode MoM</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">Tanggal</th>
                    <th class="py-2 px-2.5 border-r border-slate-200">Judul / Pimpinan / Customer</th>
                    <th class="py-2 px-2.5 border-r border-slate-200 text-center">Action Items</th>
                    <th class="py-2 px-2.5 border-r border-slate-200 text-center">Status &amp; Kunci</th>
                    <th class="py-2 px-2.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($meetings as $m)
                    @php $locked = $m->isApprovedLocked(); @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono font-bold text-slate-800">{{ $m->code }}</td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono whitespace-nowrap">{{ $m->meeting_date?->format('Y-m-d') }}</td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200">
                            <div class="font-bold text-slate-800">{{ $m->title }}</div>
                            <div class="text-[10px] text-slate-500">
                                @if($m->customer_name)Customer: <strong>{{ $m->customer_name }}</strong> · @endif
                                Pimpinan: <strong>{{ $m->auditor_or_leader ?: ($m->creator?->name ?? '-') }}</strong>
                                @if($m->start_time) · Jam <span class="font-mono">{{ $m->start_time }}</span>@endif
                            </div>
                            @if(!empty($m->attendees))
                                <div class="text-[10px] text-slate-600 mt-0.5">
                                    Peserta: {{ collect($m->attendees)->pluck('name')->filter()->implode(', ') }}
                                </div>
                            @endif
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 text-center font-mono">
                            {{ $m->actionItems->where('status', 'closed')->count() }}/{{ $m->actionItems->count() }} closed
                        </td>
                        <td class="py-1.5 px-2.5 border-r border-slate-200 text-center">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $statusBadge[$m->status] ?? 'bg-slate-100 text-slate-600' }}">{{ strtoupper($m->status) }}</span>
                            @if($locked)
                                <div class="mt-0.5"><span class="px-1.5 py-0.5 rounded bg-slate-900 text-white text-[9px] font-bold">TERKUNCI (MR)</span></div>
                                <div class="text-[9px] text-slate-500">{{ $m->approvedBy?->name }}</div>
                            @elseif($m->approval_status === 'checked_mr')
                                <div class="mt-0.5"><span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[9px] font-bold">DIPERIKSA MR</span></div>
                                <div class="text-[9px] text-slate-500">{{ $m->checkedBy?->name }}</div>
                            @else
                                <div class="text-[9px] text-slate-400 mt-0.5">Menunggu Periksa MR</div>
                            @endif
                        </td>
                        <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                            <a href="{{ route('meetings.show', $m) }}" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-800 text-[10px] font-bold">Detail</a>
                            <a href="{{ route('meetings.print', $m) }}" target="_blank" class="px-2 py-1 rounded bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-[10px] font-bold ml-1">Cetak</a>
                            @if(! $locked && !empty($canActAsMr))
                                @if($m->approval_status !== 'checked_mr')
                                    <form method="POST" action="{{ route('meetings.mr-check', $m) }}" class="inline ml-1">
                                        @csrf
                                        <button type="submit" class="px-2 py-1 rounded bg-amber-600 hover:bg-amber-700 text-white text-[10px] font-bold">Periksa (MR)</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('meetings.approve', $m) }}" class="inline ml-1">
                                    @csrf
                                    <button type="submit" class="px-2 py-1 rounded bg-slate-900 text-white text-[10px] font-bold">Approve (MR)</button>
                                </form>
                            @elseif($locked && $isSuperAdmin)
                                <form method="POST" action="{{ route('meetings.unlock', $m) }}" class="inline ml-1">
                                    @csrf
                                    <button type="submit" class="px-2 py-1 rounded bg-rose-600 text-white text-[10px] font-bold">Unlock</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-8 text-center text-slate-400">Belum ada dokumen meeting pada {{ $monthNames[$month] }} {{ $year }}.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
