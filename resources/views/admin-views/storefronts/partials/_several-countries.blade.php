{{--
    The one switch between a shop of one country and a shop of several. It is off as the shop ships, it is recorded with its reason, and it opens no country by itself:
    the countries below stay closed until each is opened.
--}}
@use('App\Services\Storefront\HomeCountry')
@use('App\Services\Storefront\StorefrontChoice')
@php
    $step = $severalCountries->isOn() ? 'off' : 'on';
    $sent = old('_step') === 'several-countries-' . $step;
    $last = $severalCountries->lastDecision();
@endphp
<x-k.pane :title="translate('selling_in_several_countries')">
    <p class="k-inside__plain">
        @if ($severalCountries->isOn())
            {{ translate('it_is_on_and_each_country_below_is_opened_or_paused_on_its_own') }}
        @else
            {{ translate('it_is_off_so_the_shop_sells_in_one_country_and_nobody_is_asked_to_choose_one') }}: <b dir="auto">{{ StorefrontChoice::nameOf(country: HomeCountry::code()) }}</b>
        @endif
    </p>
    @if ($last)
        <p class="k-inside__plain">{{ translate('last_changed_by') }} <bdi>{{ $last['by'] }}</bdi> <bdi class="k-num">{{ \Illuminate\Support\Str::substr($last['at'], 0, 10) }}</bdi></p>
        <p class="k-inside__plain" dir="auto">{{ $last['reason'] }}</p>
    @endif
    @if ($severalCountries->isSetByTheServer())
        <p class="k-inside__plain">{{ translate('selling_in_several_countries_is_set_on_the_server_and_can_only_be_turned_off_there') }}</p>
    @elseif ($maySwitchSeveralCountries)
        <details class="k-deed" @if ($sent) open @endif><summary><x-k.icon name="globe" :size="19" />{{ translate($step === 'on' ? 'sell_in_several_countries' : 'sell_in_our_own_country_only') }}</summary>
            <form method="POST" action="{{ $step === 'on' ? route('admin.storefronts.several-countries.on') : route('admin.storefronts.several-countries.off') }}">@csrf
                <input type="hidden" name="_step" value="several-countries-{{ $step }}">
                <p class="k-inside__plain">{{ translate($step === 'on' ? 'no_country_is_opened_by_this_and_your_prices_orders_and_customers_stay_as_they_are' : 'the_other_countries_disappear_from_the_shop_and_it_is_refused_while_any_of_them_holds_products_or_orders') }}</p>
                <x-k.field :label="translate('why_is_this_changed')" for="several-countries-reason" required>
                    <input class="form-control" id="several-countries-reason" name="reason" required maxlength="191" value="{{ $sent ? old('reason') : '' }}">
                </x-k.field>
                <x-k.step-up id="several-countries" />
                <x-k.second-approver action="store_switch" :words="false" />
                <x-k.button type="submit" variant="primary">{{ translate($step === 'on' ? 'sell_in_several_countries' : 'sell_in_our_own_country_only') }}</x-k.button>
            </form>
        </details>
    @endif
</x-k.pane>
