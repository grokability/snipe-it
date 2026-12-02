@props([
    'label',
    'copy_what' => null,
    'icon_type' => null,
    'hide_if_null' => false,
    'align' => 'left',
    'hideable' => null,
])

@if ($hide_if_null!='true')
    @php
        // Render the slot once. ComponentSlot::isEmpty() re-renders
        // the slot each call, which can double DB queries for data-row
        // contents that walk a relation. Also used to tag empty rows
        // for print-mode suppression and the user-controlled
        // "show empty fields" toggle (visibility-toggles component).
        $hasValue = ! $slot->isEmpty();
        $printHideClass = $hasValue ? '' : 'hidden-print-empty-row';
        // Space-separated tag list so a single row can hide for multiple
        // reasons (e.g. a cost row with no value hides under both the
        // "cost" and "null-fields" toggles). JS selector is
        // [data-hideable~="X"].
        $hideableTags = array_filter([
            $hasValue ? null : 'null-fields',
            $hideable,
        ]);
        $hideableAttr = $hideableTags ? ' data-hideable="'.e(implode(' ', $hideableTags)).'"' : '';
    @endphp
    <dt class="{{ $printHideClass }}"{!! $hideableAttr !!}>
        @if (isset($icon_type))
            <x-icon type="{{ $icon_type }}" class="fa-fw"/>
        @endif
        {{ $label }}
    </dt>
    <dd {!! $hideableAttr !!} {{ $attributes->merge(['class' => $printHideClass, 'style' => 'text-align: '.$align.' !important;']) }}>
        @if ($hasValue && ($copy_what!=''))
            <x-copy-to-clipboard copy_what="{{ $copy_what }}">{{ $slot }}</x-copy-to-clipboard>
        @elseif ($hasValue)
            {{ $slot }}
        @else
            <span class="text-muted"><em>{{ trans('general.no_value') }}</em></span>
        @endif
    </dd>
@endif