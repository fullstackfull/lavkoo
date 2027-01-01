{{-- The journal of one way of paying: by its name once the names were read, and by its number until then. --}}
@php $current = old("{$field}.{$way}", $value); @endphp
<x-k.field :label="$says" :for="$field . '_' . $way" :error="$errors->first($field . '.' . $way) ?: null">
    @if ($options === [])
        <input class="k-input" type="number" min="1" step="1" dir="ltr" id="{{ $field }}_{{ $way }}" name="{{ $field }}[{{ $way }}]" value="{{ $current }}" placeholder="{{ translate('number_in_odoo') }}">
    @else
        <select class="k-select" id="{{ $field }}_{{ $way }}" name="{{ $field }}[{{ $way }}]">
            <option value="">{{ $none }}</option>
            @foreach ($options as $number => $word)<option value="{{ $number }}" @selected((int) $current === $number)>{{ $word }} (#{{ $number }})</option>@endforeach
            @if ($current && !isset($options[(int) $current]))<option value="{{ $current }}" selected>#{{ $current }}</option>@endif
        </select>
    @endif
</x-k.field>
