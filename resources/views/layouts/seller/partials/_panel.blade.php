@php
    $scShopLogo = $scShop?->image_full_url ?? null;
    $scHasALogo = is_array($scShopLogo) && ($scShopLogo['status'] ?? 0) === 200 && !empty($scShopLogo['path']);
    $scGroupNow = collect($scNav)->firstWhere('key', $scActive['group'])['key'] ?? ($scNav[0]['key'] ?? null);
@endphp
{{-- One section at a time, chosen in the rail; the field above finds a page of any of them. --}}
<aside class="v2-ctxpanel" id="v2-ctxpanel">
    <div class="v2-menu-top">
        <a class="v2-brand-logo" href="{{ route('seller.home') }}" title="{{ $scShop->name ?? translate('nav_home') }}">
            <img src="{{ $scHasALogo ? $scShopLogo['path'] : getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'backend-logo') }}" alt="{{ $scShop->name ?? translate('logo') }}">
        </a>
        <label class="v2-menu-filter">
            <x-k.icon name="search" :size="15" />
            <input type="search" id="v2-menu-filter" placeholder="{{ translate('find_a_page') }}" aria-label="{{ translate('find_a_page') }}" autocomplete="off">
        </label>
    </div>
    <div class="v2-ctx-scroll">
        <p class="v2-menu-none" id="v2-menu-none" role="status" hidden>{{ translate('no_page_of_the_menu_has_that_name') }}</p>
        @foreach ($scNav as $group)
            <nav class="v2-ctx-section {{ $scGroupNow === $group['key'] ? 'v2-is-on' : '' }}" data-section="{{ $group['key'] }}" aria-label="{{ translate($group['label']) }}">
                <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate($group['label']) }}</div></div>
                <div class="v2-ctx-group">
                    @foreach ($group['items'] as $item)
                        <a class="v2-nav-item {{ $scActive['item'] === $item['key'] ? 'v2-is-active' : '' }}" data-item="sc-{{ $item['key'] }}" href="{{ $item['href'] }}"
                           @if ($scActive['item'] === $item['key']) aria-current="page" @endif>
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate($item['label']) }}</span></span>
                            <span class="v2-nav-right">
                                @if (!empty($item['legacy']))<x-k.icon name="arrow-out" :size="13" :directional="true" class="k-place-elsewhere" />@endif
                                @if ($item['badgeValue'] !== null)<span class="k-place-count is-{{ $item['badgeToneValue'] }} k-num">{{ $item['badgeValue'] }}</span>@endif
                            </span>
                        </a>
                    @endforeach
                </div>
            </nav>
        @endforeach
    </div>
    <div class="v2-ctx-foot k-places-foot">
        <a href="{{ \App\Services\SellerCenter\Shell::route('seller.settings.index') ?? url('vendor/shop/index') }}"><x-k.icon name="settings" :size="17" />{{ translate('settings') }}</a>
        <a href="{{ \App\Services\SellerCenter\Shell::route('seller.cases.index') ?? url('vendor/messages/index/customer') }}"><x-k.icon name="message" :size="17" />{{ translate('support') }}
            @if (($scCounts['cases_open'] ?? 0) > 0)<span class="k-place-count k-num">{{ $scCounts['cases_open'] }}</span>@endif
        </a>
    </div>
</aside>
<aside class="v2-rail-flyout" id="v2-rail-flyout" aria-hidden="true"></aside>
