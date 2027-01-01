{{-- A record of Odoo, chosen by its name once the names were read, and by its number until then. --}}
@php $current = old($name, $value); @endphp
@if ($options === [])
    <input class="k-input" type="number" min="1" step="1" dir="ltr" id="{{ $name }}" name="{{ $name }}" value="{{ $current }}" placeholder="{{ translate('number_in_odoo') }}" @required($isNeeded ?? false)>
@else
    <select class="k-select" id="{{ $name }}" name="{{ $name }}" @required($isNeeded ?? false)>
        <option value="">{{ translate('not_decided') }}</option>
        @foreach ($options as $number => $word)
            <option value="{{ $number }}" @selected((int) $current === $number)>{{ $word }} (#{{ $number }})</option>
        @endforeach
        @if ($current && !isset($options[(int) $current]))<option value="{{ $current }}" selected>#{{ $current }}</option>@endif
    </select>
@endif
@error($name)<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
