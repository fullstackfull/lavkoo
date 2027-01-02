@use('App\Services\Markets\NewMarketAmounts')
@php $mayChangeTheMoney = $mayDescribe && !$setup['is_shipped']; @endphp
<x-k.part :title="translate('market_step_money')" :lead="translate('the_currency_of_a_market_is_not_changed_once_anything_was_sold_or_kept_there')" data-k-bench>
    <div class="k-purse" aria-hidden="true"><i></i><i></i><i><b data-k-mirror="currency" data-k-empty="">{{ $setup['market']['currency'] ?? '' }}</b></i></div>
    <form method="POST" action="{{ route('admin.storefronts.markets.update', $code) }}">@csrf
        <input type="hidden" name="parts[]" value="money">
        <fieldset @disabled(!$mayChangeTheMoney)>
            @include('admin-views.storefronts.markets.partials._money-fields', ['market' => $setup['market']])
            @if ($mayChangeTheMoney)
                <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
            @endif
        </fieldset>
    </form>
</x-k.part>
@if ($amounts !== [])
    <x-k.part :title="translate('smallest_order_free_shipping_and_limits')" :lead="translate('each_amount_is_in_the_currency_of_this_market_and_is_never_counted_over_from_another')">
        <form method="POST" action="{{ route('admin.storefronts.markets.amounts', $code) }}" data-move="amounts">@csrf
            <fieldset @disabled(!$mayDescribe)>
                <div class="k-askings">
                @foreach ($amounts as $setting => $amount)
                    <x-k.field :label="NewMarketAmounts::nameOf($setting) . ' (' . $setup['market']['currency'] . ')'" :for="$setting" :hint="$amount === null ? translate('not_decided_yet_so_there_is_none') : null">
                        <input class="form-control" id="{{ $setting }}" name="{{ $setting }}" inputmode="decimal" maxlength="18" dir="ltr" value="{{ old($setting, $amount) }}">
                    </x-k.field>
                @endforeach
                </div>
                @if ($mayDescribe)
                    <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
                @endif
            </fieldset>
        </form>
    </x-k.part>
@endif
@if ($units)
    @include('admin-views.storefronts.markets.partials._units')
@endif
