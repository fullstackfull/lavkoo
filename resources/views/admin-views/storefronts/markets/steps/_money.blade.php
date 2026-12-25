@php $mayChangeTheMoney = $mayDescribe && !$setup['is_shipped']; @endphp
<x-k.card :title="translate('market_step_money')" class="mb-3">
    <p class="fs-12 text-muted mb-3">{{ translate('the_currency_of_a_market_is_not_changed_once_anything_was_sold_or_kept_there') }}</p>
    <form method="POST" action="{{ route('admin.storefronts.markets.update', $code) }}">@csrf
        <input type="hidden" name="parts[]" value="money">
        <fieldset @disabled(!$mayChangeTheMoney)>
            @include('admin-views.storefronts.markets.partials._money-fields', ['market' => $setup['market']])
            @if ($mayChangeTheMoney)
                <button class="btn btn-primary btn-sm mt-3" type="submit">{{ translate('save') }}</button>
            @endif
        </fieldset>
    </form>
</x-k.card>
