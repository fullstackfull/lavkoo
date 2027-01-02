@use('App\Services\Payments\MethodsThisMarketCanCollectWith')
@use('App\Services\Payments\Doors\ContextOfADoor')
@use('App\Services\Payments\Doors\WaysToPayHere')
@use('App\Services\Storefront\StorefrontPaymentMethods')
{{-- Themed footer (Theme Builder "footer" page): when the published version composes footer
     sections they replace this built-in footer wholesale — same replace-not-stack contract as the
     themed home. Guarded: a broken section logs and the built-in footer renders as the fallback. --}}
@php
    $__themedFooter = '';
    try {
        $__themedFooter = trim(view('theme-sections.footer')->render());
    } catch (\Throwable $themeFooterError) {
        report($themeFooterError);
        $__themedFooter = '';
    }
    echo $__themedFooter;
@endphp
@if ($__themedFooter === '')
@php
    // Everything below is drawn from what the merchant already fills in: company info and legal
    // identifiers (Business settings), pages (Pages & media), social links, and the payment
    // gateways that are actually switched on. A block with nothing behind it is simply not drawn.
    $__pages = $web_config['business_pages'] ?? collect();
    $__legal = collect([
        ['label' => translate('commercial_registration'), 'value' => getWebConfig(name: 'company_registration_no'), 'icon' => 'check-circle'],
        ['label' => translate('vat_number'), 'value' => getWebConfig(name: 'company_vat_no'), 'icon' => 'receipt'],
        ['label' => translate('business_platform'), 'value' => getWebConfig(name: 'company_platform_no'), 'icon' => 'shield-check'],
    ])->filter(fn ($row) => trim((string) $row['value']) !== '');

    $__gateways = collect();
    $__waysHere = null;
    try {
        $__waysHere = app(WaysToPayHere::class)->atLarge(context: app(ContextOfADoor::class));
        $__gateways = ($__waysHere?->rows() ?? app(MethodsThisMarketCanCollectWith::class)->keep(methods: \App\Models\Setting::where(['settings_type' => 'payment_config', 'is_active' => 1])->get()))
            ->map(function ($gateway) {
                $extra = json_decode($gateway->additional_data ?? '{}');
                $image = $extra?->gateway_image ?? null;
                $path = $image && file_exists(base_path('storage/app/public/payment_modules/gateway_image/' . $image))
                    ? dynamicStorage(path: 'storage/app/public/payment_modules/gateway_image/' . $image)
                    : ($extra?->logo_url ?? null);

                return ['title' => $extra?->gateway_title ?: ucwords(translateIfKnown(str_replace('_', ' ', $gateway->key_name))), 'image' => $path];
            });
    } catch (\Throwable $gatewayError) {
        report($gatewayError);
    }

    // A storefront does not advertise a way to pay it has switched off (requirement D2-V2).
    $__storefrontPaymentMethods = app(StorefrontPaymentMethods::class);
    if ($__storefrontPaymentMethods->isSwitchedOff(method: StorefrontPaymentMethods::DIGITAL_PAYMENT)) {
        $__gateways = collect();
    }
    $__cashOnDeliveryIsSwitchedOff = $__storefrontPaymentMethods->isSwitchedOff(method: StorefrontPaymentMethods::CASH_ON_DELIVERY)
        || !($__waysHere?->allowsOwnWay(StorefrontPaymentMethods::CASH_ON_DELIVERY) ?? true);
@endphp

