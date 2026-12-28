{{-- The addresses the phones know: five kinds, once for the whole shop and once for every market that has its own beginning. --}}
@php
    $kinds = ['' => 'home_page', '/' => 'home_page', '/product/*' => 'a_product', '/brand/*' => 'a_brand', '/products' => 'the_list_of_products'];
    $byMarket = [];
    foreach (array_unique([...$linkPaths['ios'], ...$linkPaths['android']]) as $path) {
        $market = preg_match('#^/([a-z]{2})(/.*)?$#', $path, $found) ? $found[1] : '';
        if ($market === 'go') $market = '';
        $rest = $market === '' ? $path : ($found[2] ?? '');
        $byMarket[$market][] = ['path' => $path, 'kind' => $kinds[$rest] ?? null, 'ios' => in_array($path, $linkPaths['ios'], true), 'android' => in_array($path, $linkPaths['android'], true)];
    }
@endphp
<section class="k-pane k-sheet k-known">
    <x-k.part :title="translate('the_addresses_the_phones_know')" :lead="translate('a_tap_on_one_of_these_paths_opens_the_app_instead_of_the_browser_when_it_is_installed')">
        @foreach ($byMarket as $market => $paths)
            <details class="k-known__market" @if ($market === '') open @endif>
                <summary>
                    @if ($market === '')<x-k.icon name="globe" :size="24" />{{ translate('the_whole_shop') }}@else<x-k.flag :market="strtoupper($market)" />{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: strtoupper($market)) }}@endif
                    <small>{{ translate('addresses') }}: {{ count($paths) }}</small>
                    <x-k.icon name="chevron-down" :size="18" />
                </summary>
                <ul>
                    @foreach ($paths as $one)
                        <li>
                            <b>{{ $one['kind'] ? translate($one['kind']) : translate('short_link_of_a_campaign') }}</b>
                            <code dir="ltr">{{ $one['path'] }}</code>
                            @if (!$one['ios'])<span>{{ translate('android_only') }}</span>@elseif (!$one['android'])<span>{{ translate('iphone_only') }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endforeach
        <div class="k-known__more">
            <p><x-k.icon name="marketing" :size="18" />{{ translate('campaign_short_links_are_on_this_list_so_a_poster_or_a_whatsapp_link_opens_the_app_and_still_counts_towards_its_campaign') }}
                <a href="{{ route('admin.analytics.section', ['section' => 'campaigns']) }}">{{ translate('campaigns') }}</a></p>
            <p><x-k.icon name="smartphone" :size="18" />{{ translate('android_verifies_the_whole_domain_so_the_app_intent_filters_have_to_declare_these') }}</p>
            <p><x-k.icon name="code" :size="18" />{{ translate('the_apps_read_the_same_list_over_the_api') }}: <button type="button" class="k-taken" data-k-copy="{{ rtrim(config('app.url'), '/') }}/api/v1/deep-link/config" data-k-copied="{{ translate('copied') }}" aria-label="{{ translate('copy') }}"><code dir="ltr">GET {{ rtrim(config('app.url'), '/') }}/api/v1/deep-link/config</code><x-k.icon name="copy" :size="15" /></button></p>
        </div>
    </x-k.part>
</section>
