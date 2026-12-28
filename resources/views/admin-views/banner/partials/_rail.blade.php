{{-- One place of the shop with everything that was made for it, hung in its own shape. What is switched off hangs in the shade. --}}
@php
    use App\Services\BannerService;
    use App\Services\Banner\BannersByTheirPlace;
    use App\Services\Storefront\StorefrontChoice;

    $icons = ['product' => 'bottle', 'category' => 'arch', 'shop' => 'store', 'brand' => 'tag', 'custom' => 'link'];
@endphp
<section class="k-rail is-{{ BannersByTheirPlace::slug(place: $place) }}" style="--k-shape: {{ $places->shapeOf(place: $place) }}; --k-many: {{ count($here) }}">
    <header class="k-rail__head">
        <h3>{{ $bannerTypes[$place] ?? translate(str_replace('_', ' ', $place)) }}</h3>
        @if ($where = app(BannerService::class)->getPlacementTag($place))<p>{{ $where }}</p>@endif
    </header>
    <div class="k-rail__wall">
        @foreach ($here as $banner)
            @php
                $mayChangeBanner = $promotionMarkets->mayChange($banner);
                $isShown = $banner['published'] == 1;
                $opens = $leadTo[$banner->id] ?? '';
                $runsIn = $promotionMarkets->applies() ? $promotionMarkets->of($banner) : null;
                $__themePlaces = array_merge($themeUsage['ids'][$banner->id] ?? [], $themeUsage['types'][$banner->banner_type] ?? []);
                $picture = getStorageImages(path: $banner->photo_full_url, type: 'backend-banner');
            @endphp
            <article class="k-frame {{ $isShown ? '' : 'is-off' }}" id="data-{{ $banner->id }}">
                <{{ $mayChangeBanner ? 'a' : 'span' }} class="k-frame__glass" @if ($mayChangeBanner) href="{{ route('admin.banner.update', [$banner['id']]) }}" aria-label="{{ translate('edit_banner') }} {{ $opens }}" @endif>
                    <img src="{{ $picture }}" alt="" loading="lazy">
                    @if ($banner['mobile_photo'])<span class="k-frame__phone" data-k-tip="{{ translate('mobile_app_image') }}"><img src="{{ getStorageImages(path: $banner['mobile_photo_full_url'], type: 'backend-banner') }}" alt="" loading="lazy"></span>@endif
                    @if (!$isShown)<span class="k-frame__off"><x-k.icon name="eye-off" :size="15" />{{ translate('hidden') }}</span>@endif
                </{{ $mayChangeBanner ? 'a' : 'span' }}>
                <div class="k-frame__plate">
                    <p class="k-frame__opens" title="{{ $opens }}">
                        <x-k.icon :name="$icons[$banner->resource_type] ?? 'link'" :size="16" />
                        <span class="visually-hidden">{{ translate(str_replace('_', ' ', $banner->resource_type)) }}</span>
                        <bdi>{{ $opens !== '' ? $opens : translate('opens_nothing') }}</bdi>
                    </p>
                    @if ($runsIn !== null)
                        <p class="k-frame__markets" data-markets="{{ implode(', ', $runsIn) ?: translate('every_market') }}">{{ $runsIn ? implode(Session::get('direction') === 'rtl' ? '، ' : ', ', array_map(StorefrontChoice::nameOf(...), $runsIn)) : translate('every_market') }}</p>
                    @endif
                    @if (count($__themePlaces))
                        <details class="k-frame__design">
                            <summary>{{ translate('also_in_the_design') }}</summary>
                            @foreach (array_slice(array_unique($__themePlaces), 0, 3) as $__place)
                                <a href="{{ route('admin.banner.theme-layout') }}">{{ $__place }}</a>
                            @endforeach
                        </details>
                    @endif
                    <div class="k-frame__do">
                        <form action="{{ route('admin.banner.status') }}" method="post" id="banner-status{{ $banner['id'] }}-form" class="no-reload-form reload-true">
                            @csrf
                            <input type="hidden" name="id" value="{{ $banner['id'] }}">
                            <label class="switcher" for="banner-status{{ $banner['id'] }}">
                                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="banner-status{{ $banner['id'] }}" aria-label="{{ translate('published') }}"
                                       {{ $banner['published'] == 1 ? 'checked' : '' }}
                                       @disabled(!$mayChangeBanner)
                                       data-modal-type="input-change-form"
                                       data-modal-form="#banner-status{{ $banner['id'] }}-form"
                                       data-on-image="{{ $picture }}"
                                       data-off-image="{{ $picture }}"
                                       data-on-title="{{ translate('show_this_banner_in_the_shop') }}"
                                       data-off-title="{{ translate('hide_this_banner_from_the_shop') }}"
                                       data-on-message="<p>{{ translate('if_enabled_this_banner_will_be_available_on_the_website_and_customer_app') }}</p>"
                                       data-off-message="<p>{{ translate('if_disabled_this_banner_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                                       data-on-button-text="{{ translate('turn_on') }}"
                                       data-off-button-text="{{ translate('turn_off') }}">
                                <span class="switcher_control"></span>
                            </label>
                        </form>
                        @if ($mayChangeBanner)
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('admin.banner.update', [$banner['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
                            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon banner-delete-button" data-ask="{{ translate('take_this_banner_down_for_good') }}" data-picture="{{ $picture }}" data-yes="{{ translate('delete') }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" id="{{ $banner['id'] }}"><x-k.icon name="trash" :size="16" /></button>
                        @endif
                    </div>
                </div>
            </article>
        @endforeach
    </div>
</section>
