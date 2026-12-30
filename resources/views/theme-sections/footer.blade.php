{{-- Storefront renderer for the Theme Builder's FOOTER sections.
     Replace-not-stack, exactly like the themed home: when the published (or previewed) version has
     visible footer sections they REPLACE the built-in footer wholesale; when this outputs nothing
     the built-in footer renders unchanged. The copyright bar is always appended so replacing the
     footer can never drop the legal line. --}}
@php
    $__footerSections = app(\App\Services\Theme\StorefrontThemeRenderer::class)->sectionsFor('footer');
    $__look = app(\App\Services\Theme\StorefrontThemeRenderer::class)->publishedGlobalSettings(app(\App\Services\Theme\ThemeManager::class))['experience'] ?? null;

    // Only sections that actually SHOW something count. A footer_columns section without a single
    // visible block (a merchant added the section but no columns yet) must not replace the built-in
    // footer with an empty shell — that reads as "the footer broke".
    $__footerSections = collect($__footerSections ?? [])
        ->filter(function ($section) {
            $settings = $section['settings'] ?? [];
            if (($settings['visible'] ?? true) === false) {
                return false;
            }
            return match ($section['type'] ?? null) {
                'footer_columns' => count($section['blocks'] ?? []) > 0,
                'custom_html'    => trim((string) ($settings['content'] ?? '')) !== '',
                'newsletter'     => true,
                'app_download'   => (bool) array_filter(array_map(app(\App\Services\DeepLink\AppLinkService::class)->storeUrl(...), ['android', 'ios'])),
                default          => false,
            };
        })->values()->all();
@endphp

