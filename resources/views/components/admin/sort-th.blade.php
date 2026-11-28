@props(['field', 'label', 'sort' => ['', 'asc'], 'align' => null])

@php($active = $sort[0] === $field)

<th {{ $attributes->class(['num' => $align === 'right']) }}
    aria-sort="{{ $active ? ($sort[1] === 'desc' ? 'descending' : 'ascending') : 'none' }}">
    <button type="button" class="th-sort {{ $active ? 'is-sorted' : '' }}" data-dir="{{ $active ? $sort[1] : '' }}"
            wire:click="sortBy('{{ $field }}')">{{ $label }}</button>
</th>