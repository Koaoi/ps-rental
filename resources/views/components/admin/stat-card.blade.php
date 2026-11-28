@props(['label', 'value', 'hint' => null, 'tone' => null])

<div {{ $attributes->class(['card', 'stat', 'stat-'.$tone => $tone]) }}>
    <p class="stat-label">{{ $label }}</p>
    <p class="stat-value">{{ $value }}</p>
    @if ($hint)
        <p class="stat-hint">{{ $hint }}</p>
    @endif
</div>