@use('App\Services\Notification\LetterBrand')
@use('App\Services\Storefront\MarketLanguage')
@props(['logo' => null])
@include('email-templates.partials.style')
<div class="lk-mail" dir="{{ MarketLanguage::directionOfLocale(locale: getDefaultLanguage()) }}">
    <div class="lk-mail-head">
        <img id="view-mail-logo" src="{{ $logo ?? LetterBrand::logo() }}" height="52" alt="{{ getWebConfig(name: 'company_name') }}">
    </div>
    <div class="lk-mail-card">
        {{ $slot }}
    </div>
</div>
