@props(['rows' => 6])

<div {{ $attributes->class('skeleton-overlay') }} aria-hidden="true">
    @for ($i = 0; $i < $rows; $i++)
        <span class="skeleton" style="height: 18px; width: {{ 55 + (($i * 17) % 40) }}%"></span>
    @endfor
</div>