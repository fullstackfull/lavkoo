@php use App\Services\Storefront\StorefrontChoice; @endphp
<x-k.field :label="translate('market')" :for="$fieldId" :hint="$help">
    <select class="form-control" id="{{ $fieldId }}" name="{{ \App\Services\Marketplace\AccountsPerMarket::FIELD }}">
        @if ($offered['may_serve_every_market'])
            <option value="">{{ translate('every_market') }}</option>
        @endif
        @foreach ($offered['markets'] as $market)
            <option value="{{ $market }}" @selected($chosen === $market)>{{ StorefrontChoice::nameOf(country: $market) }}</option>
        @endforeach
    </select>
</x-k.field>
