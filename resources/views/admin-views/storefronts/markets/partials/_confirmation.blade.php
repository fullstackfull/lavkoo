{{-- One thing that is confirmed for a market from outside: what is on record of it, the way to take it back, or the form that puts it on record. --}}
@use('App\Services\Markets\MarketConfirmations')
@use('App\Services\Storefront\StorefrontPaymentMethods')
<div class="border-top pt-3 mt-3" data-confirmation="{{ $kind }}" data-stands="{{ $confirmation ? 'yes' : 'no' }}">
    <h4 class="fs-14 mb-3">{{ match ($kind) {
        MarketConfirmations::SHIPPING => translate('confirmation_of_shipping'),
        StorefrontPaymentMethods::CASH_ON_DELIVERY => translate('confirmation_of_cash_on_delivery'),
        StorefrontPaymentMethods::OFFLINE_PAYMENT => translate('confirmation_of_offline_payment'),
    } }}
        <x-k.badge :tone="$confirmation ? 'success' : 'neutral'" :dot="false">{{ $confirmation ? translate('confirmed') : translate('not_confirmed_so_it_is_not_offered') }}</x-k.badge>
    </h4>
    @if ($confirmation)
        <p class="fs-12 text-muted mb-3">
            {{ $confirmation['confirmed_by'] }}, {{ $confirmation['reference'] }}, <span dir="ltr">{{ $confirmation['confirmed_on'] }}</span>
            @if ($kind === MarketConfirmations::SHIPPING) · {{ $shipping_methods[$confirmation['shipping_method_id'] ?? 0] ?? '' }} @endif
        </p>
    @endif
    @if ($mayPrepare && $mayDescribe)
        @if ($confirmation)
            <form method="POST" action="{{ route('admin.storefronts.markets.confirm.withdraw', [$code, $kind]) }}">@csrf
                <x-k.step-up :id="'withdraw-' . $kind" action="store_switch" />
                <button class="btn btn-outline-danger btn-sm" type="submit">{{ translate('withdraw_the_confirmation') }}</button>
            </form>
        @elseif ($kind === MarketConfirmations::SHIPPING && $shipping_methods->isEmpty())
            <p class="fs-12 mb-0">{{ translate('this_market_has_no_shipping_method_of_its_own_yet') }}</p>
        @else
            <form method="POST" action="{{ route('admin.storefronts.markets.confirm', [$code, $kind]) }}">@csrf
                @if ($kind === MarketConfirmations::SHIPPING)
                    <label class="form-label fs-12" for="shipping_method_id">{{ translate('shipping_method') }}</label>
                    <select class="form-select form-select-sm mb-2" id="shipping_method_id" name="shipping_method_id" required>
                        @foreach ($shipping_methods as $id => $title)
                            <option value="{{ $id }}">{{ $title }}</option>
                        @endforeach
                    </select>
                @endif
                @include('admin-views.storefronts.markets.partials._confirmation-fields', ['prefix' => 'confirm-' . $kind, 'who' => translate('who_confirmed_that_it_works_in_this_country')])
                <x-k.step-up :id="'confirm-' . $kind" action="store_switch" />
                <button class="btn btn-outline-primary btn-sm" type="submit">{{ translate('record_the_confirmation') }}</button>
            </form>
        @endif
    @endif
</div>