@if (!empty($__footerSections))
<footer class="tb-footer rtl" role="contentinfo" @if (($__look['components']['footer'] ?? 'brand') === 'brand') data-lk-scheme="dark" @endif>
    @foreach ($__footerSections as $__section)
        @php
            $type = $__section['type'] ?? null;
            $s = $__section['settings'] ?? [];
            $blocks = collect($__section['blocks'] ?? [])->map(fn ($b) => ['type' => $b['type'] ?? '', 's' => $b['settings'] ?? []]);
            $sectionKey = 'tbf-' . ($__section['id'] ?? $loop->index);
            $align = in_array($s['alignment'] ?? 'start', ['center', 'end'], true) ? $s['alignment'] : 'start';
            $cols = max(1, min(6, (int) ($s['columns'] ?? 4)));
            $measures = '--tb-cols:' . $cols . ';'
                . (isset($s['padding_top']) ? 'padding-top:' . max(0, (int) $s['padding_top']) . 'px;' : '')
                . (isset($s['padding_bottom']) ? 'padding-bottom:' . max(0, (int) $s['padding_bottom']) . 'px;' : '');
            $sectionStyle = !empty($s['background']) ? 'background:' . $s['background'] . ';' : '';
            $breakpointCss = theme_section_breakpoint_css(settings: $s, selector: '#' . $sectionKey);
            // As in the page's own sections: on the element they outrank the tablet's and the phone's values.
            if ($__look !== null) {
                $breakpointCss = "#{$sectionKey}{{$measures}}{$breakpointCss}";
            } else {
                $sectionStyle = $measures . $sectionStyle;
            }
        @endphp
        @continue(($s['visible'] ?? true) === false)

        @if ($breakpointCss)<style>{!! $breakpointCss !!}</style>@endif
        <div id="{{ $sectionKey }}" class="tb-footer__section tbf-align-{{ $align }}"
             data-tb-section="{{ $__section['id'] ?? '' }}" style="{{ $sectionStyle }}">
            <div class="{{ ($s['width'] ?? 'container') === 'full' ? 'container-fluid' : 'container' }}{{ ($s['width'] ?? '') === 'narrow' ? ' is-narrow' : '' }}" >
                @switch($type)

                    @case('footer_columns')
                        <div class="tb-footer__grid">
                            @foreach ($blocks as $block)
                                @php $b = $block['s']; @endphp
                                <div>
                                    @if (!empty($b['title']))<h5>{{ $b['title'] }}</h5>@endif

                                    @switch($block['type'])
                                        @case('menu')
                                            <ul>
                                                @foreach (preg_split('/\r\n|\r|\n/', (string) ($b['links'] ?? '')) as $line)
                                                    @php
                                                        [$label, $url] = array_pad(explode('|', $line, 2), 2, null);
                                                        $label = trim((string) $label);
                                                        $url = trim((string) $url);
                                                    @endphp
                                                    @if ($label !== '')
                                                        <li><a @if ($url !== '') href="{{ $url }}" @endif>{{ $label }}</a></li>
                                                    @endif
                                                @endforeach
                                            </ul>
                                            @break

                                        @case('text')
                                            <div class="tb-footer__words">{{ $b['content'] ?? '' }}</div>
                                            @break

                                        @case('contact')
                                            <ul class="tb-footer__contact">
                                                @if (!empty($b['address']))<li><x-lk.icon name="pin" /><span>{{ $b['address'] }}</span></li>@endif
                                                @if (!empty($b['phone']))<li><x-lk.icon name="phone" /><a dir="ltr" href="tel:{{ $b['phone'] }}">{{ $b['phone'] }}</a></li>@endif
                                                @if (!empty($b['email']))<li><x-lk.icon name="mail" /><a href="mailto:{{ $b['email'] }}">{{ $b['email'] }}</a></li>@endif
                                            </ul>
                                            @break

                                        @case('social')
                                            <ul class="tb-footer__social">
                                                @foreach (['facebook' => 'fi fi-brands-facebook', 'instagram' => 'fi fi-brands-instagram', 'tiktok' => 'fi fi-brands-tik-tok', 'youtube' => 'fi fi-brands-youtube', 'x' => 'fi fi-brands-twitter-alt'] as $network => $icon)
                                                    @if (!empty($b[$network]))
                                                        <li><a href="{{ $b[$network] }}" target="_blank" rel="noopener" aria-label="{{ $network }}"><i class="{{ $icon }}"></i></a></li>
                                                    @endif
                                                @endforeach
                                            </ul>
                                            @break

                                        @case('apps')
                                            @if (!empty($b['image']))<img class="tb-apps__picture" src="{{ $b['image'] }}" alt="" loading="lazy">@endif
                                            <div class="tb-apps">
                                                @if (!empty($b['google_play']))
                                                    <a href="{{ $b['google_play'] }}" target="_blank" rel="noopener">
                                                        <img src="{{ dynamicAsset(path: 'public/assets/front-end/png/google_app.png') }}" alt="Google Play">
                                                    </a>
                                                @endif
                                                @if (!empty($b['app_store']))
                                                    <a href="{{ $b['app_store'] }}" target="_blank" rel="noopener">
                                                        <img src="{{ dynamicAsset(path: 'public/assets/front-end/png/apple_app.png') }}" alt="App Store">
                                                    </a>
                                                @endif
                                            </div>
                                            @break
                                    @endswitch
                                </div>
                            @endforeach
                        </div>
                        @break

                    @case('newsletter')
                        <div class="tb-news tb-news--{{ $s['style'] ?? 'panel' }}">
                            <div>
                                <h5>{{ $s['title'] ?: translate('newsletter') }}</h5>
                                <div class="tb-footer__words">{{ $s['subtitle'] ?: translate('subscribe_to_our_new_channel_to_get_latest_updates') }}</div>
                            </div>
                            <div>
                                <form class="tb-news-form" data-lk-waits action="{{ route('subscription') }}" method="post">
                                    @csrf
                                    <input type="email" name="subscription_email" placeholder="{{ translate('your_Email_Address') }}" aria-label="{{ translate('newsletter') }}" required>
                                    <x-lk.button type="submit" kind="main" class="lk-keep">{{ translate('subscribe') }}</x-lk.button>
                                </form>
                            </div>
                        </div>
                        @break

                    @case('app_download')
                        @php
                            $storeLinks = app(\App\Services\DeepLink\AppLinkService::class);
                            [$androidUrl, $iosUrl] = [$storeLinks->storeUrl('android'), $storeLinks->storeUrl('ios')];
                        @endphp
                        @if ($androidUrl || $iosUrl)
                            <div class="tb-getapp">
                                @if (!empty($s['image']))<img class="tb-apps__picture" src="{{ $s['image'] }}" alt="" loading="lazy">@endif
                                <div class="tb-getapp__said">
                                    @if (!empty($s['eyebrow']))<small>{{ $s['eyebrow'] }}</small>@endif
                                    <h5>{{ $s['title'] ?: translate('get_the_app') }}</h5>
                                    @if (!empty($s['subtitle']))<div class="tb-footer__words">{{ $s['subtitle'] }}</div>@endif
                                    @include('theme-sections.partials.app-figures')
                                </div>
                                <div class="tb-apps {{ ($s['style'] ?? 'split') === 'strip' ? '' : 'is-upright' }}">
                                    @if ($androidUrl)<a href="{{ $androidUrl }}" rel="noopener"><img src="{{ dynamicAsset(path: 'public/assets/front-end/png/google_app.png') }}" alt="Google Play"></a>@endif
                                    @if ($iosUrl)<a href="{{ $iosUrl }}" rel="noopener"><img src="{{ dynamicAsset(path: 'public/assets/front-end/png/apple_app.png') }}" alt="App Store"></a>@endif
                                </div>
                                @if ($s['qr'] ?? true)<div class="tb-getapp__qr" >{!! app(\App\Services\Analytics\Support\QrCode::class)->svg(url('/'), 96) !!}</div>@endif
                            </div>
                        @endif
                        @break

                    @case('custom_html')
                        <div class="tb-footer__words">{!! \App\Services\Fulfillment\Support\HtmlSanitizer::clean($s['content'] ?? '') !!}</div>
                        @break

                @endswitch
            </div>
        </div>
    @endforeach

    <div class="tb-footer__bottom">
        <div class="container">{{ $web_config['copyright_text'] ?? '' }} @include('system-partials._privacy-choices', ['class' => 'lk-foot-motion'])</div>
    </div>
</footer>
@endif
