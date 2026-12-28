<x-lk.field :label="translate('phone_number')" :hint="translate('a_code_will_be_sent_to_you')">
    <input class="phone-input-with-country-picker" type="tel" value="{{ old('phone') }}" name="phone" aria-label="{{ translate('phone_number') }}" placeholder="{{ translate('enter_phone_number') }}" autocomplete="tel" @required($needed ?? false)>
</x-lk.field>

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
