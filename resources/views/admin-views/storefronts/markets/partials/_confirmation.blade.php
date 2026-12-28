{{-- One thing that is confirmed for a market from outside: what is on record of it, the way to take it back, or the form that puts it on record. --}}
@use('App\Services\Markets\MarketConfirmations')
@use('App\Services\Storefront\StorefrontPaymentMethods')
<div class="k-vouched" data-confirmation="{{ $kind }}" data-stands="{{ $confirmation ? 'yes' : 'no' }}">
    <h3>{{ match ($kind) {
        MarketConfirmations::SHIPPING => translate('confirmation_of_shipping'),
        StorefrontPaymentMethods::CASH_ON_DELIVERY => translate('confirmation_of_cash_on_delivery'),
        StorefrontPaymentMethods::OFFLINE_PAYMENT => translate('confirmation_of_offline_payment'),
    } }}</h3>
    <x-k.badge :tone="$confirmation ? 'success' : 'neutral'">{{ $confirmation ? translate('confirmed') : translate('not_confirmed_so_it_is_not_offered') }}</x-k.badge>
    @if ($confirmation)
        <p class="k-vouched__by"><b dir="auto">{{ $confirmation['confirmed_by'] }}</b><bdi>{{ $confirmation['reference'] }}</bdi><time datetime="{{ $confirmation['confirmed_on'] }}">{{ dateForItsReaders(date: $confirmation['confirmed_on'], format: 'j F Y') }}</time>
            @if ($kind === MarketConfirmations::SHIPPING)<span dir="auto">{{ $shipping_methods[$confirmation['shipping_method_id'] ?? 0] ?? '' }}</span>@endif
        </p>
    @endif
    @if ($mayConfirm)
        @if ($confirmation)
            <form method="POST" action="{{ route('admin.storefronts.markets.confirm.withdraw', [$code, $kind]) }}">@csrf
                <x-k.step-up :id="'withdraw-' . $kind" action="store_switch" />
                <x-k.button type="submit" size="sm">{{ translate('withdraw_the_confirmation') }}</x-k.button>
            </form>
        @elseif ($kind === MarketConfirmations::SHIPPING && $shipping_methods->isEmpty())
            <p>{{ translate('this_market_has_no_shipping_method_of_its_own_yet') }}</p>
        @else
            <details class="k-deed"><summary><x-k.icon name="shield-check" :size="19" />{{ translate('record_the_confirmation') }}</summary>
                <form method="POST" action="{{ route('admin.storefronts.markets.confirm', [$code, $kind]) }}">@csrf
                    @if ($kind === MarketConfirmations::SHIPPING)
                        <x-k.field :label="translate('shipping_method')" name="shipping_method_id">
                        <select class="form-select" id="shipping_method_id" name="shipping_method_id" required>
                            @foreach ($shipping_methods as $id => $title)
                                <option value="{{ $id }}">{{ $title }}</option>
                            @endforeach
                        </select>
                        </x-k.field>
                    @endif
                    @include('admin-views.storefronts.markets.partials._confirmation-fields', ['prefix' => 'confirm-' . $kind, 'who' => translate('who_confirmed_that_it_works_in_this_country')])
                    <x-k.step-up :id="'confirm-' . $kind" action="store_switch" />
                    <x-k.button type="submit" variant="primary">{{ translate('record_the_confirmation') }}</x-k.button>
                </form>
            </details>
        @endif
    @endif
</div>
