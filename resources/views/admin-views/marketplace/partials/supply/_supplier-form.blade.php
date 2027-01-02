{{-- What a supplier is asked for, in the drawer of a new one and of one that is known. $s is the supplier or null, $drawer the drawer it stands in: only that one takes back what was sent with a mistake. --}}
@php
    $isBack = old('from_drawer') === $drawer;
    $said = static fn (string $field): ?string => $isBack ? old($field) : $s?->{$field};
    $wrong = static fn (string $field): ?string => $isBack ? $errors->first($field) : null;
@endphp
<input type="hidden" name="from_drawer" value="{{ $drawer }}">
<x-k.field :label="translate('name')" :for="$drawer . '-name'" required :error="$wrong('name')">
    <input type="text" name="name" id="{{ $drawer }}-name" class="form-control" required maxlength="191" value="{{ $said('name') }}">
</x-k.field>
<x-k.field :label="translate('contact_name')" :for="$drawer . '-contact'" :error="$wrong('contact_name')">
    <input type="text" name="contact_name" id="{{ $drawer }}-contact" class="form-control" maxlength="191" value="{{ $said('contact_name') }}">
</x-k.field>
<div class="k-newone__two">
    <x-k.field :label="translate('phone')" :for="$drawer . '-phone'" :error="$wrong('phone')">
        <input type="text" inputmode="tel" name="phone" id="{{ $drawer }}-phone" class="form-control" maxlength="40" value="{{ $said('phone') }}" dir="ltr">
    </x-k.field>
    <x-k.field :label="translate('Tax_Number')" :for="$drawer . '-tax'" :error="$wrong('tax_number')">
        <input type="text" name="tax_number" id="{{ $drawer }}-tax" class="form-control" maxlength="60" value="{{ $said('tax_number') }}" dir="ltr">
    </x-k.field>
</div>
@if (app(\App\Services\Marketplace\Buying\BuyingRule::class)->isOn())
    <div class="k-newone__two">
        <x-k.field :label="translate('days_until_a_delivery_comes')" :for="$drawer . '-days'" :error="$wrong('delivery_days')">
            <input type="number" name="delivery_days" id="{{ $drawer }}-days" class="form-control" min="0" max="365" inputmode="numeric" value="{{ $said('delivery_days') }}">
        </x-k.field>
        <x-k.field :label="translate('in_which_money')" :for="$drawer . '-money'" :error="$wrong('currency')">
            <select name="currency" id="{{ $drawer }}-money" class="form-control">
                <option value="">{{ translate('not_said') }}</option>
                @foreach ($currencies as $currency)<option value="{{ $currency }}" @selected($said('currency') === $currency)>{{ $currency }}</option>@endforeach
            </select>
        </x-k.field>
    </div>
@endif
<x-k.field :label="translate('email')" :for="$drawer . '-email'" :error="$wrong('email')">
    <input type="email" name="email" id="{{ $drawer }}-email" class="form-control" maxlength="191" value="{{ $said('email') }}" dir="ltr">
</x-k.field>
@if ($seats !== null)
    <x-k.field :label="translate('tax_country_of_the_supplier')" :for="$drawer . '-seat'" :error="$wrong('seat_country')" :hint="translate('tax_country_of_the_supplier_help')">
        <input type="text" name="seat_country" id="{{ $drawer }}-seat" class="form-control" maxlength="2" pattern="[A-Z]{2}" value="{{ $isBack ? old('seat_country') : ($seats[$s?->id] ?? '') }}" dir="ltr">
    </x-k.field>
@endif
<x-k.field :label="translate('address')" :for="$drawer . '-address'" :error="$wrong('address')">
    <input type="text" name="address" id="{{ $drawer }}-address" class="form-control" maxlength="512" value="{{ $said('address') }}">
</x-k.field>
