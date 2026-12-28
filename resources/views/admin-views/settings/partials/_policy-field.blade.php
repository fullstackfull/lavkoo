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
            <option value="1" {{ $current ? 'selected' : '' }}>{{ translate('it_is_on') }}</option>
            <option value="0" {{ $current ? '' : 'selected' }}>{{ translate('it_is_off') }}</option>
        </select>
        <x-k.choose :for="$key" look="words" :label="translate($field['label'])">
            <x-k.choice value="1">{{ translate('it_is_on') }}</x-k.choice>
            <x-k.choice value="0">{{ translate('it_is_off') }}</x-k.choice>
        </x-k.choose>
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
        <div class="k-rule__countries" id="{{ $key }}" role="group" aria-labelledby="{{ $key }}_label">
            @foreach (StorefrontCountry::served() as $country)
                <div class="k-rule__country">
                    <label for="{{ $key }}_{{ $country }}"><x-k.flag :market="$country" /> {{ StorefrontChoice::nameOf($country) }}</label>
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
