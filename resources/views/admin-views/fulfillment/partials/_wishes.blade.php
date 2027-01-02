{{-- What a person may tell the company of a parcel. Expects $said (what may be said, with what was said so far) and $id, which keeps the fields of two forms apart. --}}
@php
    use App\Services\Fulfillment\Providers\Bosta\BostaDelivery;
    use App\Services\Fulfillment\Providers\Entrusted\EntrustedPlanner;

    $now = static fn (string $name): mixed => old($name, is_bool($said[$name]) ? (int) $said[$name] : $said[$name]);
@endphp
@foreach ([EntrustedPlanner::OWN_COURIER => ['our_courier_by_its_code', 'our_courier_by_its_code_hint', 60], EntrustedPlanner::OWN_WAYBILL => ['number_of_our_waybill', null, 120]] as $name => [$label, $hint, $most])
    @if (array_key_exists($name, $said))<x-k.field :label="translate($label)" :for="$id . '-' . $name" :hint="$hint ? translate($hint) : null" :error="$errors->first($name)" required><input class="form-control" id="{{ $id }}-{{ $name }}" name="{{ $name }}" maxlength="{{ $most }}" value="{{ $now($name) }}" dir="ltr" required></x-k.field>@endif
@endforeach
@if (array_key_exists(EntrustedPlanner::SIZE, $said))
    <x-k.field :label="translate('size_of_the_parcel')" :for="$id . '-size'" :error="$errors->first(EntrustedPlanner::SIZE)">
        <select class="form-select" id="{{ $id }}-size" name="{{ EntrustedPlanner::SIZE }}"><option value="">{{ translate('it_is_not_said') }}</option>@foreach (BostaDelivery::SIZES as $size)<option value="{{ $size }}" @selected($now(EntrustedPlanner::SIZE) === $size)>{{ translate('parcel_size_' . \Illuminate\Support\Str::snake(strtolower($size))) }}</option>@endforeach</select>
    </x-k.field>
@endif
@if (array_key_exists(EntrustedPlanner::MAY_BE_OPENED, $said))
    <x-k.field :label="translate('may_the_customer_open_it_first')" :for="$id . '-open'" :error="$errors->first(EntrustedPlanner::MAY_BE_OPENED)">
        <select class="form-select" id="{{ $id }}-open" name="{{ EntrustedPlanner::MAY_BE_OPENED }}"><option value="">{{ translate('it_is_not_said') }}</option>@foreach (['1' => 'yes', '0' => 'no'] as $value => $word)<option value="{{ $value }}" @selected((string) $now(EntrustedPlanner::MAY_BE_OPENED) === (string) $value)>{{ translate($word) }}</option>@endforeach</select>
    </x-k.field>
@endif
@if (array_key_exists(EntrustedPlanner::NOTE, $said))
    <x-k.field :label="translate('a_word_for_the_courier')" :for="$id . '-note'" :hint="translate('a_word_for_the_courier_hint')" :error="$errors->first(EntrustedPlanner::NOTE)"><input class="form-control" id="{{ $id }}-note" name="{{ EntrustedPlanner::NOTE }}" maxlength="255" value="{{ $now(EntrustedPlanner::NOTE) }}" dir="auto"></x-k.field>
@endif
