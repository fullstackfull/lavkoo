{{-- What is asked about: a market, a product or an amount, a channel and a place. Shared by the preview and by the test of one account. --}}
@php use App\Enums\Payments\PaymentChannel; @endphp
@if ($isOneMarket)
    <input type="hidden" name="market" value="{{ $market->key }}">
@else
    <x-k.field :label="translate('market')" for="ask-market"><select class="form-select" id="ask-market" name="market">@foreach ($markets as $one)<option value="{{ $one->key }}" @selected($one->key === $market->key)>{{ $one->name }}</option>@endforeach</select></x-k.field>
@endif
@if (count($companies) > 1)
    <x-k.field :label="translate('company_that_sells')" for="ask-company"><select class="form-select" id="ask-company" name="company"><option value="">{{ translate('the_one_of_the_market') }}</option>@foreach ($companies as $id => $company)<option value="{{ $id }}" @selected(request('company') == $id)>{{ $company }}</option>@endforeach</select></x-k.field>
@endif
<x-k.field :label="translate('currency')" for="ask-currency"><select class="form-select" id="ask-currency" name="currency"><option value="">{{ translate('the_one_of_the_market') }}</option>@foreach ($currencies as $currency)<option @selected(request('currency') === $currency)>{{ $currency }}</option>@endforeach</select></x-k.field>
<x-k.field :label="translate('channel')" for="ask-channel"><select class="form-select" id="ask-channel" name="channel">@foreach (PaymentChannel::cases() as $channel)<option value="{{ $channel->value }}" @selected($channel === $context->channel)>{{ \App\Services\Payments\Panel\WordsOfPaying::channel($channel->value) }}</option>@endforeach</select></x-k.field>
<x-k.field :label="translate('address_of_delivery')" for="ask-to"><select class="form-select" id="ask-to" name="deliver_to"><option value="">{{ translate('in_the_same_market') }}</option>@foreach (\App\Enums\GlobalConstant::COUNTRIES as $country)<option value="{{ $country['code'] }}" @selected($context->deliverTo === $country['code'])>{{ $country['name'] }}</option>@endforeach</select></x-k.field>
<x-k.field :label="translate('product_by_number_or_code')" for="ask-product"><input class="form-control" id="ask-product" name="product" maxlength="64" dir="ltr" value="{{ request('product') }}"></x-k.field>
<x-k.field :label="translate('quantity')" for="ask-quantity"><input class="form-control k-num" type="number" id="ask-quantity" name="quantity" min="1" max="9999" value="{{ request('quantity', 1) }}"></x-k.field>
<x-k.field :label="translate('coupon')" for="ask-coupon"><input class="form-control" id="ask-coupon" name="coupon" maxlength="64" dir="ltr" value="{{ request('coupon') }}"></x-k.field>
<x-k.field :label="translate('or_an_amount')" for="ask-amount"><input class="form-control k-num" id="ask-amount" name="amount" inputmode="decimal" dir="ltr" value="{{ request('amount') }}" placeholder="{{ number_format(100, $market->places, '.', '') }}"></x-k.field>
