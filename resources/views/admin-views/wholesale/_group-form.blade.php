{{-- What a group is. Pass $group, or null for a new one. --}}
@php
    use App\Services\Storefront\StorefrontChoice;
    $__was = static fn (string $field, mixed $else = null): mixed => old($field, $group?->{$field} ?? $else);
@endphp
<x-k.part :title="$group ? translate('what_holds_for_the_group') : translate('a_new_group')" :lead="$group ? translate('orders_that_are_there_keep_the_prices_they_were_sold_at') : null">
    <x-k.line :label="translate('name_of_the_group')" for="name" kind="middle" :hint="translate('only_you_and_the_shops_that_sell_here_read_it')" required><input class="form-control" id="name" name="name" maxlength="120" value="{{ $__was('name') }}" required></x-k.line>
    @if ($group?->storefront_country)
        <x-k.line :label="translate('country')" kind="middle"><b>{{ StorefrontChoice::nameOf(country: $group->storefront_country) }}</b></x-k.line>
    @elseif (!$group && $countries)
        <x-k.line :label="translate('country')" for="storefront_country" kind="middle" :hint="translate('the_group_buys_in_one_country_and_pays_in_its_money')"><select class="form-select" id="storefront_country" name="storefront_country">@foreach ($countries as $country)<option value="{{ $country }}" @selected(old('storefront_country') === $country)>{{ StorefrontChoice::nameOf(country: $country) }}</option>@endforeach</select></x-k.line>
    @endif
    <x-k.line :label="translate('off_every_price_in_percent')" for="percent" kind="middle" :hint="translate('for_the_goods_of_the_platform_alone_a_price_of_its_own_counts_where_it_is_lower')"><input class="form-control" type="number" step="0.01" min="0" max="90" id="percent" name="percent" value="{{ (float) $__was('percent', 0) ?: '' }}" placeholder="0"></x-k.line>
    <x-k.line :label="translate('smallest_order')" for="minimum_order" kind="middle" :hint="translate('leave_it_empty_for_no_limit')"><input class="form-control" type="number" step="any" min="0" id="minimum_order" name="minimum_order" value="{{ old('minimum_order', $group ? ($words->smallestOrderTyped(group: $group) ?: '') : '') }}" placeholder="0"></x-k.line>
    <x-k.line :label="translate('note')" for="note" kind="middle" :hint="translate('for_you_and_your_colleagues')"><input class="form-control" id="note" name="note" maxlength="500" value="{{ $__was('note') }}"></x-k.line>
    <x-k.line :label="translate('its_members_buy_at_its_prices')" for="is_active" kind="switch"><label class="switcher"><input class="switcher_input" type="checkbox" id="is_active" name="is_active" value="1" @checked($__was('is_active', !$group))><span class="switcher_control"></span></label></x-k.line>
</x-k.part>
