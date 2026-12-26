@if ($supportTelephone = app(\App\Services\Storefront\MarketSupportTelephone::class)->shown())
    <a class="k-foot__contact-line" href="{{ 'tel:' . $supportTelephone }}">
        <i class="fi fi-rr-phone-call"></i>
        <span class="direction-ltr">{{ $supportTelephone }}</span>
    </a>
@endif
@if (($whatsapp = getWebConfig(name: 'whatsapp')) && ($whatsapp['status'] ?? 0) == 1 && !empty($whatsapp['phone']))
    <a class="k-foot__contact-line" href="https://wa.me/{{ $whatsapp['phone'] }}" target="_blank" rel="noopener">
        <i class="fa fa-whatsapp" aria-hidden="true"></i>
        <span>{{ translate('Chat_with_us_on_WhatsApp') }}</span>
    </a>
@endif
@if (getWebConfig(name: 'company_email'))
    <a class="k-foot__contact-line" href="{{ 'mailto:' . getWebConfig(name: 'company_email') }}">
        <i class="fi fi-rr-envelope"></i>
        <span class="direction-ltr">{{ getWebConfig(name: 'company_email') }}</span>
    </a>
@endif
@if (getWebConfig(name: 'shop_address'))
    <span class="k-foot__contact-line">
        <i class="fi fi-rr-marker"></i>
        <span>{{ getWebConfig(name: 'shop_address') }}</span>
    </span>
@endif
<a class="k-foot__contact-line" href="{{ auth('customer')->check() ? route('account-tickets') : route('customer.auth.login') }}">
    <i class="fi fi-rr-headset"></i>
    <span>{{ translate('support_ticket') }}</span>
</a>
