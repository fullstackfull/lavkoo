@if ($supportTelephone = app(\App\Services\Storefront\MarketSupportTelephone::class)->shown())
    <a class="lk-contact" href="{{ 'tel:' . $supportTelephone }}">
        <x-lk.icon name="phone" />
        <span class="direction-ltr">{{ $supportTelephone }}</span>
    </a>
@endif
@if (($whatsapp = getWebConfig(name: 'whatsapp')) && ($whatsapp['status'] ?? 0) == 1 && !empty($whatsapp['phone']))
    <a class="lk-contact" href="https://wa.me/{{ $whatsapp['phone'] }}" target="_blank" rel="noopener">
        <i class="lk-i lk-i-whatsapp" aria-hidden="true"></i>
        <span>{{ translate('Chat_with_us_on_WhatsApp') }}</span>
    </a>
@endif
@if (getWebConfig(name: 'company_email'))
    <a class="lk-contact" href="{{ 'mailto:' . getWebConfig(name: 'company_email') }}">
        <x-lk.icon name="mail" />
        <span class="direction-ltr">{{ getWebConfig(name: 'company_email') }}</span>
    </a>
@endif
@if (getWebConfig(name: 'shop_address'))
    <span class="lk-contact">
        <x-lk.icon name="pin" />
        <span>{{ getWebConfig(name: 'shop_address') }}</span>
    </span>
@endif
<a class="lk-contact" href="{{ auth('customer')->check() ? route('account-tickets') : route('customer.auth.login') }}">
    <x-lk.icon name="help" />
    <span>{{ translate('support_requests') }}</span>
</a>
