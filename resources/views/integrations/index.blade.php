@extends('layouts.app')

@section('title', 'Integrasi Data')
@section('subtitle', 'Sumber data ERP, mesin, dan API')

@section('content')
    @if (session('ingest_token'))
        <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-5"
             x-data="{ copied: false }">
            <p class="text-sm font-semibold text-amber-900">Token ingest baru — simpan sekarang, hanya ditampilkan sekali</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <code class="flex-1 break-all rounded-xl bg-white px-3 py-2 font-mono text-xs text-slate-800 ring-1 ring-amber-200">{{ session('ingest_token') }}</code>
                <button type="button"
                        @click="navigator.clipboard.writeText('{{ session('ingest_token') }}'); copied = true; setTimeout(() => copied = false, 2000)"
                        class="rounded-xl bg-amber-600 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-700"
                        x-text="copied ? 'Tersalin' : 'Salin'"></button>
            </div>
            <p class="mt-2 text-xs text-amber-800">Gunakan token ini di header <span class="font-mono">Authorization: Bearer &lt;token&gt;</span> saat mengirim data ke endpoint ingest.</p>
        </div>
    @endif

    @if (session('erp_sync_result'))
        @php $syncResult = session('erp_sync_result'); @endphp
        @if (! empty($syncResult['errors']))
            <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <p class="font-semibold">Sebagian pemetaan ERP gagal:</p>
                <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs">
                    @foreach ($syncResult['errors'] as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif

    @if ($erpDriver === 'api' && ! $erpApiConfigured)
        <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">API key ERP belum dikonfigurasi</p>
            <p class="mt-1 text-xs">Isi <span class="font-mono">ERP_API_KEY</span> di <span class="font-mono">.env</span> dengan kunci dari aplikasi ERP EPINDO, lalu jalankan <span class="font-mono">php artisan config:clear</span>.</p>
        </div>
    @endif

    <div class="mb-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200"
         x-data="{ showMapping: false }">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div>
                <div class="flex items-center gap-2">
                    <p class="text-sm font-semibold text-slate-800">Sinkronisasi ERP (read-only)</p>
                    <x-badge :color="config('erp.enabled') ? 'emerald' : 'amber'">
                        {{ config('erp.enabled') ? 'Aktif' : 'Nonaktif' }}
                    </x-badge>
                    <x-badge color="zinc">{{ strtoupper($erpDriver) }}</x-badge>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    @if ($erpDriver === 'api' || $erpDriver === 'auto')
                        API <span class="font-mono">{{ $erpApiBase }}</span>
                        · {{ $erpApiBase === 'internal://epindo-erp-kpi' ? 'Integrasi internal aktif (tanpa API key)' : ($erpApiConfigured ? 'API key terpasang' : 'API key belum diisi') }}
                    @endif
                    @if ($erpDriver === 'database' || $erpDriver === 'auto')
                        Koneksi <span class="font-mono">{{ config('erp.connection') }}</span>
                        · {{ config('database.connections.'.config('erp.connection').'.database') }}
                    @endif
                    · {{ $mappings->count() }} pemetaan KPI
                </p>
            </div>
            <div class="flex items-center gap-2">
                <form method="POST" action="{{ route('integrations.erp.test') }}">
                    @csrf
                    <button type="submit"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        Uji Koneksi
                    </button>
                </form>
                <button type="button" @click="showMapping = !showMapping"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        x-text="showMapping ? 'Sembunyikan pemetaan' : 'Lihat pemetaan'"></button>
            </div>
        </div>

        <form method="POST" action="{{ route('integrations.erp.sync') }}" class="flex flex-wrap items-end gap-3 px-5 py-4">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-500">Periode</label>
                <select name="period_id" class="mt-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach (\App\Models\KpiPeriod::ordered()->limit(24)->get() as $p)
                        <option value="{{ $p->id }}" @selected($erpPeriod?->id === $p->id)>{{ $p->label }} — {{ $p->status->label() }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex items-center gap-2 pb-2 text-xs text-slate-600">
                <input type="checkbox" name="approve" value="1" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                Langsung setujui
            </label>
            <label class="flex items-center gap-2 pb-2 text-xs text-slate-600">
                <input type="checkbox" name="force" value="1" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                Timpa data manual yang disetujui
            </label>
            <label class="flex items-center gap-2 pb-2 text-xs text-slate-600">
                <input type="checkbox" name="dry_run" value="1" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                Uji hitung (dry-run)
            </label>
            <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">
                Sinkron sekarang
            </button>
            <p class="pb-2 text-[11px] text-slate-400">
                Jadwal otomatis tiap 15 menit bila <span class="font-mono">ERP_ENABLED=true</span> dan <span class="font-mono">ERP_DRIVER=api</span>.
                Perubahan data lokal (simpan/ubah/hapus) langsung dikirim ke semua klien melalui WebSocket.
            </p>
        </form>

        <div id="erp-sync-badge" class="mx-5 mb-4 hidden" role="status" aria-live="polite">
            <span id="erp-sync-msg"></span>
        </div>

        <div x-show="showMapping" x-cloak class="overflow-x-auto border-t border-slate-200">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Kode</th>
                        <th class="px-5 py-3">KPI</th>
                        <th class="px-5 py-3">Departemen</th>
                        <th class="px-5 py-3">Sumber</th>
                        <th class="px-5 py-3">Tipe hasil</th>
                        <th class="px-5 py-3 text-right">Nilai terakhir</th>
                        <th class="px-5 py-3">Sinkron terakhir</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($mappings as $mapping)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-mono text-xs text-slate-500">{{ $mapping->code }}</td>
                            <td class="px-5 py-3">
                                <p class="font-medium text-slate-900">{{ $mapping->kpi?->name ?? '—' }}</p>
                                <p class="text-xs text-slate-400">{{ $mapping->kpi?->code }}</p>
                                @php $sourceTables = $mapping->sourceTables(); @endphp
                                @if (! empty($sourceTables))
                                    <p class="mt-0.5 font-mono text-[10px] text-slate-400">{{ implode(' + ', $sourceTables) }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-600">{{ $mapping->kpi?->department?->name ?? '—' }}</td>
                            <td class="px-5 py-3">
                                <x-badge :color="$mapping->isApi() ? 'sky' : 'zinc'">{{ $mapping->sourceLabel() }}</x-badge>
                                @if ($mapping->isApi())
                                    <p class="mt-1 font-mono text-[11px] text-slate-400">{{ $mapping->api_endpoint }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-600">{{ $mapping->resultTypeLabel() }}</td>
                            <td class="px-5 py-3 text-right text-xs text-slate-700">
                                {{ $mapping->last_value !== null ? number_format((float) $mapping->last_value, 2, ',', '.') : '—' }}
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-500">
                                {{ $mapping->last_synced_at?->locale('id')->translatedFormat('d M H:i') ?? 'belum pernah' }}
                            </td>
                            <td class="px-5 py-3">
                                @if ($mapping->last_error)
                                    <x-badge color="rose">Error</x-badge>
                                    <p class="mt-1 max-w-xs truncate text-[11px] text-rose-600" title="{{ $mapping->last_error }}">{{ $mapping->last_error }}</p>
                                @elseif (! $mapping->is_active)
                                    <x-badge color="zinc">Nonaktif</x-badge>
                                @else
                                    <x-badge color="emerald">Siap</x-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-8 text-center text-sm text-slate-500">Belum ada pemetaan ERP. Jalankan seeder atau tambahkan mapping.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- KAMUS DATA ERP: pemetaan line & tabel eksisting project_epindo --}}
    <div class="mb-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-slate-800">
                    Kamus Data ERP
                    <span class="font-mono text-xs font-normal text-slate-400">{{ config('database.connections.epindo_master.database', 'project_epindo') }}</span>
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Pemetaan line aplikasi ke tabel eksisting ERP. Kode <span class="font-mono">PHC1</span> selalu dinormalisasi menjadi <span class="font-mono">PHC</span>.
                </p>
            </div>
            <x-badge color="sky">{{ count($erpLines) }} line</x-badge>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Line</th>
                        <th class="px-5 py-3">Kode ERP</th>
                        <th class="px-5 py-3">Alias</th>
                        <th class="px-5 py-3">Tabel Inspeksi</th>
                        <th class="px-5 py-3">Tabel NG</th>
                        <th class="px-5 py-3">Shift / Loading</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($erpLines as $line)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3">
                                <p class="font-medium text-slate-900">{{ $line['name'] }}</p>
                                <p class="font-mono text-[11px] text-slate-400">{{ $line['code'] }}</p>
                            </td>
                            <td class="px-5 py-3">
                                <x-badge color="indigo">{{ $line['erp_code'] }}</x-badge>
                            </td>
                            <td class="px-5 py-3 font-mono text-[11px] text-slate-500">{{ implode(', ', $line['aliases']) }}</td>
                            <td class="px-5 py-3 font-mono text-[11px] text-slate-600">{{ $line['tables']['inspeksi'] ?? '—' }}</td>
                            <td class="px-5 py-3 font-mono text-[11px] text-slate-600">{{ $line['tables']['ng_inspeksi'] ?? '—' }}</td>
                            <td class="px-5 py-3 font-mono text-[11px] text-slate-600">
                                {{ $line['tables']['shift'] ?? '—' }}<br>
                                {{ $line['tables']['loading'] ?? '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="grid gap-5 border-t border-slate-200 px-5 py-4 sm:grid-cols-2">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Master Data ERP</p>
                <ul class="mt-2 space-y-1 text-xs text-slate-600">
                    @foreach ($erpMasterTables as $key => $meta)
                        <li>
                            <span class="font-mono text-slate-800">{{ $meta['table'] }}</span>
                            <span class="text-slate-400">· {{ $meta['label'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Sumber Data KPI/OPAC</p>
                <ul class="mt-2 space-y-1 text-xs text-slate-600">
                    @foreach ($erpKpiSources as $group)
                        <li>
                            <span class="font-medium text-slate-800">{{ $group['label'] }}</span>
                            <span class="font-mono text-[10px] text-slate-400">({{ implode(', ', $group['tables']) }})</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5">
            <details class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200" open>
                <summary class="cursor-pointer text-sm font-semibold text-slate-800">Tambah Sumber Integrasi</summary>
                <p class="mt-1 text-xs text-slate-500">Sumber bisa berupa ERP, mesin/PLC, atau skrip yang mengirim data via API.</p>

                <form method="POST" action="{{ route('integrations.store') }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Nama</label>
                        <input name="name" required placeholder="Contoh: MES Plating Line 1"
                               class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-500">Tipe</label>
                            <select name="type" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="erp">ERP</option>
                                <option value="machine">Mesin / PLC</option>
                                <option value="api">REST API</option>
                                <option value="csv">Import CSV</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500">Auth</label>
                            <select name="auth_type" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                                <option value="bearer">Bearer</option>
                                <option value="api_key">API Key</option>
                                <option value="basic">Basic</option>
                                <option value="none">Tanpa auth</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Base URL (opsional)</label>
                        <input name="base_url" placeholder="https://erp.perusahaan.local/api"
                               class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500">API Key Sumber (opsional)</label>
                        <input name="api_key" placeholder="Disimpan terenkripsi"
                               class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Mapping (JSON, opsional)</label>
                        <textarea name="mapping" rows="3" placeholder='{"energy":"PLT-04"}'
                                  class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 font-mono text-xs focus:border-emerald-500 focus:outline-none"></textarea>
                    </div>
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        Aktif
                    </label>
                    <button type="submit" class="w-full rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">
                        Simpan &amp; Buat Token
                    </button>
                </form>
            </details>

            <div class="rounded-2xl bg-slate-900 p-5 text-slate-200">
                <p class="text-sm font-semibold text-white">Kontrak Endpoint Ingest</p>
                <p class="mt-1 text-xs text-slate-400">POST <span class="font-mono text-emerald-300">/api/ingest/{id}</span></p>
                <pre class="mt-3 overflow-x-auto rounded-xl bg-black/40 p-3 text-[11px] leading-relaxed text-slate-300">curl -X POST {{ url('/api/ingest/1') }} \
  -H "Authorization: Bearer TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "period": "{{ now()->format('Y-m') }}",
    "submit": false,
    "items": [
      {"kpi_code":"PLT-04","actual_value":1.08}
    ]
  }'</pre>
                <p class="mt-2 text-[11px] text-slate-400">
                    <span class="font-semibold text-slate-300">submit</span> = true jika data langsung diajukan untuk persetujuan.
                    Realisasi yang sudah disetujui tidak akan ditimpa.
                </p>
            </div>
        </div>

        <div class="space-y-5 lg:col-span-2">
            <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="border-b border-slate-200 px-5 py-4">
                    <p class="text-sm font-semibold text-slate-800">Sumber Terdaftar</p>
                    <p class="text-xs text-slate-500">{{ $sources->count() }} sumber integrasi</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($sources as $source)
                        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div class="flex items-center gap-2">
                                    <p class="font-medium text-slate-900">{{ $source->name }}</p>
                                    <x-badge :color="$source->is_active ? 'emerald' : 'zinc'">{{ $source->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $source->typeLabel() }}
                                    @if ($source->base_url) · {{ $source->base_url }} @endif
                                    · {{ $source->logs_count }} log
                                    · sinkron terakhir {{ $source->last_synced_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'belum pernah' }}
                                </p>
                                <p class="mt-0.5 font-mono text-[11px] text-slate-400">
                                    {{ $source->token_hash ? 'token aktif' : 'token belum dibuat' }}
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <form method="POST" action="{{ route('integrations.rotate', $source) }}"
                                      onsubmit="return confirm('Rotasi token {{ $source->name }}? Token lama langsung tidak berlaku.')">
                                    @csrf
                                    <button class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Rotasi Token</button>
                                </form>
                                <form method="POST" action="{{ route('integrations.destroy', $source) }}"
                                      onsubmit="return confirm('Hapus sumber {{ $source->name }}?')">
                                    @csrf @method('DELETE')
                                    <button class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Hapus</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="px-5 py-10 text-center text-sm text-slate-500">Belum ada sumber integrasi.</p>
                    @endforelse
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="border-b border-slate-200 px-5 py-4">
                    <p class="text-sm font-semibold text-slate-800">Log Integrasi Terakhir</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Waktu</th>
                                <th class="px-5 py-3">Sumber</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3">Keterangan</th>
                                <th class="px-5 py-3 text-right">Record</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($logs as $log)
                                <tr>
                                    <td class="px-5 py-3 text-xs text-slate-500">{{ $log->created_at?->locale('id')->translatedFormat('d M H:i') }}</td>
                                    <td class="px-5 py-3 text-xs text-slate-700">{{ $log->source?->name ?? '—' }}</td>
                                    <td class="px-5 py-3">
                                        <x-badge :color="match($log->status) { 'success' => 'emerald', 'partial' => 'amber', default => 'rose' }">{{ $log->status }}</x-badge>
                                    </td>
                                    <td class="px-5 py-3 text-xs text-slate-500">{{ $log->message }}</td>
                                    <td class="px-5 py-3 text-right text-xs text-slate-600">{{ $log->records_affected }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-8 text-center text-sm text-slate-500">Belum ada log.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
