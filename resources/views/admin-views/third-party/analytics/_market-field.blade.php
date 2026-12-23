{{-- The market the scripts of this page are read from and saved for (A1-10). --}}
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@if ($markets->isAsked(table: 'analytic_scripts'))
    <input type="hidden" name="{{ $markets::FIELD }}" value="{{ $market }}">
@endif
