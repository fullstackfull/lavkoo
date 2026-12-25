<x-k.card :title="translate('market_step_language_and_places')" class="mb-3">
    <form method="POST" action="{{ route('admin.storefronts.markets.update', $code) }}">@csrf
        <input type="hidden" name="parts[]" value="language_and_places">
        <fieldset @disabled(!$mayDescribe)>
            @include('admin-views.storefronts.markets.partials._places-fields', [
                'market' => $setup['market'],
                'isShipped' => $setup['is_shipped'],
                'isOfTheCountry' => ($setup['market']['country'] ?? $code) === $code,
            ])
            @if ($mayDescribe)
                <button class="btn btn-primary btn-sm mt-3" type="submit">{{ translate('save') }}</button>
            @endif
        </fieldset>
    </form>
</x-k.card>
