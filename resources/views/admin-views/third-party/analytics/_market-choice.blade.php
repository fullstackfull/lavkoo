{{-- One market's scripts are shown at a time (A1-10): a shop is counted by its own accounts, and a visit to one market is never sent to another's. --}}
@use('App\Services\Storefront\ProductCountry')
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@if ($markets->isAsked(table: 'analytic_scripts'))
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach ($markets->choices(table: 'analytic_scripts') as $choice)
            <a href="{{ route('admin.third-party.analytics-index', [$markets::FIELD => $choice]) }}"
               class="btn btn-sm {{ $choice === $market ? 'btn-primary' : 'btn-outline-primary' }}">{{ ProductCountry::label(country: $choice) }}</a>
        @endforeach
    </div>
@endif
