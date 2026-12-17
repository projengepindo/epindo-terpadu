{{-- ===================================================================== --}}
{{-- TOOLS TAMBAH / KURANGI MASTER ITEM & JADWAL (SST, THICKNESS, ANALISA) --}}
{{-- ===================================================================== --}}
@if(!empty($canManageQaSchedule) && in_array($tab, ['sst', 'thickness', 'analisa'], true))
    <details class="bg-white border border-slate-300 rounded-lg overflow-hidden shadow-2xs">
        <summary class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200/70 cursor-pointer flex items-center justify-between text-xs font-extrabold text-slate-800 select-none">
            <span class="flex items-center gap-1.5">
                <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                Kelola Master Item &amp; Jadwal {{ strtoupper($tab) }} (Tambah / Kurangi)
            </span>
            <span class="text-[10px] font-semibold text-slate-500">Klik untuk buka/tutup</span>
        </summary>

        <div class="p-3.5 border-t border-slate-200 space-y-3 text-xs">
            {{-- 1. MASTER ITEM SST (Grup Warna per Line) --}}
            @if($tab === 'sst')
                <form method="POST" action="{{ route('qa-master.sst-groups.store') }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Line *</label>
                        <select name="line_code" required class="px-2.5 py-1.5 border border-slate-300 rounded bg-white font-bold">
                            @foreach($lines as $lc)<option value="{{ $lc }}">{{ $lc }}</option>@endforeach
                        </select>
                    </div>
                    <div class="min-w-[200px] flex-1">
                        <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Nama Grup Warna / Item SST *</label>
                        <input type="text" name="group_name" required placeholder="mis. Blue, Yellow, Black Iron, Nimuden" class="w-full px-2.5 py-1.5 border border-slate-300 rounded">
                    </div>
                    <button type="submit" class="px-3.5 py-1.5 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded font-bold">+ Tambah Item SST</button>
                </form>

                <div class="flex flex-wrap gap-1.5 pt-1">
                    @foreach($allColorGroups ?? [] as $cg)
                        <form method="POST" action="{{ route('qa-master.sst-groups.toggle', $cg) }}" class="inline">
                            @csrf
                            @method('PATCH')
                            <button type="submit"
                                    class="px-2.5 py-1 rounded border text-[11px] font-bold transition {{ $cg->is_active ? 'bg-emerald-50 border-emerald-300 text-emerald-900 hover:bg-rose-50 hover:border-rose-300 hover:text-rose-800' : 'bg-slate-100 border-slate-300 text-slate-400 line-through hover:bg-emerald-50 hover:text-emerald-800' }}"
                                    title="Klik untuk {{ $cg->is_active ? 'nonaktifkan (kurangi)' : 'aktifkan kembali' }}">
                                <span class="font-mono">{{ $cg->line_code }}</span> · {{ $cg->group_name }} {{ $cg->is_active ? '✓' : '✕' }}
                            </button>
                        </form>
                    @endforeach
                </div>

            {{-- 2. MASTER ITEM THICKNESS (Tambah / Kurangi Line) --}}
            @elseif($tab === 'thickness')
                <p class="text-[11px] text-slate-600">Pilih line produksi yang masuk ke Master Schedule harian <strong>Thickness</strong> (klik tombol line untuk menambah atau mengurangi):</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($lines as $lc)
                        @php $isOn = (bool) ($thicknessLineStatus[$lc] ?? true); @endphp
                        <form method="POST" action="{{ route('qa-master.program-lines.toggle') }}" class="inline">
                            @csrf
                            <input type="hidden" name="program_code" value="thickness">
                            <input type="hidden" name="line_code" value="{{ $lc }}">
                            <input type="hidden" name="is_active" value="{{ $isOn ? '0' : '1' }}">
                            <button type="submit"
                                    class="px-3 py-1.5 rounded border font-mono text-xs font-extrabold transition {{ $isOn ? 'bg-emerald-600 text-white border-emerald-700 hover:bg-rose-600' : 'bg-slate-100 text-slate-500 border-slate-300 hover:bg-emerald-600 hover:text-white' }}">
                                {{ $lc }} — {{ $isOn ? 'AKTIF (Klik Kurangi)' : 'OFF (Klik Tambah)' }}
                            </button>
                        </form>
                    @endforeach
                </div>

            {{-- 3. MASTER ITEM & JADWAL ANALISA LARUTAN --}}
            @elseif($tab === 'analisa')
                <form method="POST" action="{{ route('qa-master.analisa.store') }}" class="grid grid-cols-1 md:grid-cols-12 gap-2 items-end bg-slate-50 p-2.5 rounded border border-slate-200">
                    @csrf
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Line *</label>
                        <select name="line_code" required class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white font-bold">
                            @foreach($lines as $lc)<option value="{{ $lc }}" @selected($lineFilter === $lc)>{{ $lc }}</option>@endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Nama Proses / Tangki *</label>
                        <input type="text" name="process_name" required placeholder="mis. Degreasing" class="w-full px-2 py-1.5 border border-slate-300 rounded">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Check Point *</label>
                        <input type="text" name="check_point" required placeholder="mis. NaOH / pH" class="w-full px-2 py-1.5 border border-slate-300 rounded">
                    </div>
                    <div class="md:col-span-3">
                        <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Jadwal Hari (Sen–Jum)</label>
                        <div class="grid grid-cols-5 gap-1">
                            @foreach(['Mon' => 'Sen', 'Tue' => 'Sel', 'Wed' => 'Rab', 'Thu' => 'Kam', 'Fri' => 'Jum'] as $dCode => $dLbl)
                                <select name="days[{{ $dCode }}]" title="{{ $dLbl }}" class="px-1 py-1 border border-slate-300 rounded bg-white text-[10px] font-mono">
                                    <option value="">{{ $dLbl }}:-</option>
                                    <option value="O" @selected(in_array($dCode, ['Mon', 'Wed', 'Fri'], true))>{{ $dLbl }}:O</option>
                                    <option value="OO">{{ $dLbl }}:OO</option>
                                    <option value="OOO">{{ $dLbl }}:OOO</option>
                                </select>
                            @endforeach
                        </div>
                    </div>
                    <div class="md:col-span-1">
                        <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Min–Max</label>
                        <div class="flex gap-1">
                            <input type="number" step="any" name="min_value" placeholder="Min" class="w-1/2 px-1 py-1.5 border border-slate-300 rounded font-mono text-[10px]">
                            <input type="number" step="any" name="max_value" placeholder="Max" class="w-1/2 px-1 py-1.5 border border-slate-300 rounded font-mono text-[10px]">
                        </div>
                    </div>
                    <div class="md:col-span-2 flex gap-1">
                        <input type="text" name="unit" placeholder="g/L" class="w-14 px-1.5 py-1.5 border border-slate-300 rounded font-mono text-[10px]">
                        <button type="submit" class="flex-1 px-2.5 py-1.5 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded font-bold">+ Tambah</button>
                    </div>
                </form>

                <div class="max-h-56 overflow-y-auto border border-slate-200 rounded">
                    <table class="w-full text-left border-collapse text-[10.5px]">
                        <thead class="sticky top-0 bg-slate-100 border-b border-slate-300 text-slate-600">
                            <tr>
                                <th class="py-1 px-2">Line</th>
                                <th class="py-1 px-2">Proses &amp; Check Point</th>
                                <th class="py-1 px-2">Jadwal Hari</th>
                                <th class="py-1 px-2 text-center">Status</th>
                                <th class="py-1 px-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($allAnalisaMasterSchedules ?? [] as $as)
                                <tr class="{{ $as->is_active ? '' : 'bg-slate-50 opacity-60' }}">
                                    <td class="py-1 px-2 font-mono font-bold">{{ $as->line_code }}</td>
                                    <td class="py-1 px-2"><strong>{{ $as->process_name }}</strong> — {{ $as->check_point }}</td>
                                    <td class="py-1 px-2 font-mono">{{ $as->frequencyLabel() }}</td>
                                    <td class="py-1 px-2 text-center">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $as->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $as->is_active ? 'AKTIF' : 'OFF' }}</span>
                                    </td>
                                    <td class="py-1 px-2 text-right whitespace-nowrap">
                                        @if($as->is_active)
                                            <form method="POST" action="{{ route('qa-master.analisa.destroy', $as) }}" class="inline" onsubmit="return confirm('Kurangi/nonaktifkan item analisa {{ $as->line_code }} · {{ $as->check_point }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 font-bold text-[10px]">Kurangi</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('qa-master.analisa.update', $as) }}" class="inline">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="is_active" value="1">
                                                <button type="submit" class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold text-[10px]">Aktifkan</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </details>
@endif