<footer class="lk-foot rtl" role="contentinfo" @if (($__experience['components']['footer'] ?? 'brand') === 'brand') data-lk-scheme="dark" @endif>
    <div class="container">
        <div class="lk-foot__first">
            {{-- Who we are: the rings in their niche, and the shop's own words, the summary of the About us page the merchant wrote. --}}
            <a class="lk-foot__niche" href="{{ route('home') }}" aria-label="{{ $web_config['company_name'] }}"><x-lk.scene name="rings_link" :height="74" /></a>
            <div class="lk-foot__shop">
                <span class="lk-foot__logo">
                    @isset($__experience)
                        @include('partials.experience.logo')
                    @else
                        <img src="{{ getStorageImages(path: $web_config['footer_logo'], type: 'own-logo-on-dark') }}" alt="{{ $web_config['company_name'] }}">
                    @endisset
                </span>
                @if (!empty($web_config['meta_description']))
                    <p class="lk-foot__about" dir="auto">{{ $web_config['meta_description'] }}</p>
                @endif
            </div>
            <div class="lk-foot__letter">
                <h2>{{ translate('newsletter') }}</h2>
                <form action="{{ route('subscription') }}" method="post" data-lk-waits>
                    @csrf
                    <x-lk.icon name="mail" />
                    <input type="email" name="subscription_email" required placeholder="{{ translate('your_Email_Address') }}" aria-label="{{ translate('newsletter') }}">
                    <x-lk.button type="submit" kind="main" class="lk-keep">{{ translate('subscribe') }}</x-lk.button>
                </form>
            </div>
        </div>

        <div class="lk-foot__ways">
            {{-- Shop --}}
            <details class="lk-foot__way" open>
                <summary>{{ translate('products') }}<x-lk.icon name="chevron-down" /></summary>
                <ul>
                    <li><a href="{{ route('products') }}">{{ translate('all_products') }}</a></li>
                    @if (getWebConfig(name: 'product_brand') && \Illuminate\Support\Facades\Route::has('brands'))
                        <li><a href="{{ route('brands') }}">{{ translate('brands') }}</a></li>
                    @endif
                    <li><a href="{{ route('featured-products') }}">{{ translate('featured_products') }}</a></li>
                    <li><a href="{{ route('best-selling-products') }}">{{ translate('best_selling_product') }}</a></li>
                    <li><a href="{{ route('latest-products') }}">{{ translate('latest_products') }}</a></li>
                    @if ($web_config['flash_deals'] && $web_config['has_flash_deal_products'])
                        <li><a href="{{ route('flash-deals', ['id' => $web_config['flash_deals']['id']]) }}">{{ translate('flash_deal') }}</a></li>
                    @endif
                </ul>
            </details>

            {{-- The merchant's own policy pages --}}
            <details class="lk-foot__way" open>
                <summary>{{ translate('important_links') }}<x-lk.icon name="chevron-down" /></summary>
                <ul>
                    @foreach ($__pages->where('default_status', 1)->take(6) as $businessPage)
                        <li><a href="{{ route('business-page.view', ['slug' => $businessPage['slug']]) }}">{{ Str::limit(nameForItsReaders($businessPage->said('title')), 32, '...') }}</a></li>
                    @endforeach
                    <li><a href="{{ route('track-order.index') }}">{{ translate('track_order') }}</a></li>
                </ul>
            </details>

            {{-- Talk to us --}}
            <details class="lk-foot__way is-talk" open>
                <summary>{{ translate('contact_Us') }}<x-lk.icon name="chevron-down" /></summary>
                <div>@include('web-views.partials._contact-lines')</div>
            </details>

            <div class="lk-foot__marks">
                @if ((isset($web_config['ios']['status']) && $web_config['ios']['status']) || (isset($web_config['android']['status']) && $web_config['android']['status']))
                    <div class="lk-foot__apps">
                        @if (isset($web_config['ios']['status']) && $web_config['ios']['status'])
                            <a href="{{ $web_config['ios']['link'] }}" target="_blank" rel="noopener"><img src="{{ theme_asset(path: 'public/assets/front-end/png/apple_app.png') }}" alt="App Store" height="44" loading="lazy"></a>
                        @endif
                        @if (isset($web_config['android']['status']) && $web_config['android']['status'])
                            <a href="{{ $web_config['android']['link'] }}" target="_blank" rel="noopener"><img src="{{ theme_asset(path: 'public/assets/front-end/png/google_app.png') }}" alt="Google Play" height="44" loading="lazy"></a>
                        @endif
                    </div>
                @endif
                @if (!empty($web_config['social_media']) && count($web_config['social_media']))
                    <div class="lk-foot__social">
                        @foreach ($web_config['social_media'] as $item)
                            <a href="{{ $item->link }}" target="_blank" rel="noopener" aria-label="{{ $item->name }}" data-lk-tip="{{ ucfirst($item->name) }}"><i class="{{ $item->icon }}" aria-hidden="true"></i></a>
                        @endforeach
                    </div>
                @endif
                @if ($__gateways->isNotEmpty() || (getWebConfig(name: 'cash_on_delivery') && !$__cashOnDeliveryIsSwitchedOff))
                    <ul class="lk-foot__pay" aria-label="{{ translate('payment_methods') }}">
                        @foreach ($__gateways as $gateway)
                            <x-lk.plate tag="li" title="{{ $gateway['title'] }}">
                                @if ($gateway['image'])<img src="{{ $gateway['image'] }}" alt="{{ $gateway['title'] }}" loading="lazy">@else{{ $gateway['title'] }}@endif
                            </x-lk.plate>
                        @endforeach
                        @if (getWebConfig(name: 'cash_on_delivery') && !$__cashOnDeliveryIsSwitchedOff)
                            <x-lk.plate tag="li">{{ translate('cash_on_delivery') }}</x-lk.plate>
                        @endif
                    </ul>
                @endif
            </div>
        </div>

        <div class="lk-foot__last">
            <p class="lk-foot__copy">{{ $web_config['copyright_text'] }}</p>
            @if ($__legal->isNotEmpty())
                <ul class="lk-foot__legal">
                    @foreach ($__legal as $item)
                        <li><x-lk.icon :name="$item['icon']" size="18" /><span>{{ $item['label'] }} <bdi dir="ltr">{{ $item['value'] }}</bdi></span></li>
                    @endforeach
                </ul>
            @endif
            @if (count($__pages->where('default_status', 0)))
                <ul class="lk-foot__more">
                    @foreach ($__pages->where('default_status', 0)->take(4) as $businessPage)
                        <li><a href="{{ route('business-page.view', ['slug' => $businessPage['slug']]) }}">{{ Str::limit(nameForItsReaders($businessPage->said('title')), 24, '...') }}</a></li>
                    @endforeach
                </ul>
            @endif
            @if (($__experience['motion']['level'] ?? 'off') !== 'off')
                <button type="button" class="lk-foot-motion" data-lk-toggle="motion" data-lk-level="{{ $__experience['motion']['level'] }}" aria-pressed="false">
                    <i class="lk-i lk-i-motion" aria-hidden="true"></i>{{ translate('reduce_motion') }}
                </button>
            @endif
            @include('system-partials._privacy-choices', ['class' => 'lk-foot-motion'])
        </div>
    </div>
</footer>
@endif
{{-- Outside the foot, so that it is asked over every foot, also one the merchant composed. --}}
@php($cookie = $web_config['cookie_setting'] ? json_decode($web_config['cookie_setting']['value'], true) : null)
@if ($cookie && $cookie['status'] == 1)
    <section id="cookie-section"></section>
@endif
