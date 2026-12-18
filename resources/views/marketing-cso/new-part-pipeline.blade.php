@extends('layouts.erp', [
    'title' => 'Pipeline New Part (Tahap b → f) — Marketing & CSO',
    'breadcrumbs' => [
        ['label' => 'Operasional'],
        ['label' => 'Marketing & CSO', 'url' => route('marketing-cso.index', ['tab' => 'new-part'])],
        ['label' => 'Pipeline New Part (b → f)'],
    ],
])

@section('content')
<div class="space-y-4">
    {{-- Header + Filter --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('marketing-cso.index', ['tab' => 'new-part']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                        ← Kembali ke Arsip New Part
                    </a>
                    <h1 class="text-base sm:text-lg font-extrabold text-slate-800">
                        Pipeline New Part (b. Hitung Harga → c. Penawaran → d. Trial Eng → e. Approval Customer → f. Master Regular)
                    </h1>
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Halaman khusus pemrosesan tahapan New Part. Data pada tahap yang sudah di-approval otomatis <b>terkunci (🔒)</b> agar tidak berubah secara tidak sengaja.
                </p>
            </div>
            @if($canViewCbdPrice)
                <div class="flex items-center gap-2">
                    <a href="{{ route('cbd.index') }}" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-[#d1d3e2]">
                        Buka CBD Calculator
                    </a>
                </div>
            @endif
        </div>

        <form method="GET" action="{{ route('marketing-cso.new-parts.pipeline') }}" class="flex flex-wrap items-end gap-2.5 pt-2 border-t border-[#e3e6f0] text-xs">
            <div class="min-w-52">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Pilih New Part</label>
                <select name="part" onchange="this.form.submit()" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg bg-white font-semibold">
                    <option value="">Semua New Part ({{ $allNewParts->count() }})</option>
                    @foreach($allNewParts as $opt)
                        <option value="{{ $opt->id }}" @selected($selectedId === $opt->id)>{{ $opt->code }} — {{ $opt->part_name }} ({{ $opt->customer_name }})</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-1 min-w-44">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Cari Kode / Part / Customer</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="Ketik kata kunci..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-[#4e73df] hover:bg-[#3b5fc9] text-white font-bold">Filter</button>
            @if($selectedId > 0 || $search !== '')
                <a href="{{ route('marketing-cso.new-parts.pipeline') }}" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">Reset</a>
            @endif
        </form>
    </div>

    {{-- Pipeline Cards --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden divide-y divide-[#e3e6f0]">
        @forelse($newParts as $np)
            @php
                $engSum = $engineeringSummaries[$np->id] ?? [
                    'trial_approved' => false,
                    'qcpc_approved' => false,
                    'quality_signed' => false,
                    'quality_judgement' => null,
                    'quality_signer' => null,
                    'fully_approved' => false,
                    'ka_eng_name' => null,
                    'trial_date' => null,
                ];
                $isPromoted = $np->stage === 'promoted_regular';
                $isCancelled = $np->stage === 'cancelled';
                $isCustApproved = $np->approval_customer === 'approved';
                $isAllLocked = $isPromoted || $isCustApproved || $isCancelled;
                $isTrialLocked = $isAllLocked || ($engSum['fully_approved'] && $engSum['quality_signed']);
                $negSum = $negotiationSummaries[$np->id] ?? ['saved' => false, 'harga_deal' => null, 'mkt_signed' => false, 'prod_signed' => false, 'fully_signed' => false];
                $cbdMeta = is_array($engSum['cbd_meta'] ?? null) ? $engSum['cbd_meta'] : [];
                $jigReq = is_array($engSum['jig_request'] ?? null) ? $engSum['jig_request'] : [];
                $jigNeed = $cbdMeta['jig_need'] ?? null;
                $jigStatus = $jigReq['status'] ?? null;
            @endphp

            <div class="p-4 space-y-3 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-mono font-extrabold text-[#4e73df] text-sm">{{ $np->code }}</span> ·
                        <span class="font-extrabold text-slate-900 text-sm">{{ $np->part_name }}</span>
                        <span class="text-slate-500">({{ $np->customer_name }} · Line <b>{{ $np->standar_line }}</b> · {{ $np->warna ?: '-' }} {{ $np->mikron }}µm · {{ $np->luas_dm2 }} dm²)</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        @if($isCancelled)
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800">
                                ✕ DIBATALKAN
                            </span>
                            @if(!empty($canCancelNewPart))
                                <form method="POST" action="{{ route('marketing-cso.new-parts.restore', $np) }}" class="inline">
                                    @csrf
                                    <button type="submit" style="background:#047857; color:#ffffff; padding:2px 8px; border-radius:6px; font-size:10px; font-weight:700; border:none; cursor:pointer;">↺ Aktifkan</button>
                                </form>
                            @endif
                        @elseif($isAllLocked)
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-800 text-white">
                                🔒 TERKUNCI (APPROVED)
                            </span>
                        @endif
                        @if(!$isPromoted && !$isCancelled && !empty($canCancelNewPart))
                            <form method="POST" action="{{ route('marketing-cso.new-parts.cancel', $np) }}" class="inline" onsubmit="return confirm('Tandai New Part {{ $np->code }} sebagai DIBATALKAN?');">
                                @csrf
                                <button type="submit" style="background:#fee2e2; color:#b91c1c; border:1px solid #fecaca; padding:2px 8px; border-radius:6px; font-size:10px; font-weight:700; cursor:pointer;">✕ Batalkan</button>
                            </form>
                        @endif
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $isPromoted ? 'bg-emerald-100 text-emerald-700' : ($isCancelled ? 'bg-rose-100 text-rose-700' : 'bg-blue-100 text-blue-800') }}">
                            {{ strtoupper(str_replace('_', ' ', $np->stage)) }}
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 bg-[#f8f9fc] p-3 rounded-xl border border-[#e3e6f0]">
                    {{-- b. Hitung Harga --}}
                    @if($canViewCbdPrice)
                        <form method="POST" action="{{ route('marketing-cso.new-parts.price', $np) }}" class="flex flex-wrap items-center gap-1.5">
                            @csrf
                            <span class="font-bold text-slate-600 w-24 shrink-0">b. Harga (Rp):</span>
                            <input type="number" step="1" min="1" name="harga_hitung" value="{{ $np->harga_hitung }}" placeholder="Hitung harga" required @disabled($isAllLocked)
                                   class="flex-1 px-2 py-1 border border-[#d1d3e2] rounded font-mono {{ $isAllLocked ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white' }}">
                            @if($isAllLocked)
                                <span class="px-2 py-1 rounded bg-slate-200 text-slate-600 font-bold text-[10px]">🔒 Terkunci</span>
                            @else
                                <button type="submit" class="px-2.5 py-1 bg-slate-700 hover:bg-slate-800 text-white rounded font-bold text-[10.5px]">Simpan</button>
                                <a href="{{ route('cbd.index', ['new_part' => $np->id]) }}" class="px-2 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded font-bold text-[10.5px] whitespace-nowrap">CBD →</a>
                            @endif
                        </form>
                    @else
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="font-bold text-slate-600 w-24 shrink-0">b. Harga (Rp):</span>
                            <span class="px-2.5 py-1 rounded bg-slate-100 text-slate-500 border border-slate-200 font-bold text-[10.5px]">🔒 Akses CBD &amp; Harga Terbatas</span>
                        </div>
                    @endif

                    {{-- c. Kirim Penawaran --}}
                    <form method="POST" action="{{ route('marketing-cso.new-parts.quotation', $np) }}" class="flex flex-wrap items-center gap-1.5">
                        @csrf
                        <span class="font-bold text-slate-600 w-24 shrink-0">c. Penawaran:</span>
                        <input type="text" name="no_penawaran" value="{{ $np->no_penawaran }}" placeholder="No. Penawaran" required @disabled($isAllLocked)
                               class="flex-1 px-2 py-1 border border-[#d1d3e2] rounded font-mono {{ $isAllLocked ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white' }}">
                        <input type="date" name="tgl_penawaran" value="{{ $np->tgl_penawaran?->toDateString() ?? now()->toDateString() }}" required @disabled($isAllLocked)
                               class="px-1.5 py-1 border border-[#d1d3e2] rounded {{ $isAllLocked ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white' }}">
                        @if($isAllLocked)
                            <span class="px-2 py-1 rounded bg-slate-200 text-slate-600 font-bold text-[10px]">🔒 Terkunci</span>
                        @else
                            <button type="submit" class="px-2.5 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded font-bold text-[10.5px]">Kirim</button>
                        @endif
                    </form>

                    {{-- d. Trial & Tes Engineering --}}
                    <div class="space-y-1.5">
                        <form method="POST" action="{{ route('marketing-cso.new-parts.trial', $np) }}" class="flex flex-wrap items-center gap-1.5">
                            @csrf
                            <span class="font-bold text-slate-600 w-24 shrink-0">d. Trial Eng:</span>
                            <select name="hasil_trial_engineering" @disabled($isTrialLocked) class="px-2 py-1 border border-[#d1d3e2] rounded font-bold {{ $isTrialLocked ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : 'bg-white' }}">
                                <option value="ok" @selected($np->hasil_trial_engineering === 'ok')>OK</option>
                                <option value="ng" @selected($np->hasil_trial_engineering === 'ng')>NG</option>
                            </select>
                            <input type="date" name="tgl_trial" value="{{ $engSum['trial_date'] ?? $np->tgl_trial?->toDateString() ?? now()->toDateString() }}" required @disabled($isTrialLocked)
                                   class="px-1.5 py-1 border border-[#d1d3e2] rounded font-mono text-[11px] {{ $isTrialLocked ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white' }}">
                            <input type="text" name="catatan_engineering" value="{{ $np->catatan_engineering }}" placeholder="Hasil tes..." @disabled($isTrialLocked)
                                   class="flex-1 min-w-28 px-2 py-1 border border-[#d1d3e2] rounded {{ $isTrialLocked ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white' }}">
                            @if($isTrialLocked)
                                <span class="px-2 py-1 rounded bg-emerald-100 text-emerald-900 font-bold text-[10px]">🔒 Terkunci</span>
                            @else
                                <button type="submit" class="px-2.5 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded font-bold text-[10.5px]">Update</button>
                            @endif
                        </form>
                        <div class="flex flex-wrap items-center gap-1.5 pl-0 sm:pl-24 text-[10.5px]">
                            <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $np, 'doc' => 'trial']) }}"
                               class="px-2 py-0.5 rounded font-bold border transition {{ $engSum['trial_approved'] ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-blue-50 text-blue-800 border-blue-300 hover:bg-blue-100' }}">
                                📋 Form Trial {{ $np->standar_line }} {{ $engSum['trial_approved'] ? '(🔒 Approved)' : '(Isi/ERP)' }}
                            </a>
                            <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $np, 'doc' => 'qcpc']) }}"
                               class="px-2 py-0.5 rounded font-bold border transition {{ $engSum['qcpc_approved'] ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-cyan-50 text-cyan-800 border-cyan-300 hover:bg-cyan-100' }}">
                                📑 Form QCPC {{ $np->standar_line }} {{ $engSum['qcpc_approved'] ? '(🔒 Approved)' : '(Isi)' }}
                            </a>
                            <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $np, 'doc' => 'qcpc-cover']) }}"
                               class="px-2 py-0.5 rounded font-bold border bg-slate-100 text-slate-800 border-slate-300 hover:bg-slate-200 transition">
                                📄 Sampul QCPC
                            </a>
                            @if($jigNeed === 'Perlu' || !empty($jigReq))
                                <a href="{{ route('marketing-cso.new-parts.jig-request', $np) }}"
                                   style="display:inline-block; padding:2px 8px; border-radius:4px; font-weight:800; text-decoration:none; {{ $jigStatus === 'closed' ? 'background:#dcfce7; color:#166534; border:1px solid #86efac;' : ($jigStatus === 'open' ? 'background:#fef3c7; color:#92400e; border:1px solid #fcd34d;' : 'background:#1e3a8a; color:#ffffff;') }}">
                                    🛠️ Form Jig {{ $jigStatus === 'closed' ? '(🔒 Closed)' : ($jigStatus === 'open' ? '(⏳ Open)' : '→') }}
                                </a>
                            @endif
                            @if($engSum['quality_signed'])
                                <span class="px-2 py-0.5 rounded font-bold border {{ $engSum['quality_judgement'] === 'OK' ? 'bg-emerald-100 text-emerald-900 border-emerald-300' : 'bg-red-100 text-red-900 border-red-300' }}">
                                    ✍️ Quality Check: {{ $engSum['quality_judgement'] }} ({{ $engSum['quality_signer'] }})
                                </span>
                            @else
                                <span class="text-amber-700 font-semibold">⚠ Belum TTD SPV Quality</span>
                            @endif
                            @if($engSum['fully_approved'])
                                <span class="text-emerald-700 font-bold">✓ Approved Ka.Eng ({{ $engSum['ka_eng_name'] }})</span>
                            @else
                                <span class="text-amber-700 font-semibold">⚠ Belum Approved Ka.Eng</span>
                            @endif
                        </div>
                    </div>

                    {{-- e. Approval Harga Customer & Form Penawaran Hasil Negosiasi --}}
                    <div class="space-y-1.5">
                        <form method="POST" action="{{ route('marketing-cso.new-parts.approval', $np) }}" class="flex flex-wrap items-center gap-1.5">
                            @csrf
                            <span class="font-bold text-slate-600 w-24 shrink-0">e. Appr Cust:</span>
                            <select name="approval_customer" @disabled($isAllLocked) class="px-2 py-1 border border-[#d1d3e2] rounded font-bold {{ $isAllLocked ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : 'bg-white' }}">
                                <option value="approved" @selected($np->approval_customer === 'approved')>Approved</option>
                                <option value="rejected" @selected($np->approval_customer === 'rejected')>Rejected</option>
                            </select>
                            <input type="hidden" name="tgl_approval_customer" value="{{ now()->toDateString() }}">
                            @if($canViewCbdPrice)
                                <input type="number" step="1" name="harga_approved" value="{{ $np->harga_approved ?? $np->harga_hitung }}" placeholder="Harga Deal" @disabled($isAllLocked)
                                       class="w-28 px-2 py-1 border border-[#d1d3e2] rounded font-mono {{ $isAllLocked ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white' }}">
                            @endif
                            @if($isAllLocked)
                                <span class="px-2 py-1 rounded bg-emerald-100 text-emerald-900 font-bold text-[10px]">🔒 Approved</span>
                            @elseif($canViewCbdPrice)
                                <button type="submit" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded font-bold text-[10.5px]">Simpan</button>
                            @else
                                <span class="px-2 py-1 rounded bg-slate-100 text-slate-500 font-bold text-[10px]">🔒 Harga Terbatas</span>
                            @endif
                        </form>
                        @if($isCustApproved && !$isPromoted && !$isCancelled && !empty($canUnlockApproved))
                            <div class="pl-0 sm:pl-24">
                                <form method="POST" action="{{ route('marketing-cso.new-parts.approval.unlock', $np) }}" onsubmit="return confirm('Buka kunci Approval Customer untuk revisi {{ $np->code }}?');">
                                    @csrf
                                    <button type="submit" style="background:#fef3c7; color:#92400e; border:1px solid #fcd34d; padding:2px 8px; border-radius:4px; font-size:10px; font-weight:800; cursor:pointer;">
                                        🔓 Buka Kunci Approval (Revisi)
                                    </button>
                                </form>
                            </div>
                        @endif
                        @if($canViewCbdPrice)
                            <div class="flex flex-wrap items-center gap-1.5 pl-0 sm:pl-24 text-[10.5px]">
                                <a href="{{ route('marketing-cso.new-parts.negotiation', $np) }}"
                                   class="px-2 py-0.5 rounded font-bold border transition {{ $negSum['fully_signed'] ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-amber-50 hover:bg-amber-100 text-amber-900 border-amber-300' }}">
                                    🤝 Form Penawaran Hasil Negosiasi {{ $negSum['fully_signed'] ? '(🔒 2 Ka.Div)' : '→' }}
                                </a>
                                <span class="text-[10px] font-semibold {{ $negSum['mkt_signed'] ? 'text-emerald-700' : 'text-slate-500' }}">Ka.Div Mkt: {{ $negSum['mkt_signed'] ? '✓' : 'Pending' }}</span>
                                <span class="text-[10px] font-semibold {{ $negSum['prod_signed'] ? 'text-emerald-700' : 'text-slate-500' }}">Ka.Div Prod: {{ $negSum['prod_signed'] ? '✓' : 'Pending' }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- f. Masuk ke Data Master sebagai Part Regular --}}
                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <span class="text-[11px] text-slate-500">
                        Trial Eng: <b class="{{ $np->hasil_trial_engineering === 'ok' ? 'text-emerald-700' : 'text-amber-700' }}">{{ strtoupper($np->hasil_trial_engineering ?: 'PENDING') }}</b> ·
                        Approval Customer: <b class="{{ $np->approval_customer === 'approved' ? 'text-emerald-700' : 'text-amber-700' }}">{{ strtoupper($np->approval_customer ?: 'PENDING') }}</b>
                    </span>
                    @if(!$isPromoted)
                        <form method="POST" action="{{ route('marketing-cso.new-parts.promote', $np) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 btn-epindo-green rounded-lg font-extrabold text-[11px]">
                                f. Masukkan ke Master Part Regular →
                            </button>
                        </form>
                    @else
                        <span class="text-emerald-700 font-extrabold text-[11px]">🔒✓ Sudah Bergabung di Master Part Regular</span>
                    @endif
                </div>
            </div>
        @empty
            <div class="p-8 text-center text-slate-400 text-xs">Belum ada New Part pada pipeline.</div>
        @endforelse
    </div>
</div>
@endsection
