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
