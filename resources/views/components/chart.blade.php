@props(['rows', 'bars' => [], 'line' => null, 'labelKey' => 'short', 'money' => false, 'lineSuffix' => '', 'summary' => ''])
@php
    // Server-drawn bar chart (up to two bar series) with an optional line on its own scale.
    // No scripts or inline styles (CSP). The same figures are in the table next to it.
    $rows = collect($rows)->values();
    $n = max($rows->count(), 1);
    [$w, $h, $left, $right, $top, $bottom] = [720, 230, 8, 8, 22, 28];
    $plotW = $w - $left - $right; $plotH = $h - $top - $bottom;
    $barKeys = array_keys($bars);
    $max = max(1, (float) $rows->flatMap(fn ($r) => collect($barKeys)->map(fn ($k) => (float) ($r[$k] ?? 0)))->max());
    $lineKey = $line ? array_key_first($line) : null;
    $lineMax = $lineKey ? max(1, (float) $rows->max(fn ($r) => (float) ($r[$lineKey] ?? 0))) : 1;
    $slot = $plotW / $n;
    $barW = min(34, ($slot * .7) / max(count($barKeys), 1));
    $fmt = fn ($v) => $money ? '$'.number_format($v / 100, $v >= 100000 ? 0 : 0) : number_format((float) $v, fmod((float) $v, 1) ? 1 : 0);
    $points = [];
@endphp
<svg class="chart" viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="{{ $summary }}" preserveAspectRatio="xMidYMid meet">
    @foreach ([0, .5, 1] as $g)
        <line class="grid-line" x1="{{ $left }}" x2="{{ $w - $right }}" y1="{{ $top + $plotH * (1 - $g) }}" y2="{{ $top + $plotH * (1 - $g) }}" />
    @endforeach
    @foreach ($rows as $i => $row)
        @php $x0 = $left + $slot * $i + ($slot - $barW * count($barKeys)) / 2; @endphp
        @foreach ($barKeys as $b => $key)
            @php $v = (float) ($row[$key] ?? 0); $bh = $plotH * $v / $max; @endphp
            <rect class="{{ $b ? 'bar-2' : 'bar' }}" x="{{ round($x0 + $barW * $b, 1) }}" y="{{ round($top + $plotH - $bh, 1) }}" width="{{ round($barW - 2, 1) }}" height="{{ round(max($bh, $v > 0 ? 1.5 : 0), 1) }}" rx="3"><title>{{ $row['label'] ?? $row[$labelKey] }}: {{ $bars[$key] }} {{ $fmt($v) }}</title></rect>
            @if ($b === 0 && $v > 0 && $n <= 13)
                <text class="value-label" x="{{ round($x0 + ($barW - 2) / 2, 1) }}" y="{{ round($top + $plotH - $bh - 5, 1) }}" text-anchor="middle">{{ $fmt($v) }}</text>
            @endif
        @endforeach
        @if ($lineKey && $row[$lineKey] !== null)
            @php $points[] = [round($left + $slot * $i + $slot / 2, 1), round($top + $plotH - $plotH * (float) $row[$lineKey] / $lineMax * .9, 1), $row[$lineKey], $row['label'] ?? $row[$labelKey]]; @endphp
        @endif
        <text class="axis-label" x="{{ round($left + $slot * $i + $slot / 2, 1) }}" y="{{ $h - 8 }}" text-anchor="middle">{{ $row[$labelKey] }}</text>
    @endforeach
    @if (count($points) > 1)
        <polyline class="line" points="{{ collect($points)->map(fn ($p) => $p[0].','.$p[1])->implode(' ') }}" />
    @endif
    @foreach (count($points) > 1 ? $points : [] as [$px, $py, $pv, $pl])
        <circle class="dot" cx="{{ $px }}" cy="{{ $py }}" r="3.5"><title>{{ $pl }}: {{ $line[$lineKey] }} {{ $pv }}{{ $lineSuffix }}</title></circle>
    @endforeach
</svg>
<div class="chart-legend" aria-hidden="true">
    @foreach ($barKeys as $b => $key)<span><i class="legend-swatch {{ $b ? 'is-2' : '' }}"></i>{{ $bars[$key] }}</span>@endforeach
    @if ($lineKey && count($points) > 1)<span><i class="legend-swatch is-line"></i>{{ $line[$lineKey] }}</span>@endif
</div>
