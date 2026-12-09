@php
    $activeKey = $activeMenuKey ?? 'overview';
    $chemExpanded = in_array($activeKey, ['chemical', 'chemical-jadwal-kuras', 'chemical-aktual-mtc', 'chemical-data-kuras', 'chemical-umur-larutan'], true);
    $labExpanded = in_array($activeKey, ['lab', 'lab-summary'], true);
    $loadingExpanded = in_array($activeKey, ['loading', 'loading-uninspected', 'loading-detail', 'loading-all-items'], true);
    $forecastExpanded = in_array($activeKey, ['forecast-planning', 'planning', 'incoming'], true);
    $standarExpanded = in_array($activeKey, ['standar-loading', 'tipe-jig', 'repair-jig', 'history-jig', 'stok-material'], true);
    $sbMonth = $month ?? 12;
    $sbYear = $year ?? 2026;
    $slug = $profile['slug'];
@endphp

<aside id="line-modules-sidebar" class="w-full sm:w-52 md:w-56 shrink-0 rounded-xl overflow-hidden shadow-md bg-gradient-to-b from-[#4e73df] to-[#224abe] text-white">
    <div class="px-3.5 py-3 border-b border-white/15 flex items-center justify-between">
        <div>
            <div class="text-[9.5px] uppercase tracking-widest text-blue-100 font-bold">Menu Line</div>
            <div class="text-sm font-extrabold">{{ $profile['display'] }} ({{ count($modules) }} Modul)</div>
        </div>
        <span class="px-2 py-0.5 rounded bg-white/20 text-[10px] font-mono font-bold">{{ $sbYear }}</span>
    </div>

    <nav class="p-1.5 flex sm:flex-col overflow-x-auto sm:overflow-x-visible gap-0.5">
        @foreach($modules as $mItem)
            @if($mItem['key'] === 'chemical')
                <div class="shrink-0 sm:shrink space-y-1">
                    <button type="button" onclick="document.getElementById('chemical-submenu-card')?.classList.toggle('hidden')"
                        data-line-module="chemical"
                        class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $chemExpanded ? 'bg-white/20 text-white font-extrabold' : 'text-white/90 hover:bg-white/12 font-medium' }}">
                        <span class="flex items-center gap-2 min-w-0">
                            <i data-lucide="flask-conical" class="w-3.5 h-3.5 shrink-0 text-blue-100"></i>
                            <span class="truncate">Chemical</span>
                        </span>
                        <i data-lucide="{{ $chemExpanded ? 'chevron-down' : 'chevron-right' }}" class="hidden sm:inline w-3 h-3 shrink-0 text-white/80"></i>
                    </button>

                    <div id="chemical-submenu-card" class="{{ $chemExpanded ? '' : 'hidden' }} sm:mx-1 rounded-lg bg-white text-slate-700 p-1.5 shadow-sm space-y-0.5">
                        @foreach([
                            'chemical-jadwal-kuras' => 'Jadwal Kuras',
                            'chemical-aktual-mtc' => 'Aktual MTC Chemical',
                            'chemical-data-kuras' => 'Data Kuras',
                            'chemical-umur-larutan' => 'Umur Larutan',
                            'chemical' => 'Control Harian',
                        ] as $subKey => $subLbl)
                            <a href="{{ route('line.home', ['line' => $slug, 'month' => $sbMonth, 'year' => $sbYear, 'module' => $subKey]) }}"
                                class="block px-2.5 py-1.5 rounded-md text-[11.5px] transition {{ $activeKey === $subKey ? 'bg-blue-50 text-[#4e73df] font-extrabold' : 'hover:bg-slate-100 text-slate-700 font-medium' }}">
                                {{ $subLbl }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @elseif($mItem['key'] === 'lab')
                <div class="shrink-0 sm:shrink space-y-1">
                    <button type="button" onclick="document.getElementById('lab-submenu-card')?.classList.toggle('hidden')"
                        data-line-module="lab"
                        class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $labExpanded ? 'bg-white/20 text-white font-extrabold' : 'text-white/90 hover:bg-white/12 font-medium' }}">
                        <span class="flex items-center gap-2 min-w-0">
                            <i data-lucide="test-tubes" class="w-3.5 h-3.5 shrink-0 text-blue-100"></i>
                            <span class="truncate">Lab</span>
                        </span>
                        <i data-lucide="{{ $labExpanded ? 'chevron-down' : 'chevron-right' }}" class="hidden sm:inline w-3 h-3 shrink-0 text-white/80"></i>
                    </button>

                    <div id="lab-submenu-card" class="{{ $labExpanded ? '' : 'hidden' }} sm:mx-1 rounded-lg bg-white text-slate-700 p-1.5 shadow-sm space-y-0.5">
                        @foreach(['lab' => 'Hasil Analisa', 'lab-summary' => 'Summary Analisa'] as $subKey => $subLbl)
                            <a href="{{ route('line.home', ['line' => $slug, 'month' => $sbMonth, 'year' => $sbYear, 'module' => $subKey]) }}"
                                class="block px-2.5 py-1.5 rounded-md text-[11.5px] transition {{ $activeKey === $subKey ? 'bg-blue-50 text-[#4e73df] font-extrabold' : 'hover:bg-slate-100 text-slate-700 font-medium' }}">
                                {{ $subLbl }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @elseif($mItem['key'] === 'loading')
                {{-- Expandable Loading Menu (Matching Screenshot 1: Loading + Loading Belum Diinspeksi) --}}
                <div class="shrink-0 sm:shrink space-y-1">
                    <button type="button" onclick="document.getElementById('loading-submenu-card')?.classList.toggle('hidden')"
                        data-line-module="loading"
                        class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $loadingExpanded ? 'bg-white/20 text-white font-extrabold' : 'text-white/90 hover:bg-white/12 font-medium' }}">
                        <span class="flex items-center gap-2 min-w-0">
                            <i data-lucide="package-plus" class="w-3.5 h-3.5 shrink-0 text-blue-100"></i>
                            <span class="truncate">Loading</span>
                        </span>
                        <i data-lucide="{{ $loadingExpanded ? 'chevron-down' : 'chevron-right' }}" class="hidden sm:inline w-3 h-3 shrink-0 text-white/80"></i>
                    </button>

                    <div id="loading-submenu-card" class="{{ $loadingExpanded ? '' : 'hidden' }} sm:mx-1 rounded-lg bg-white text-slate-700 p-1.5 shadow-sm space-y-0.5">
                        <a href="{{ route('loading.shifts', ['line' => $slug, 'month' => $sbMonth, 'year' => $sbYear]) }}"
                            class="block px-2.5 py-1.5 rounded-md text-[11.5px] transition {{ in_array($activeKey, ['loading', 'loading-detail', 'loading-all-items'], true) ? 'bg-blue-50 text-[#4e73df] font-extrabold' : 'hover:bg-slate-100 text-slate-700 font-medium' }}">
                            Loading
                        </a>
                        <a href="{{ route('loading.shifts', ['line' => $slug, 'month' => $sbMonth, 'year' => $sbYear, 'uninspected' => 1]) }}"
                            class="block px-2.5 py-1.5 rounded-md text-[11.5px] transition {{ $activeKey === 'loading-uninspected' ? 'bg-amber-50 text-amber-800 font-extrabold' : 'hover:bg-slate-100 text-slate-700 font-medium' }}">
                            Loading Belum Diinspeksi
                        </a>
                    </div>
                </div>
            @elseif($mItem['key'] === 'forecast-planning')
                <div class="shrink-0 sm:shrink space-y-1">
                    <button type="button" onclick="document.getElementById('forecast-submenu-card')?.classList.toggle('hidden')"
                        data-line-module="forecast-planning"
                        class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $forecastExpanded ? 'bg-white/20 text-white font-extrabold' : 'text-white/90 hover:bg-white/12 font-medium' }}">
                        <span class="flex items-center gap-2 min-w-0">
                            <i data-lucide="calendar-range" class="w-3.5 h-3.5 shrink-0 text-blue-100"></i>
                            <span class="truncate">Forecast &amp; Planning</span>
                        </span>
                        <i data-lucide="{{ $forecastExpanded ? 'chevron-down' : 'chevron-right' }}" class="hidden sm:inline w-3 h-3 shrink-0 text-white/80"></i>
                    </button>

                    <div id="forecast-submenu-card" class="{{ $forecastExpanded ? '' : 'hidden' }} sm:mx-1 rounded-lg bg-white text-slate-700 p-1.5 shadow-sm space-y-0.5">
                        @foreach([
                            'forecast-planning' => 'Forecast',
                            'planning' => 'Planning',
                            'incoming' => 'Incoming',
                        ] as $subKey => $subLbl)
                            <a href="{{ route('line.home', ['line' => $slug, 'month' => $sbMonth, 'year' => $sbYear, 'module' => $subKey]) }}"
                                class="block px-2.5 py-1.5 rounded-md text-[11.5px] transition {{ $activeKey === $subKey ? 'bg-blue-50 text-[#4e73df] font-extrabold' : 'hover:bg-slate-100 text-slate-700 font-medium' }}">
                                {{ $subLbl }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @elseif($mItem['key'] === 'standar-loading')
                <div class="shrink-0 sm:shrink space-y-1">
                    <button type="button" onclick="document.getElementById('standar-loading-submenu-card')?.classList.toggle('hidden')"
                        data-line-module="standar-loading"
                        class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $standarExpanded ? 'bg-white/20 text-white font-extrabold' : 'text-white/90 hover:bg-white/12 font-medium' }}">
                        <span class="flex items-center gap-2 min-w-0">
                            <i data-lucide="sliders" class="w-3.5 h-3.5 shrink-0 text-blue-100"></i>
                            <span class="truncate">Standar Loading</span>
                        </span>
                        <i data-lucide="{{ $standarExpanded ? 'chevron-down' : 'chevron-right' }}" class="hidden sm:inline w-3 h-3 shrink-0 text-white/80"></i>
                    </button>

                    <div id="standar-loading-submenu-card" class="{{ $standarExpanded ? '' : 'hidden' }} sm:mx-1 rounded-lg bg-white text-slate-700 p-1.5 shadow-sm space-y-0.5">
                        @foreach([
                            'standar-loading' => 'Standar Loading',
                            'tipe-jig' => 'Tipe JIG',
                            'repair-jig' => 'Repair JIG',
                            'history-jig' => 'History JIG',
                            'stok-material' => 'Stok Material',
                        ] as $subKey => $subLbl)
                            <a href="{{ route('line.home', ['line' => $slug, 'month' => $sbMonth, 'year' => $sbYear, 'module' => $subKey]) }}"
                                class="block px-2.5 py-1.5 rounded-md text-[11.5px] transition {{ $activeKey === $subKey ? 'bg-blue-50 text-[#4e73df] font-extrabold' : 'hover:bg-slate-100 text-slate-700 font-medium' }}">
                                {{ $subLbl }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                @php $isAct = $mItem['key'] === $activeKey; @endphp
                <a href="{{ route('line.home', ['line' => $slug, 'month' => $sbMonth, 'year' => $sbYear, 'module' => $mItem['key']]) }}"
                    data-line-module="{{ $mItem['key'] }}"
                    class="shrink-0 sm:shrink flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[12px] transition {{ $isAct ? 'bg-white text-[#2e59d9] font-extrabold shadow-xs' : 'text-white/90 hover:bg-white/12 font-medium' }}">
                    <span class="flex items-center gap-2 min-w-0">
                        <i data-lucide="{{ $mItem['icon'] }}" class="w-3.5 h-3.5 shrink-0 {{ $isAct ? 'text-[#4e73df]' : 'text-blue-200' }}"></i>
                        <span class="truncate">{{ $mItem['label'] }}</span>
                    </span>
                    <i data-lucide="chevron-right" class="hidden sm:inline w-3 h-3 shrink-0 {{ $isAct ? 'text-[#4e73df]' : 'text-white/45' }}"></i>
                </a>
            @endif
        @endforeach
    </nav>
</aside>
