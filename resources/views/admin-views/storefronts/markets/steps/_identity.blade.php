<x-k.card :title="translate('market_step_identity')" class="mb-3">
    <p class="fs-12 text-muted mb-3">{{ translate('country') }}: <span dir="ltr">{{ $setup['market']['country'] ?? $code }}</span> · {{ translate('code_of_the_market') }}: <span dir="ltr">{{ $code }}</span></p>
    <form method="POST" action="{{ route('admin.storefronts.markets.update', $code) }}">@csrf
        <input type="hidden" name="parts[]" value="identity">
        <fieldset @disabled(!$mayDescribe)>
            @include('admin-views.storefronts.markets.partials._identity-fields', ['market' => $setup['market']])
            @if ($mayDescribe)
                <button class="btn btn-primary btn-sm mt-3" type="submit">{{ translate('save') }}</button>
            @endif
        </fieldset>
    </form>
</x-k.card>
