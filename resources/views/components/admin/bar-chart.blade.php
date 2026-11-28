@props(['rows' => [], 'height' => 180])

@php($max = max(1, (int) collect($rows)->max('total')))
@php($count = count($rows))

<div x-data="{ tip: null }" {{ $attributes->class('chart') }} style="--h: {{ $height }}px">
    <div class="chart-cols">
        @foreach ($rows as $i => $row)
            @php($pos = $i < 2 ? 'tip-left' : ($i >= $count - 2 ? 'tip-right' : ''))
            <div class="chart-col" tabindex="0"
                 x-on:mouseenter="tip = {{ $i }}" x-on:mouseleave="tip = null"
                 x-on:focus="tip = {{ $i }}" x-on:blur="tip = null">
                <div class="chart-plot">
                    <div class="chart-bar" style="height: {{ max(1, (int) round($row['total'] / $max * 100)) }}%"></div>
                </div>
                <span class="chart-label">{{ $row['label'] }}</span>
                <div class="chart-tip {{ $pos }}" x-show="tip === {{ $i }}" x-cloak>{{ $row['tooltip'] }}</div>
            </div>
        @endforeach
    </div>
</div>