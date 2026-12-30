@use('App\Services\Shipping\DaysOnTheRoad')
@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')
{{-- Every way of sending is a road as long as it takes, with its price on the sign at its end: whole as far as the first day it may arrive, dotted from there to the last. --}}
@php
    $lengths = collect($shippingMethods->items())->mapWithKeys(fn ($method): array => [$method['id'] => DaysOnTheRoad::readFrom(duration: $method['duration'])]);
    $longest = max(1, (float) $lengths->max(fn (?DaysOnTheRoad $length): float => $length->latest ?? 0));
    $home = StorefrontResolver::fromConfig()->defaultCountry();
    $order = array_flip([$home, ...array_diff(StorefrontResolver::fromConfig()->configuredCountries(), [$home])]);
    $marketOf = fn ($method): string => $method['storefront_country'] ?: $home;
@endphp
<div class="k-ways">
    @foreach (collect($shippingMethods->items())->groupBy($marketOf)->sortBy(fn ($ways, string $market): int => $order[$market] ?? count($order)) as $market => $ways)
        @php($isMarketTold = StorefrontChoice::isTold(country: $market))
        <section class="k-ways__market" @if ($isMarketTold) aria-label="{{ StorefrontChoice::nameOf(country: $market) }}" @endif>
            @if ($isMarketTold)<h3><x-k.flag :market="$market" :size="30" /><span>{{ StorefrontChoice::nameOf(country: $market) }}</span></h3>@endif
            <ul @style(['grid-column: 1 / -1' => !$isMarketTold])>
                @foreach ($ways as $method)
                    @php($length = $lengths[$method['id']])
                    <li class="k-out">
                        <div class="k-out__name">
                            <b dir="auto">{{ $method['title'] }}</b>
                            <span dir="auto">{{ $method['duration'] }}</span>
                        </div>
                        <div class="k-out__way" style="--k-share: {{ round(($length->latest ?? $longest / 2) / $longest, 3) }}; --k-sure: {{ round($length ? $length->earliest / $length->latest : 0, 3) }}">
                            <i class="k-out__road" aria-hidden="true"></i>
                            <span class="k-out__sign">
                                {{ $newMarkets->asItsCustomersPay(storefront: $method['storefront_country'], callback: static fn (): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $method['cost']), currencyCode: getCurrencyCode(type: 'default'))) }}
                                @isset($marketsToChooseFrom[$method['storefront_country']])
                                    <span hidden data-market-of-the-method="{{ $method['storefront_country'] }}"></span>
                                @endisset
                            </span>
                        </div>
                        <form action="{{ route('admin.business-settings.shipping-method.update-status') }}" method="post" id="shipping-methods{{ $method['id'] }}-form" class="no-reload-form">
                            @csrf
                            <input type="hidden" name="id" value="{{ $method['id'] }}">
                            <label class="switcher" for="shipping-methods{{ $method['id'] }}">
                                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="shipping-methods{{ $method['id'] }}"
                                       aria-label="{{ translate('customers_can_choose_it') }}: {{ $method['title'] }}"
                                       {{ $method->status == 1 ? 'checked' : '' }}
                                       data-modal-type="input-change-form"
                                       data-modal-form="#shipping-methods{{ $method['id'] }}-form"
                                       data-on-title="{{ asked(translate('shall_customers_find_this_way_of_sending')) }}"
                                       data-off-title="{{ asked(translate('shall_customers_no_longer_find_this_way_of_sending')) }}"
                                       data-on-message="<p>{{ translate('customers_find_it_at_the_checkout_of_the_website_and_the_app') }}</p>"
                                       data-off-message="<p>{{ translate('customers_no_longer_find_it_at_the_checkout_until_it_is_switched_on_again') }}</p>"
                                       data-on-button-text="{{ translate('turn_on') }}"
                                       data-off-button-text="{{ translate('turn_off') }}">
                                <span class="switcher_control"></span>
                            </label>
                        </form>
                        <div class="k-out__do">
                            <a class="k-round k-round--small edit" aria-label="{{ translate('edit') }}: {{ $method['title'] }}" data-k-tip="{{ translate('edit') }}" href="{{ route('admin.business-settings.shipping-method.update', [$method['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
                            <button type="button" class="k-round k-round--small delete-data" aria-label="{{ translate('delete') }}: {{ $method['title'] }}" data-k-tip="{{ translate('delete') }}"
                                    data-action="{{ route('admin.business-settings.shipping-method.delete') }}" data-id="{{ $method['id'] }}" data-sure="{{ str_replace(search: ':name', replace: (string) $method['title'], subject: translate('delete_the_way_of_sending_named')) }}"><x-k.icon name="trash" :size="16" /></button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</div>
