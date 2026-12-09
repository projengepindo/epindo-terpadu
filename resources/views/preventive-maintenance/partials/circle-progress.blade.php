@php
    $pctVal = $pct ?? null;
    $size = $size ?? 18;
    $r = 7.5;
    $cx = 9;
    $cy = 9;
@endphp
@if($pctVal === null)
    <span class="text-slate-300 font-mono text-[10px]">-</span>
@elseif($pctVal <= 0)
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 18 18" class="inline-block align-middle" title="0% selesai (Terjadwal)">
        <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r }}" fill="#ffffff" stroke="#111827" stroke-width="1.5"/>
    </svg>
@elseif($pctVal >= 100)
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 18 18" class="inline-block align-middle" title="100% selesai">
        <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r }}" fill="#111827" stroke="#111827" stroke-width="1.5"/>
    </svg>
@else
    @php
        $angle = ($pctVal / 100) * 2 * M_PI;
        $x2 = round($cx + $r * sin($angle), 3);
        $y2 = round($cy - $r * cos($angle), 3);
        $largeArc = $pctVal > 50 ? 1 : 0;
        $d = "M {$cx} {$cy} L {$cx} " . ($cy - $r) . " A {$r} {$r} 0 {$largeArc} 1 {$x2} {$y2} Z";
    @endphp
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 18 18" class="inline-block align-middle" title="{{ number_format($pctVal, 1) }}% selesai">
        <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r }}" fill="#ffffff" stroke="#111827" stroke-width="1.5"/>
        <path d="{{ $d }}" fill="#111827"/>
    </svg>
@endif
