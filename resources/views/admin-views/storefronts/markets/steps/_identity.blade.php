<x-k.part :title="translate('market_step_identity')" data-k-bench>
    <div class="k-named">
        @include('admin-views.storefronts.markets.partials._sign', ['market' => $setup['market']])
        <x-k.facts :items="[[translate('country'), \App\Services\Storefront\StorefrontChoice::nameOf(country: $setup['market']['country'] ?? $code)], [translate('code_of_the_market'), $code]]" />
    </div>
    <form method="POST" action="{{ route('admin.storefronts.markets.update', $code) }}">@csrf
        <input type="hidden" name="parts[]" value="identity">
        <fieldset @disabled(!$mayDescribe)>
            @include('admin-views.storefronts.markets.partials._identity-fields', ['market' => $setup['market']])
            @if ($mayDescribe)
                <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
            @endif
        </fieldset>
    </form>
</x-k.part>
