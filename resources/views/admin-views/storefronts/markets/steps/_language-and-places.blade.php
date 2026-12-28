<x-k.part :title="translate('market_step_language_and_places')">
    @include('admin-views.storefronts.markets.partials._phone', ['market' => $setup['market']])
    <form method="POST" action="{{ route('admin.storefronts.markets.update', $code) }}">@csrf
        <input type="hidden" name="parts[]" value="language_and_places">
        <fieldset @disabled(!$mayDescribe)>
            @include('admin-views.storefronts.markets.partials._places-fields', [
                'market' => $setup['market'],
                'isShipped' => $setup['is_shipped'],
                'isOfTheCountry' => ($setup['market']['country'] ?? $code) === $code,
            ])
            @if ($mayDescribe)
                <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
            @endif
        </fieldset>
    </form>
</x-k.part>
