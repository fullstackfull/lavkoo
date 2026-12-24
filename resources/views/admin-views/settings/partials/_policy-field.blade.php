{{--
    One input per declared type. Kept apart from the page so the page stays a layout: a new policy
    type is an arm here rather than another branch inside the loop that renders every group.
--}}
@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontCountry')
@php($current = old($key, is_array($value) ? $value : (string) $value))

@switch($field['type'])
    @case('toggle')
        <select class="form-control" id="{{ $key }}" name="{{ $key }}">
            <option value="1" {{ $current ? 'selected' : '' }}>{{ translate('on') }}</option>
            <option value="0" {{ $current ? '' : 'selected' }}>{{ translate('off') }}</option>
        </select>
        @break

    @case('choice')
        <select class="form-control" id="{{ $key }}" name="{{ $key }}">
            @foreach ($field['options'] as $option)
                <option value="{{ $option }}" {{ (string) $current === (string) $option ? 'selected' : '' }}>{{ translate($option) }}</option>
            @endforeach
        </select>
        @break

    @case('multi_choice')
        <select class="form-control" id="{{ $key }}" name="{{ $key }}[]" multiple size="{{ min(count($field['options']), 6) }}">
            @foreach ($field['options'] as $option)
                <option value="{{ $option }}" {{ in_array($option, (array) $current, true) ? 'selected' : '' }}>{{ translate($option) }}</option>
            @endforeach
        </select>
        @break

    @case('time')
        <input type="time" class="form-control" id="{{ $key }}" name="{{ $key }}" value="{{ $current }}" required>
        @break

    @case('days_by_country')
        <div id="{{ $key }}" role="group" aria-labelledby="{{ $key }}_label">
            @foreach (StorefrontCountry::served() as $country)
                <div class="input-group input-group-sm mb-1">
                    <label class="input-group-text w-50" for="{{ $key }}_{{ $country }}">{{ StorefrontChoice::nameOf($country) }}</label>
                    <input type="number" class="form-control" id="{{ $key }}_{{ $country }}" name="{{ $key }}[{{ $country }}]" value="{{ $current[$country] ?? '' }}"
                           placeholder="{{ translate('without_end') }}" step="1" min="{{ $field['min'] }}" max="{{ $field['max'] }}">
                </div>
            @endforeach
        </div>
        @break

    @default
        <input type="number" class="form-control" id="{{ $key }}" name="{{ $key }}" value="{{ $current }}" required
               step="{{ $field['step'] ?? ($field['type'] === 'int' ? '1' : '0.01') }}" min="{{ $field['min'] }}" max="{{ $field['max'] }}">
@endswitch
