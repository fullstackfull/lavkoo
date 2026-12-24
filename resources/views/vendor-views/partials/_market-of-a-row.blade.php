<label class="form-label" for="{{ $fieldId }}">{{ translate('market') }}</label>
<select class="form-control" id="{{ $fieldId }}" name="{{ \App\Services\Marketplace\AccountsPerMarket::FIELD }}">
    @if ($offered['may_serve_every_market'])
        <option value="">{{ translate('every_market') }}</option>
    @endif
    @foreach ($offered['markets'] as $market)
        <option value="{{ $market }}" @selected($chosen === $market)>{{ $market }}</option>
    @endforeach
</select>
<small class="text-muted">{{ $help }}</small>
