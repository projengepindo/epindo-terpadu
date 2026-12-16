@extends('layouts.app')

@section('title', 'Dashboard Kinerja')
@section('subtitle', $period ? 'Periode '.$period->label : 'Belum ada periode')

@section('content')
    @if (! $period)
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <p class="text-lg font-semibold text-slate-800">Belum ada periode KPI</p>
            <p class="mt-1 text-sm text-slate-500">Buat periode pertama untuk mulai mengukur kinerja.</p>
            @if (auth()->user()->canManageMaster())
                <a href="{{ route('periods.index') }}" class="mt-4 inline-flex rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Kelola Periode</a>
            @endif
        </div>
    @else
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3" data-realtime-reload>
            <form method="GET" action="{{ route('dashboard') }}" class="flex items-center gap-2">
                <label class="text-xs font-medium text-slate-500">Periode</label>
                <select name="period" onchange="this.form.submit()"
                        class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($periods as $p)
                        <option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->label }} — {{ $p->status->label() }}</option>
                    @endforeach
                </select>
            </form>

            <div class="flex items-center gap-2 text-xs">
                <x-badge :color="$period->status->badgeColor()">{{ $period->status->label() }}</x-badge>
                @if (config('erp.enabled'))
                    <span class="rounded-full bg-sky-50 px-3 py-1 font-medium text-sky-700 ring-1 ring-inset ring-sky-200">
                        ERP:
                        {{ $erpLastSync ? \Illuminate\Support\Carbon::parse($erpLastSync)->locale('id')->diffForHumans() : 'belum sinkron' }}
                    </span>
                    <button type="button" id="erp-sync-btn" onclick="window.syncErpNow({{ $period->id }})"
                            class="rounded-full bg-slate-900 px-3 py-1 font-semibold text-white hover:bg-slate-800">
                        Sinkron Sekarang
                    </button>
                    <button type="button" id="erp-toggle-btn"
                            data-url="{{ route('erp.toggle-sync-on-dashboard') }}"
                            class="rounded-full bg-slate-600 px-3 py-1 font-medium text-slate-200 hover:bg-slate-500 transition-colors"
                            title="Nonaktifkan ERP di dashboard (mencegah kinerja lambat)">
                        Toggle ERP Dashboard
                    </button>
                @else
                    <span class="rounded-full bg-slate-100 px-3 py-1 font-medium text-slate-500 ring-1 ring-inset ring-slate-200">ERP nonaktif</span>
                    <button type="button" id="erp-toggle-btn"
                            data-url="{{ route('erp.toggle-sync-on-dashboard') }}"
                            class="rounded-full bg-slate-600 px-3 py-1 font-medium text-slate-200 hover:bg-slate-500 transition-colors"
                            title="Aktifkan ERP di dashboard">
                        Toggle ERP Dashboard
                    </button>
                @endif
                @if ($pending > 0)
                    <a href="{{ route('approvals.index', ['period' => $period->id]) }}" class="rounded-full bg-amber-50 px-3 py-1 font-medium text-amber-700 ring-1 ring-inset ring-amber-200 hover:bg-amber-100">
                        {{ $pending }} menunggu persetujuan
                    </a>
                @endif
                @if (in_array(auth()->user()?->role?->value, ['super_admin', 'management', 'division_head'], true))
                    @php $engAiSummary = app(\App\Services\EngAi\EngAiSettingsService::class)->publicSummary(); @endphp
                    <button type="button" id="eng-ai-mode-btn" onclick="openEngAiModeModal()"
                            class="rounded-full bg-indigo-50 px-3 py-1 font-semibold text-indigo-700 ring-1 ring-inset ring-indigo-200 hover:bg-indigo-100 transition-colors"
                            title="Pilih mode kecepatan / provider Engineering AI tanpa restart server">
                        ⚡ AI: {{ $engAiSummary['label'] }}
                    </button>
                @endif
            </div>
        </div>

        @if (in_array(auth()->user()?->role?->value, ['super_admin', 'management', 'division_head'], true))
            <div id="eng-ai-mode-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
                <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl ring-1 ring-slate-200 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">⚡ Mode Engineering AI</h3>
                            <p class="text-[11px] text-slate-500">Pilih kecepatan &amp; provider AI — berlaku langsung tanpa restart server.</p>
                        </div>
                        <button type="button" onclick="closeEngAiModeModal()" class="text-slate-400 hover:text-slate-700 font-bold text-sm">✕</button>
                    </div>
                    <form method="POST" action="{{ route('eng-ai.settings.update') }}" class="space-y-3 text-xs">
                        @csrf
                        <div class="space-y-1.5">
                            @foreach ($engAiSummary['presets'] as $presetItem)
                                <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 cursor-pointer hover:bg-slate-50">
                                    <span class="flex items-center gap-2">
                                        <input type="radio" name="preset" value="{{ $presetItem['key'] }}"
                                               @checked($engAiSummary['preset'] === $presetItem['key'])
                                               onchange="toggleEngAiKeyField(this.value)"
                                               class="text-indigo-600 focus:ring-indigo-500">
                                        <span class="font-semibold text-slate-800">{{ $presetItem['label'] }}</span>
                                    </span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                        {{ $presetItem['badge'] }}
                                        @if ($presetItem['needs_key'])
                                            · {{ $presetItem['has_key'] ? 'Key ✓' : 'Perlu Key' }}
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <div id="eng-ai-key-wrap" class="{{ in_array($engAiSummary['preset'], ['groq', 'gemini', 'deepseek'], true) ? '' : 'hidden' }} space-y-2 rounded-xl border border-indigo-200 bg-indigo-50/50 p-3">
                            <label id="eng-ai-key-label" class="block font-bold text-indigo-900">
                                API Key {{ $engAiSummary['preset'] === 'gemini' ? 'Google Gemini' : ($engAiSummary['preset'] === 'groq' ? 'Groq Cloud' : 'Cloud AI') }}
                                <span class="font-normal text-slate-500">(kosongkan jika sudah tersimpan)</span>
                            </label>
                            <div class="flex items-center gap-1.5">
                                <input id="eng-ai-key-input" type="password" name="api_key"
                                       placeholder="{{ $engAiSummary['preset'] === 'gemini' ? 'Tempel API key Gemini (awalan AIza...)...' : 'Tempel API key Groq / Gemini / DeepSeek...' }}"
                                       class="flex-1 rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-xs focus:border-indigo-500 focus:outline-none">
                                <button type="button" onclick="toggleEngAiKeyVisibility()" title="Tampilkan / sembunyikan API key"
                                        class="rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                                    👁
                                </button>
                            </div>
                            <p id="eng-ai-key-hint" class="text-[11px] text-slate-600 leading-relaxed">
                                @if ($engAiSummary['preset'] === 'gemini')
                                    Ambil API key gratis di <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener" class="font-bold text-indigo-700 underline">aistudio.google.com/apikey</a> → klik <b>Create API Key</b> → salin kunci (awalan <code>AIza...</code>) lalu tempel di atas.
                                @elseif ($engAiSummary['preset'] === 'groq')
                                    Ambil API key gratis di <a href="https://console.groq.com/keys" target="_blank" rel="noopener" class="font-bold text-indigo-700 underline">console.groq.com/keys</a> → klik <b>Create API Key</b> lalu tempel di atas.
                                @else
                                    Tempel API key provider yang dipilih, lalu klik <b>Simpan &amp; Terapkan</b>.
                                @endif
                            </p>
                        </div>
                        <p class="text-[11px] text-slate-500">
                            Tip: <b>Google Gemini (3.5 Flash-Lite)</b> mendukung <b>AI Vision</b> (baca foto/tulisan tangan MoM otomatis) dan gratis di kuota free tier.
                        </p>
                        <div class="flex justify-end gap-2 pt-1">
                            <button type="button" onclick="closeEngAiModeModal()" class="rounded-xl border border-slate-300 px-3.5 py-2 font-semibold text-slate-600 hover:bg-slate-50">Batal</button>
                            <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 font-semibold text-white hover:bg-indigo-700">Simpan &amp; Terapkan</button>
                        </div>
                    </form>
                </div>
            </div>
            <script>
                function openEngAiModeModal() {
                    const m = document.getElementById('eng-ai-mode-modal');
                    if (!m) return;
                    m.classList.remove('hidden');
                    m.classList.add('flex');
                }
                function closeEngAiModeModal() {
                    const m = document.getElementById('eng-ai-mode-modal');
                    if (!m) return;
                    m.classList.add('hidden');
                    m.classList.remove('flex');
                }
                function toggleEngAiKeyVisibility() {
                    const inp = document.getElementById('eng-ai-key-input');
                    if (!inp) return;
                    inp.type = inp.type === 'password' ? 'text' : 'password';
                }
                function toggleEngAiKeyField(val) {
                    const w = document.getElementById('eng-ai-key-wrap');
                    const lbl = document.getElementById('eng-ai-key-label');
                    const inp = document.getElementById('eng-ai-key-input');
                    const hint = document.getElementById('eng-ai-key-hint');
                    if (!w) return;
                    const needs = ['groq', 'gemini', 'deepseek'].includes(val);
                    w.classList.toggle('hidden', !needs);
                    if (!needs) return;

                    if (val === 'gemini') {
                        lbl.innerHTML = 'API Key Google Gemini <span class="font-normal text-slate-500">(kosongkan jika sudah tersimpan)</span>';
                        inp.placeholder = 'Tempel API key Gemini (awalan AIza...)...';
                        hint.innerHTML = 'Ambil API key gratis di <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener" class="font-bold text-indigo-700 underline">aistudio.google.com/apikey</a> → klik <b>Create API Key</b> → salin kunci (awalan <code>AIza...</code>) lalu tempel di atas.';
                    } else if (val === 'groq') {
                        lbl.innerHTML = 'API Key Groq Cloud <span class="font-normal text-slate-500">(kosongkan jika sudah tersimpan)</span>';
                        inp.placeholder = 'Tempel API key Groq (awalan gsk_...)...';
                        hint.innerHTML = 'Ambil API key gratis di <a href="https://console.groq.com/keys" target="_blank" rel="noopener" class="font-bold text-indigo-700 underline">console.groq.com/keys</a> → klik <b>Create API Key</b> lalu tempel di atas.';
                    } else {
                        lbl.innerHTML = 'API Key DeepSeek Cloud <span class="font-normal text-slate-500">(kosongkan jika sudah tersimpan)</span>';
                        inp.placeholder = 'Tempel API key DeepSeek (awalan sk-...)...';
                        hint.innerHTML = 'Tempel API key dari <a href="https://platform.deepseek.com" target="_blank" rel="noopener" class="font-bold text-indigo-700 underline">platform.deepseek.com</a> lalu klik <b>Simpan &amp; Terapkan</b>.';
                    }
                    inp.focus();
                }
            </script>
        @endif

        <div id="erp-sync-badge" class="mb-5 hidden" role="status" aria-live="polite">
            <span id="erp-sync-msg"></span>
        </div>

        @if ($scope === 'company' && $company)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat label="Skor Perusahaan" :value="number_format($company['score'], 2, ',', '.')"
                        :hint="'Grade '.$company['grade']['label'].' — '.$company['grade']['name']" tone="emerald" />
                <x-stat label="Skor Terverifikasi" :value="number_format($company['approved_score'], 2, ',', '.')"
                        hint="Hanya realisasi yang sudah disetujui" tone="sky" />
                <x-stat label="KPI Terisi"
                        :value="$company['filled_count'].' / '.$company['kpi_count']"
                        :hint="'Kelengkapan '.number_format($company['completion'], 1, ',', '.').'%'" tone="violet" />
                <x-stat label="Menunggu Persetujuan" :value="$pending" hint="Realisasi yang perlu direview" tone="amber" />
            </div>

            <div class="mt-5 grid gap-5 lg:grid-cols-3">
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 lg:col-span-2">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">Tren Skor Perusahaan</p>
                            <p class="text-xs text-slate-500">6 periode terakhir</p>
                        </div>
                        <x-badge :color="$company['grade']['color']">Grade {{ $company['grade']['label'] }}</x-badge>
                    </div>
                    <div class="mt-4 h-64"><canvas id="trendChart"></canvas></div>
                </div>

                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <p class="text-sm font-semibold text-slate-800">Peringkat Divisi</p>
                    <p class="text-xs text-slate-500">Berdasarkan skor periode ini</p>
                    <div class="mt-4 h-64"><canvas id="divisionChart"></canvas></div>
                </div>
            </div>

            <div class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Kinerja per Divisi</p>
                        <p class="text-xs text-slate-500">Klik detail untuk melihat rincian departemen dan KPI.</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Divisi</th>
                                <th class="px-5 py-3 text-center">Dept</th>
                                <th class="px-5 py-3">Kelengkapan</th>
                                <th class="px-5 py-3 text-right">Skor</th>
                                <th class="px-5 py-3 text-right">Terverifikasi</th>
                                <th class="px-5 py-3">Grade</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($company['divisions'] as $row)
                                @php
                                    $completion = $row['kpi_count'] > 0 ? ($row['filled_count'] / $row['kpi_count']) * 100 : 0;
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-slate-900">{{ $row['division']->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $row['division']->code }} · {{ $row['division']->head_name ?? '—' }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-center text-slate-600">{{ $row['division']->departments->count() }}</td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="h-1.5 w-24 overflow-hidden rounded-full bg-slate-100">
                                                <div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, $completion) }}%"></div>
                                            </div>
                                            <span class="text-xs text-slate-500">{{ number_format($completion, 0, ',', '.') }}%</span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-slate-900">{{ number_format($row['score'], 2, ',', '.') }}</td>
                                    <td class="px-5 py-3 text-right text-slate-600">{{ number_format($row['approved_score'], 2, ',', '.') }}</td>
                                    <td class="px-5 py-3"><x-badge :color="$row['grade']['color']">{{ $row['grade']['label'] }}</x-badge></td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ route('reports.index', ['period' => $period->id, 'division' => $row['division']->id]) }}"
                                           class="text-xs font-semibold text-emerald-700 hover:text-emerald-900">Detail →</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif ($scope === 'division' && $division)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat label="Skor Divisi" :value="number_format($division['score'], 2, ',', '.')"
                        :hint="'Grade '.$division['grade']['label'].' — '.$division['grade']['name']" tone="emerald" />
                <x-stat label="Skor Terverifikasi" :value="number_format($division['approved_score'], 2, ',', '.')" hint="Realisasi yang sudah disetujui" tone="sky" />
                <x-stat label="KPI Terisi" :value="$division['filled_count'].' / '.$division['kpi_count']"
                        :hint="'Bobot tercakup '.number_format($division['weight_covered'], 1, ',', '.').'%'" tone="violet" />
                <x-stat label="Menunggu Persetujuan" :value="$pending" hint="Di lingkungan divisi Anda" tone="amber" />
            </div>

            <div class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="border-b border-slate-200 px-5 py-4">
                    <p class="text-sm font-semibold text-slate-800">Kinerja Departemen — {{ $division['division']->name }}</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Departemen</th>
                                <th class="px-5 py-3 text-center">KPI</th>
                                <th class="px-5 py-3">Kelengkapan</th>
                                <th class="px-5 py-3 text-right">Skor</th>
                                <th class="px-5 py-3">Grade</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($division['departments'] as $dept)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-slate-900">{{ $dept['department']->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $dept['department']->head_name ?? '—' }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-center text-slate-600">{{ $dept['filled_count'] }}/{{ $dept['kpi_count'] }}</td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="h-1.5 w-24 overflow-hidden rounded-full bg-slate-100">
                                                <div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, $dept['completion']) }}%"></div>
                                            </div>
                                            <span class="text-xs text-slate-500">{{ number_format($dept['completion'], 0, ',', '.') }}%</span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-slate-900">{{ number_format($dept['score'], 2, ',', '.') }}</td>
                                    <td class="px-5 py-3"><x-badge :color="$dept['grade']['color']">{{ $dept['grade']['label'] }}</x-badge></td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ route('reports.index', ['period' => $period->id, 'division' => $division['division']->id, 'department' => $dept['department']->id]) }}"
                                           class="text-xs font-semibold text-emerald-700 hover:text-emerald-900">Detail →</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif ($scope === 'department' && $department)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat label="Skor Departemen" :value="number_format($department['score'], 2, ',', '.')"
                        :hint="'Grade '.$department['grade']['label'].' — '.$department['grade']['name']" tone="emerald" />
                <x-stat label="Skor Terverifikasi" :value="number_format($department['approved_score'], 2, ',', '.')" hint="Sudah disetujui atasan" tone="sky" />
                <x-stat label="Kelengkapan" :value="number_format($department['completion'], 1, ',', '.').'%'"
                        :hint="$department['filled_count'].' dari '.$department['kpi_count'].' KPI terisi'" tone="violet" />
                <x-stat label="Realisasi Disetujui" :value="$department['approved_count']" :hint="$department['submitted_count'].' menunggu review'" tone="amber" />
            </div>

            <div class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">{{ $department['department']->name }} — {{ $period->label }}</p>
                        <p class="text-xs text-slate-500">Total bobot KPI: {{ number_format($department['weight_total'], 1, ',', '.') }}%</p>
                    </div>
                    @if (auth()->user()->role->canInput())
                        <a href="{{ route('actuals.index', ['period' => $period->id, 'department' => $department['department']->id]) }}"
                           class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800">Input Realisasi</a>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">KPI</th>
                                <th class="px-5 py-3 text-right">Bobot</th>
                                <th class="px-5 py-3 text-right">Target</th>
                                <th class="px-5 py-3 text-right">Realisasi</th>
                                <th class="px-5 py-3 text-right">Pencapaian</th>
                                <th class="px-5 py-3 text-right">Skor</th>
                                <th class="px-5 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($department['items'] as $item)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-slate-900">{{ $item['kpi']->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $item['kpi']->code }} · {{ $item['kpi']->unit }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-right text-slate-600">{{ number_format($item['weight'], 1, ',', '.') }}%</td>
                                    <td class="px-5 py-3 text-right text-slate-600">{{ $item['target'] !== null ? number_format($item['target'], 2, ',', '.') : '—' }}</td>
                                    <td class="px-5 py-3 text-right font-medium text-slate-900">{{ $item['value'] !== null ? number_format($item['value'], 2, ',', '.') : '—' }}</td>
                                    <td class="px-5 py-3 text-right">
                                        @if ($item['achievement_percent'] !== null)
                                            <span class="{{ $item['achievement_percent'] >= 100 ? 'text-emerald-700' : ($item['achievement_percent'] >= 90 ? 'text-amber-700' : 'text-rose-700') }} font-semibold">
                                                {{ number_format($item['achievement_percent'], 1, ',', '.') }}%
                                            </span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-slate-900">{{ $item['score'] !== null ? number_format($item['score'], 2, ',', '.') : '—' }}</td>
                                    <td class="px-5 py-3">
                                        @if ($item['status'])
                                            <x-badge :color="$item['status']->badgeColor()">{{ $item['status']->label() }}</x-badge>
                                        @else
                                            <x-badge color="zinc">Belum diisi</x-badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                Akun Anda belum terhubung ke divisi/departemen. Hubungi administrator.
            </div>
        @endif
    @endif
@endsection

@push('scripts')
    <script>
        // ERP Dashboard Sync Toggle
        document.addEventListener('DOMContentLoaded', function() {
            var toggleBtn = document.getElementById('erp-toggle-btn');
            if (!toggleBtn) return;

            toggleBtn.addEventListener('click', function() {
                var btn = this;
                var url = btn.getAttribute('data-url');

                fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                        'Content-Type': 'application/json',
                    },
                })
                .then(response => response.json())
                .then(data => {
                    if (data.ok) {
                        var isEnabled = data.erp_sync_on_dashboard;
                        var text = isEnabled ? 'Aktifkan ERP di dashboard' : 'Nonaktifkan ERP di dashboard';
                        var badgeClass = isEnabled ? 'bg-sky-50 text-sky-700 ring-sky-200' : 'bg-slate-100 text-slate-500 ring-slate-200';

                        btn.innerHTML = text;
                        btn.className = 'rounded-full bg-slate-600 px-3 py-1 font-medium text-slate-200 hover:bg-slate-500 transition-colors';
                        btn.title = isEnabled ? 'Nonaktifkan ERP di dashboard' : 'Aktifkan ERP di dashboard';

                        // Update the ERP status display
                        var erpSpans = document.querySelectorAll('span');
                        erpSpans.forEach(function(span) {
                            if (span.textContent.includes('ERP') || span.textContent.includes('ERP nonaktif')) {
                                if (isEnabled) {
                                    span.innerHTML = 'ERP: <span class="'+badgeClass+'">Aktif</span>';
                                } else {
                                    span.innerHTML = 'ERP nonaktif';
                                }
                            }
                        });

                        // Show feedback
                        alert('Sukses: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Gagal mengubah status ERP');
                });
            });
        });
    </script>

    @if ($scope === 'company' && $company)
        <script>
            const trend = @json($trend);
            const divisions = @json($company['divisions']->map(fn ($d) => ['name' => $d['division']->name, 'score' => $d['score']])->values());

            const labels = trend.map(t => t.label);

            new Chart(document.getElementById('trendChart'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Skor (semua input)',
                            data: trend.map(t => t.score),
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16,185,129,0.12)',
                            fill: true,
                            tension: 0.35,
                            pointRadius: 3,
                        },
                        {
                            label: 'Terverifikasi',
                            data: trend.map(t => t.approved_score),
                            borderColor: '#0ea5e9',
                            borderDash: [5, 4],
                            fill: false,
                            tension: 0.35,
                            pointRadius: 3,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { y: { suggestedMin: 60, suggestedMax: 110, grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } },
                    plugins: { legend: { labels: { boxWidth: 10, usePointStyle: true } } },
                },
            });

            new Chart(document.getElementById('divisionChart'), {
                type: 'bar',
                data: {
                    labels: divisions.map(d => d.name.replace('Divisi ', '')),
                    datasets: [{ label: 'Skor', data: divisions.map(d => d.score), backgroundColor: '#334155', borderRadius: 6 }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { x: { suggestedMin: 60, suggestedMax: 110, grid: { color: '#f1f5f9' } }, y: { grid: { display: false } } },
                    plugins: { legend: { display: false } },
                },
            });
        </script>
    @endif
@endpush
