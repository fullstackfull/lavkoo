{{-- The foot of the shop's site in small, as it will stand after saving. The words come from the fields beside it. --}}
<x-k.look :note="translate('it_follows_what_you_type_before_you_save')">
    <div class="k-window k-shopfront" data-k-shopfront>
        <div class="k-window__bar">
            <svg viewBox="0 0 24 12" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 6C9.6 2.6 7.9 1.4 6 1.4a4.6 4.6 0 0 0 0 9.2c1.9 0 3.6-1.2 6-4.6s4.1-4.6 6-4.6a4.6 4.6 0 0 1 0 9.2c-1.9 0-3.6-1.2-6-4.6Z"/></svg>
            <span class="k-window__address">{{ preg_replace('~^https?://~', '', url('/')) }}</span>
        </div>
        <div class="k-shopfront__page" aria-hidden="true"><i></i><i></i><i></i></div>
        <div class="k-shopfront__foot">
            <div class="k-shopfront__name">
                <img src="{{ getStorageImages(path: getWebConfig('company_footer_logo'), type: 'own-logo-on-dark') }}" alt="" class="k-shopfront__logo">
                <strong data-k-mirror="company_name" dir="auto"></strong>
            </div>
            <ul class="k-shopfront__lines">
                <li data-k-when="company_phone"><x-k.icon name="phone" :size="15" /><span data-k-mirror="company_phone" dir="ltr"></span></li>
                <li data-k-when="company_email"><x-k.icon name="mail" :size="15" /><span data-k-mirror="company_email" dir="ltr"></span></li>
                <li data-k-when="shop_address"><x-k.icon name="pin" :size="15" /><span data-k-mirror="shop_address" dir="auto"></span></li>
            </ul>
            <dl class="k-shopfront__numbers">
                <div data-k-when="company_registration_no"><dt>{{ translate('commercial_registration') }}</dt><dd data-k-mirror="company_registration_no" dir="ltr"></dd></div>
                <div data-k-when="company_vat_no"><dt>{{ translate('vat_number') }}</dt><dd data-k-mirror="company_vat_no" dir="ltr"></dd></div>
                <div data-k-when="company_platform_no"><dt>{{ translate('business_platform') }}</dt><dd data-k-mirror="company_platform_no" dir="ltr"></dd></div>
            </dl>
            <div class="k-shopfront__end">
                <span data-k-mirror="company_copyright_text" dir="auto"></span>
                <span class="k-shopfront__pay">
                    <i data-k-when="digital_payment">{{ translate('digital_payment') }}</i>
                    <i data-k-when="cash_on_delivery">{{ translate('cash_on_delivery') }}</i>
                    <i data-k-when="offline_payment">{{ translate('offline_payment') }}</i>
                </span>
            </div>
        </div>
        <div class="k-shopfront__cookies" data-k-when="cookie_status"><p data-k-mirror="cookie_text" data-k-empty="{{ translate('type_about_the_description') }}" dir="auto"></p><b>{{ translate('accept') }}</b></div>
    </div>
    <dl class="k-shopfront__facts">
        <div><dt>{{ translate('how_an_amount_is_written') }}</dt><dd><bdi data-k-sample></bdi></dd></div>
        <div><dt>{{ translate('the_time_now_in_the_shop') }}</dt><dd><bdi data-k-clock></bdi></dd></div>
    </dl>
</x-k.look>
