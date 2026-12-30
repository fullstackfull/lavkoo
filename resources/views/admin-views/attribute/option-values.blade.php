@extends('layouts.admin.app')

@php $name = $attribute->translations->firstWhere('key', 'name')?->value ?: $attribute['name']; @endphp
@section('title', str_replace(':name', $name, translate('values_of_a_name')))

@section('content')
    @php use App\Services\Storefront\StorefrontChoice; @endphp
    <x-k.area name="catalogue" script />
    <div class="content container-fluid">
        <x-k.page-header :title="str_replace(':name', $name, translate('values_of_a_name'))" :back="route('admin.attribute.view')" :backLabel="translate('product_Attribute_Setup')" />
        <p class="k-cut__why">{{ translate('values_recorded_here_are_offered_on_the_product_forms_beside_the_field_a_value_that_is_not_on_the_list_can_still_be_typed') }}</p>

        <form action="{{ route('admin.attribute.option-values.store', ['attribute' => $attribute->id]) }}" method="post" class="k-pane k-cut" data-k-asks-first data-k-bench>
            @csrf
            <div class="k-blotter k-blotter--new" aria-hidden="true"><span>{{ translate('place_in_the_row') }}: <b class="k-num" data-k-mirror="sort_order" data-k-empty="0"></b></span><strong data-k-mirror="value" data-k-empty="{{ translate('the_value') }}" dir="auto"></strong><small data-k-mirror="label" dir="auto"></small></div>
            <div class="k-cut__fields">
                <x-k.field :label="translate('the_value')" for="value" required :hint="translate('what_is_written_onto_the_product')">
                    <input type="text" class="form-control" id="value" name="value" maxlength="191" required dir="auto" autocomplete="off" value="{{ old('value') }}" data-required-msg="{{ translate('write_the_value') }}">
                </x-k.field>
                <x-k.field :label="translate('how_it_is_shown')" for="label" :hint="translate('what_the_screen_shows_optional')">
                    <input type="text" class="form-control" id="label" name="label" maxlength="191" dir="auto" autocomplete="off" value="{{ old('label') }}">
                </x-k.field>
                <x-k.field class="k-cut__order" :label="translate('place_in_the_row')" for="sort_order">
                    <input type="number" class="form-control" id="sort_order" name="sort_order" min="0" max="65535" value="{{ old('sort_order', 0) }}">
                </x-k.field>
                @if (count($markets) > 1)
                    <x-k.field class="k-cut__market" :label="translate('market')" for="market">
                        <x-k.choose for="market" look="words" class="k-cut__markets" :label="translate('market')">
                            <x-k.choice value="">{{ translate('every_market') }}</x-k.choice>
                            @foreach ($markets as $code => $nameOfTheMarket)<x-k.choice :value="$code"><x-k.flag :market="$code" :size="18" /> {{ StorefrontChoice::nameOf(country: $code) }}</x-k.choice> @endforeach
                        </x-k.choose>
                        <select class="form-control" id="market" name="market">
                            <option value="">{{ translate('every_market') }}</option>
                            @foreach ($markets as $code => $nameOfTheMarket)
                                <option value="{{ $code }}" {{ old('market') === $code ? 'selected' : '' }}>{{ StorefrontChoice::nameOf(country: $code) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                @endif
                <button type="submit" class="btn btn-primary">{{ translate('add_the_value') }}</button>
            </div>
        </form>

        @forelse ($values->groupBy('market') as $market => $ofOneMarket)
            <section class="k-pane k-holder">
                <h2>@if ($market !== '')<x-k.flag :market="$market" :size="24" />@endif <span>{{ match (true) { $market !== '' => StorefrontChoice::nameOf(country: $market), count($markets) > 1 => translate('every_market'), default => translate('its_values') } }}:</span> <b class="k-num">{{ $ofOneMarket->count() }}</b></h2>
                <ul>
                    @foreach ($ofOneMarket as $value)
                        <li>
                            <div class="k-blotter {{ $value->is_active ? '' : 'is-matt' }}"><span>{{ translate('place_in_the_row') }}: <b class="k-num">{{ $value->sort_order }}</b></span><strong dir="auto" title="{{ $value->value }}">{{ $value->value }}</strong>@if ($value->label && $value->label !== $value->value)<small dir="auto">{{ $value->label }}</small>@endif</div>
                            <div class="k-holder__ways">
                                <form action="{{ route('admin.attribute.option-values.status', ['attribute' => $attribute->id, 'value' => $value->id]) }}" method="post">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $value->is_active ? 0 : 1 }}">
                                    <label class="switcher"><input type="checkbox" class="switcher_input" data-k-sends {{ $value->is_active ? 'checked' : '' }} aria-label="{{ translate('offered_on_the_product_forms') }}: {{ $value->value }}"><span class="switcher_control"></span></label>
                                </form>
                                <button type="button" class="k-round k-round--small delete-data" data-id="option-value-{{ $value->id }}" aria-label="{{ translate('remove') }}: {{ $value->value }}" data-k-tip="{{ translate('remove') }}"><x-k.icon name="trash" :size="16" /></button>
                                <form action="{{ route('admin.attribute.option-values.delete', ['attribute' => $attribute->id, 'value' => $value->id]) }}" method="post" id="option-value-{{ $value->id }}">@csrf</form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <x-k.empty scene="bottle_empty" :title="translate('no_value_yet')" :text="translate('no_value_is_recorded_yet_so_the_product_forms_show_the_field_they_always_showed')" />
        @endforelse
    </div>
@endsection
