{{-- Themed announcement bar(s) from the Theme Builder's "header" page. Additive: the built-in
     header below always renders; a broken section logs and the bar is simply absent. --}}
@php
    try {
        echo view('theme-sections.header')->render();
    } catch (\Throwable $themeHeaderError) {
        report($themeHeaderError);
    }
@endphp
@php($announcement=getWebConfig(name: 'announcement'))

@if (isset($announcement) && $announcement['status']==1)
    <div class="lk-strip d--none" id="announcement" style="--lk-strip:{{ $announcement['color'] }};--lk-strip-ink:{{ $announcement['text_color'] }}">
        <span>{{ $announcement['announcement'] }}</span>
        <button type="button" class="lk-strip__shut web-announcement-slideUp" aria-label="{{ translate('close') }}"><x-lk.icon name="close" size="18" /></button>
    </div>
@endif
@php($supportTelephone = app(\App\Services\Storefront\MarketSupportTelephone::class)->shown())
@php($storefrontChoice = app(\App\Services\Storefront\StorefrontChoice::class))
@php($currency_model = getWebConfig(name: 'currency_model'))
@php($whatTheWindowAsks = translate($storefrontChoice->isOffered() ? 'where_do_you_shop' : ($currency_model == 'multi_currency' ? 'currency_and_language' : 'language_of_the_shop')))
@php($businessMode = getWebConfig(name: 'business_mode'))
@php($languages = array_filter(is_array($web_config['language']) ? $web_config['language'] : [], static fn ($language) => $language['status'] == 1))
@php($languageNow = collect($languages)->firstWhere('code', getDefaultLanguage()))
@php($categories = \App\Utils\CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting(dataLimit: 11))
@php($searchExamples = isset($__experience) ? \App\Services\Theme\Experience\SearchExamples::of(experience: $__experience, locale: getDefaultLanguage()) : [])
@php($beginsAtNight = trim($__env->yieldPushContent('begins_at_night')) !== '')
{{-- The "rtl" class is the live direction hook for header CSS, not dead code. --}}
<header class="rtl">
    <div class="lk-top navbar-sticky" @if ($beginsAtNight) data-lk-scheme="dark" data-lk-over @endif>
        <span class="lk-top__glass" aria-hidden="true"></span>

        <div class="lk-top__row">
            <a class="lk-top__logo" href="{{ route('home') }}" aria-label="{{ $web_config['company_name'] }}">
                @isset($__experience)
                    @if (app(\App\Services\Theme\UploadedLogos::class)->areWorn())
                        @include('partials.experience.logo')
                        @include('partials.experience.logo', ['isForAPhone' => true])
                    @else
                        @include('partials.experience.logo')
                        <span class="lk-top__rings" aria-hidden="true"></span>
                    @endif
                @else
                    <img src="{{ getStorageImages(path: $web_config['web_logo'], type: 'own-logo') }}" alt="{{ $web_config['company_name'] }}">
                @endisset
            </a>

            <button type="button" class="lk-top__departments category-menu-toggle-btn" aria-expanded="false" aria-controls="lk-departments">
                <x-lk.icon name="grid" size="19" /><span>{{ translate('categories') }}</span>
            </button>

            <div class="lk-top__search search-form-mobile">
                <form action="{{route('products')}}" type="submit" class="search_form" role="search">
                    <input class="lk-top__field search-bar-input" type="search" autocomplete="off" data-given-value=""
                           placeholder="{{ $searchExamples[0] ?? translate("search_for_items") . '...' }}"
                           @if ($searchExamples !== []) data-lk-examples="{{ json_encode($searchExamples, JSON_UNESCAPED_UNICODE) }}" @endif
                           aria-label="{{ translate('search_for_items') }}" name="name" value="{{ request('name') }}">
                    <input type="hidden" name="global_search_input" value="1">
                    <button class="lk-top__find search_button" aria-label="{{ translate('search') }}" type="submit"><x-lk.icon name="search" /></button>
                    <button class="lk-top__cancel close-search-form-mobile" type="button">{{ translate('cancel') }}</button>
                    <input name="data_from" value="search" hidden>
                    <input name="page" value="1" hidden>
                    <div class="lk-top__found search-card mobile-search-card"><div class="search-result-box"></div></div>
                </form>
            </div>

            <div class="lk-top__tools navbar-toolbar">
                <button type="button" class="lk-top__tool is-find open-search-form-mobile" aria-label="{{ translate('search') }}"><x-lk.icon name="search" size="21" /></button>
                <button type="button" class="lk-top__place" data-lk-open="lk-place" aria-haspopup="dialog" aria-label="{{ $storefrontChoice->isOffered() ? translate('store') . ', ' . translate('currency') . ', ' . translate('language_of_the_shop') : $whatTheWindowAsks }}">
                    <x-lk.icon name="globe" size="19" />
                    <span>
                        @if ($storefrontChoice->isOffered())<b>{{ \App\Services\Storefront\StorefrontChoice::nameOf(\App\Services\Storefront\StorefrontContext::current()->storefront) }}</b>@endif
                        <small>{{ $languageNow ? languageNameForItsReaders(code: $languageNow['code'], name: $languageNow['name']) : '' }}@if ($currency_model == 'multi_currency') <bdi>{{ session('currency_code') }}</bdi>@endif</small>
                    </span>
                </button>
                @if($__experience['appearance']['allow_toggle'] ?? false)
                    @include('partials.experience.mode-toggle')
                @endif
                <a class="lk-top__tool is-hearts" href="{{ route('wishlists') }}" aria-label="{{ translate('wishlist') }}" data-lk-tip="{{ translate('wishlist') }}">
                    <x-lk.icon name="heart" size="21" />
                    <span class="lk-top__lamp countWishlist">{{ session()->has('wish_list') ? count(session('wish_list')) : 0 }}</span>
                </a>
                @if(auth('customer')->check())
                    <div class="lk-top__me dropdown">
                        {{-- href keeps the toggle reachable by the keyboard. --}}
                        <a class="lk-top__tool" href="#" id="profileDropdownButton" role="button" data-toggle="dropdown" data-display="static" aria-haspopup="true" aria-expanded="false" aria-label="{{ translate('account') }}">
                            @php($me = auth('customer')->user())
                            @if (($me->image_full_url['status'] ?? 404) == 200)
                                <img class="lk-top__face" alt="" width="36" height="36" src="{{ getStorageImages(path: $me->image_full_url, type: 'avatar') }}">
                            @elseif (trim($me['f_name'] . $me['l_name']) !== '')
                                <b class="lk-top__face" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($me['f_name'] . $me['l_name']), 0, 1)) }}</b>
                            @else
                                <x-lk.icon name="user" size="21" />
                            @endif
                        </a>
                        <div class="lk-drop is-end dropdown-menu" aria-labelledby="profileDropdownButton">
                            <p class="lk-drop__hello">{{ translate('hello')}} <b dir="auto">{{ Str::limit(auth('customer')->user()->f_name, 10) }}</b></p>
                            <a href="{{ route('my-account') }}"><x-lk.icon name="grid" />{{ translate('account')}}</a>
                            <a href="{{ route('account-oder') }}"><x-lk.icon name="orders" />{{ translate('my_Order')}}</a>
                            <a href="{{ route('user-account') }}"><x-lk.icon name="user" />{{ translate('my_Profile')}}</a>
                            <a class="is-apart" href="{{ route('customer.auth.logout') }}"><x-lk.icon name="power" />{{ translate('sign_out')}}</a>
                        </div>
                    </div>
                @else
                    <div class="lk-top__me dropdown">
                        <a class="lk-top__tool" id="authDropdownButton" role="button" data-toggle="dropdown" data-display="static" aria-haspopup="true" href="#" rel="nofollow" aria-expanded="false" aria-label="{{ translate('sign_in') }}">
                            <x-lk.icon name="user" size="21" />
                        </a>
                        <div class="lk-drop is-end dropdown-menu" aria-labelledby="authDropdownButton">
                            <a href="{{ route('customer.auth.login') }}"><x-lk.icon name="user" />{{ translate('sign_in')}}</a>
                            <a href="{{ route('customer.auth.sign-up') }}"><x-lk.icon name="user-plus" />{{ translate('sign_up')}}</a>
                        </div>
                    </div>
                @endif
                <div id="cart_items">
                    @include('layouts.front-end.partials._cart')
                </div>
                <button class="lk-top__tool is-menu" aria-label="{{ translate('menu') }}" type="button" data-toggle="collapse" data-target="#navbarCollapse" aria-controls="navbarCollapse" aria-expanded="false"><x-lk.icon name="list" size="22" /></button>
            </div>
        </div>

        <nav class="lk-nav collapse" id="navbarCollapse" aria-label="{{ translate('main_menu') }}">
            <div class="lk-nav__head">
                <span class="lk-nav__logo">@isset($__experience) @include('partials.experience.logo') @endisset</span>
                <button class="lk-window__shut" type="button" data-toggle="collapse" data-target="#navbarCollapse" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
            </div>

            <div class="lk-nav__held">
                <a class="lk-nav__home" href="{{ route('home') }}" @if (request()->is('/')) aria-current="page" @endif><x-lk.icon name="home" />{{ translate('home')}}</a>
                @inject('mainMenu', 'App\Services\Theme\MainMenu')
                <div class="lk-nav__departments">
                    @if($mainMenu->picturedDepartments())
                        @include('theme-sections.partials.phone-departments', ['menu' => $mainMenu->picturedDepartments(), 'links' => $mainMenu->linksOverTheDepartments(), 'departments' => $categories])
                    @else
                        @if ($mainMenu->linksOverTheDepartments())
                            <div class="lk-menu-links">
                                @foreach($mainMenu->linksOverTheDepartments() as $menuLink)
                                    <a class="lk-menu-link is-{{ $menuLink['tone'] }}" href="{{ $menuLink['link'] }}"><span>{{ $menuLink['text'] }}</span></a>
                                @endforeach
                            </div>
                        @endif
                        <p class="lk-nav__name">{{ translate('categories')}}</p>
                        <ul class="lk-nav__shelf">
                            @foreach($categories->take(9) as $category)
                                <li>
                                    @if ($category->childes->count() > 0)
                                        <details class="lk-nav__inside" name="lk-inside">
                                            <summary><span class="lk-arch"><img loading="lazy" width="44" height="54" src="{{ getStorageImages(path: $category?->icon_full_url, type: 'category') }}" alt=""></span>{{ $category['name'] }}<x-lk.icon name="chevron-down" size="18" /></summary>
                                            <ul>
                                                <li><a class="is-whole" href="{{ route('category-products', ['slug' => $category->wordInItsAddress()]) }}">{{ translate('view_all') }}</a></li>
                                                @foreach($category['childes'] as $subCategory)
                                                    <li><a href="{{ route('category-products', ['slug' => $subCategory->wordInItsAddress()]) }}">{{$subCategory['name']}}</a>
                                                        @if($subCategory->childes->count()>0)
                                                            <ul>
                                                                @foreach($subCategory['childes'] as $subSubCategory)
                                                                    <li><a href="{{ route('category-products', ['slug' => $subSubCategory->wordInItsAddress()]) }}">{{ $subSubCategory['name'] }}</a></li>
                                                                @endforeach
                                                            </ul>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @else
                                        <a href="{{ route('category-products', ['slug' => $category->wordInItsAddress()]) }}"><span class="lk-arch"><img loading="lazy" width="44" height="54" src="{{ getStorageImages(path: $category?->icon_full_url, type: 'category') }}" alt=""></span>{{ $category['name'] }}</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <a class="lk-nav__all" href="{{ route('categories') }}">{{ translate('view_more') }}</a>
                    @endif
                </div>

                <ul class="navbar-nav">
                    <li class="lk-nav__at-home" data-lk-stop><a href="{{ route('home') }}" @if (request()->is('/')) aria-current="page" @endif>{{ translate('home')}}</a></li>

                    @foreach($mainMenu->linksInTheBar() as $menuLink)
                        <li data-lk-stop>
                            <a class="lk-menu-link is-{{ $menuLink['tone'] }}" href="{{ $menuLink['link'] }}"><span>{{ $menuLink['text'] }}</span></a>
                        </li>
                    @endforeach

                    @if(getWebConfig(name: 'product_brand'))
                        <li class="dropdown" data-lk-stop>
                            <a href="#" role="button" data-toggle="dropdown" data-display="static" aria-haspopup="true" aria-expanded="false" @if (request()->routeIs('brands', 'brand-products')) aria-current="true" @endif>{{ translate('Brands') }}<x-lk.icon name="chevron-down" size="16" /></a>
                            <ul class="lk-drop is-many dropdown-menu">
                                @php($brandIndex=0)
                                @foreach(\App\Utils\BrandManager::getActiveBrandWithCountingAndPriorityWiseSorting() as $brand)
                                    @php($brandIndex++)
                                    @if($brandIndex < 10 && !empty($brand['slug']))
                                        <li>
                                            <a href="{{ route('brand-products', ['slug' => $brand['slug']]) }}">{{ $brand['name'] }}
                                                @if($brand['brand_products_count'] > 0 )<small>{{ $brand['brand_products_count'] }}</small>@endif
                                            </a>
                                        </li>
                                    @endif
                                @endforeach
                                <li class="is-apart"><a href="{{route('brands')}}">{{ translate('view_more') }}</a></li>
                            </ul>
                        </li>
                    @endif

                    <?php
                        // One offer type alone links directly; two or more collapse into the
                        // Offers dropdown. The old checks re-ran getFeaturedDealsProductList()
                        // seven times per render, and two exclusion clauses used
                        // ($web_config['flash_deals'] || ...) where every positive check uses
                        // (... && ...) - so an empty flash-deal record wrongly demoted a solo
                        // featured or clearance link into the dropdown.
                        // (A raw PHP block, not a Blade php block: this file opens with the
                        // inline parenthesized form on line 1, and Blade pairs that opener
                        // with any later block terminator - even inside a comment - and
                        // swallows everything between as raw PHP.)
                        $hasFeaturedDeals = count(getFeaturedDealsProductList()) > 0;
                        $hasFlashDeals = $web_config['flash_deals'] && count($web_config['flash_deals_products']) > 0;
                        $hasDiscounts = $web_config['discount_product'] > 0;
                        $hasClearanceSale = $web_config['clearance_sale_product_count'] > 0;
                        $offerTypeCount = (int) $hasFeaturedDeals + (int) $hasFlashDeals + (int) $hasDiscounts + (int) $hasClearanceSale;
                    ?>
                    @if($offerTypeCount === 1)
                        <li data-lk-stop>
                            @if($hasFeaturedDeals)
                                <a href="{{ route('featured-deal-products') }}">{{ translate('featured_Deal')}}</a>
                            @elseif($hasFlashDeals)
                                <a href="{{ route('flash-deals', ['id' => $web_config['flash_deals']['id'] ?? 0]) }}">{{ translate('flash_deal')}}</a>
                            @elseif($hasDiscounts)
                                <a href="{{ route('discounted-products') }}">{{ translate('discounted_products')}}</a>
                            @else
                                <a href="{{ route('clearance-sale-products') }}">{{ translate('clearance_Sale')}}</a>
                            @endif
                        </li>
                    @elseif($offerTypeCount > 1)
                        <li class="dropdown" data-lk-stop>
                            <button type="button" id="offersDropdownButton" data-toggle="dropdown" data-display="static" aria-haspopup="true" aria-expanded="false" @if (request()->routeIs('featured-deal-products', 'flash-deals', 'discounted-products', 'clearance-sale-products')) aria-current="true" @endif>{{ translate('offers')}}<x-lk.icon name="chevron-down" size="16" /></button>
                            <div class="lk-drop dropdown-menu" aria-labelledby="offersDropdownButton">
                                @if($hasFeaturedDeals)
                                    <a href="{{ route('featured-deal-products') }}"><x-lk.icon name="sparkles" />{{ translate('featured_Deal')}}</a>
                                @endif
                                @if($hasFlashDeals)
                                    <a href="{{ route('flash-deals',['id' => $web_config['flash_deals']['id'] ?? 0]) }}"><x-lk.icon name="hourglass" />{{ translate('flash_deal')}}</a>
                                @endif
                                @if($hasDiscounts)
                                    <a href="{{ route('discounted-products') }}"><x-lk.icon name="percent" />{{ translate('discounted_products')}}</a>
                                @endif
                                @if($hasClearanceSale)
                                    <a href="{{ route('clearance-sale-products') }}"><x-lk.icon name="tag" />{{ translate('clearance_Sale')}}</a>
                                @endif
                            </div>
                        </li>
                    @endif

                    @if ($web_config['digital_product_setting'] && count($web_config['publishing_houses_header'] ?? []) == 1)
                        @php($firstPublisherID = is_array($web_config['publishing_houses_header']) && isset($web_config['publishing_houses_header']['id']) ? $web_config['publishing_houses_header']['id'] : $web_config['publishing_houses_header']?->first()?->id)
                        <li data-lk-stop>
                            <a href="{{ route('products',['data_from' => 'publishing_house', 'publishing_house_id' => $firstPublisherID, 'product_type' => 'digital', 'page'=>1]) }}">{{ translate('Publication_House') }}</a>
                        </li>
                    @elseif ($web_config['digital_product_setting'] && count($web_config['publishing_houses_header'] ?? []) > 1)
                        <li class="dropdown" data-lk-stop>
                            <a href="#" role="button" data-toggle="dropdown" data-display="static" aria-haspopup="true" aria-expanded="false">{{ translate('Publication_House') }}<x-lk.icon name="chevron-down" size="16" /></a>
                            <ul class="lk-drop is-many dropdown-menu">
                                @php($publishingHousesIndex=0)
                                @foreach(($web_config['publishing_houses_header'] ?? []) as $publishingHouseItem)
                                    @if($publishingHousesIndex < 10 && $publishingHouseItem['name'] != 'Unknown')
                                        @php($publishingHousesIndex++)
                                        <li>
                                            <a href="{{ route('products',['data_from' => 'publishing_house', 'publishing_house_id' => $publishingHouseItem['id'], 'product_type' => 'digital', 'page'=>1]) }}">{{ $publishingHouseItem['name'] }}
                                                @if($publishingHouseItem['publishing_house_products_count'] > 0 )<small>{{ $publishingHouseItem['publishing_house_products_count'] }}</small>@endif
                                            </a>
                                        </li>
                                    @endif
                                @endforeach
                                <li class="is-apart"><a href="{{ route('products', ['data_from' => 'publishing_house', 'product_type' => 'digital', 'page' => 1]) }}">{{ translate('view_more') }}</a></li>
                            </ul>
                        </li>
                    @endif

                    @if ($businessMode == 'multi')
                        <li data-lk-stop><a href="{{route('vendors')}}" @if (request()->routeIs('vendors')) aria-current="page" @endif>{{ translate('all_shops')}}</a></li>
                    @endif

                    @if(function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'Auction') && getWebConfig(name: 'auction_feature_status'))
                        <li data-lk-stop>
                            <a href="{{ route('auction.index') }}" @if (Request::is('auction*')) aria-current="page" @endif>{{ translate('Auctions') }}</a>
                        </li>
                    @endif
                </ul>

                <div class="lk-nav__own">
                    @if(auth('customer')->check())
                        <a href="{{route('my-account')}}"><x-lk.icon name="user" />{{ translate('account')}}</a>
                        <a href="{{route('wishlists')}}"><x-lk.icon name="heart" />{{ translate('Wishlist')}}</a>
                    @else
                        <a href="{{route('customer.auth.login')}}"><x-lk.icon name="user" />{{ translate('sign_in')}}</a>
                        <a href="{{route('customer.auth.sign-up')}}"><x-lk.icon name="user-plus" />{{ translate('sign_up')}}</a>
                    @endif
                    <button type="button" data-lk-open="lk-place"><x-lk.icon name="globe" />
                        @if ($storefrontChoice->isOffered()){{ \App\Services\Storefront\StorefrontChoice::nameOf(\App\Services\Storefront\StorefrontContext::current()->storefront) }}@else{{ translate('language_of_the_shop') }}@endif
                        <small>{{ $languageNow ? languageNameForItsReaders(code: $languageNow['code'], name: $languageNow['name']) : '' }}@if ($currency_model == 'multi_currency') <bdi>{{ session('currency_code') }}</bdi>@endif</small>
                    </button>
                    @if($__experience['appearance']['allow_toggle'] ?? false)
                        <button type="button" data-lk-toggle="mode" aria-pressed="false"><x-lk.icon name="bulb" />{{ translate('dark_mode') }}<span class="lk-switch__way" aria-hidden="true"></span></button>
                    @endif
                    @if(auth('customer')->check())
                        <a href="{{route('customer.auth.logout')}}"><x-lk.icon name="power" />{{ translate('sign_out')}}</a>
                    @endif
                </div>
            </div>
        </nav>

        <div class="megamenu-wrap" id="lk-departments">
            <div class="category-menu-wrap">
                    <ul class="category-menu">
                        @if($mainMenu->linksOverTheDepartments())
                            <li class="lk-menu-links">
                                @foreach($mainMenu->linksOverTheDepartments() as $menuLink)
                                    <a class="lk-menu-link is-{{ $menuLink['tone'] }}" href="{{ $menuLink['link'] }}"><span>{{ $menuLink['text'] }}</span></a>
                                @endforeach
                            </li>
                        @endif
                        @foreach ($categories as $key=>$category)
                            <li class="lk-department">
                                <a class="lk-department__way" href="{{ route('category-products', ['slug' => $category->wordInItsAddress()]) }}">
                                    <span class="lk-arch"><img loading="lazy" width="160" height="200" src="{{ getStorageImages(path: $category?->icon_full_url, type: 'category') }}" alt=""></span>
                                    <span class="lk-department__name">{{ $category->name }}</span>
                                </a>
                                @if ($category->childes->count() > 0)
                                    <div class="mega_menu">
                                        @foreach ($category->childes as $sub_category)
                                            <a href="{{ route('category-products', ['slug' => $sub_category->wordInItsAddress()]) }}">{{ $sub_category->name }}</a>
                                            @if ($sub_category->childes->count() >0)
                                                @foreach ($sub_category->childes as $sub_sub_category)
                                                    <a class="is-deeper" href="{{ route('category-products', ['slug' => $sub_sub_category->wordInItsAddress()]) }}">{{ $sub_sub_category->name }}</a>
                                                @endforeach
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                                @if($mainMenu->picturesBy($category))
                                    <div class="lk-menu-pictures">
                                        @foreach($mainMenu->picturesBy($category) as $menuPicture)
                                            <a href="{{ $menuPicture['link'] }}">@include('theme-sections.partials.picture', ['card' => ['image_alt' => $menuPicture['image_alt'], 'title' => ''] + $menuPicture])<span>{{ $menuPicture['title'] }}</span></a>
                                        @endforeach
                                    </div>
                                @endif
                            </li>
                        @endforeach
                        <li class="text-center">
                            <a class="lk-btn" href="{{route('categories')}}">{{ translate('view_all') }}</a>
                        </li>
                    </ul>
            </div>
        </div>
    </div>
</header>

{{-- Where one shops: the country with its money and the language, and who to ask. Each country is a form because choosing is a change, and the server answers it by sending the visitor to the same page inside it. --}}
<x-lk.window id="lk-place" kind="near" wide="420" :title="$whatTheWindowAsks">
    @if($storefrontChoice->isOffered())
        <div class="lk-place__shops" role="group" aria-label="{{ translate('store') }}">
            @foreach($storefrontChoice->offered() as $storefront)
                <form action="{{ route('storefront.choose') }}" method="post">
                    @csrf
                    <input type="hidden" name="storefront" value="{{ $storefront['country'] }}">
                    <button type="submit" class="lk-place__shop" @if ($storefront['chosen']) aria-current="true" @endif>
                        <img src="{{ theme_asset(path: 'public/assets/front-end/img/flags/' . strtolower(\App\Services\Storefront\StorefrontCountry::of($storefront['country'])) . '.png') }}" alt="" width="26" height="18" loading="lazy">{{ $storefront['name'] }}
                    </button>
                </form>
            @endforeach
        </div>
    @endif
    @if($currency_model=='multi_currency')
        <div class="lk-place__part">
            <h3>{{ translate('currency') }}</h3>
            <div class="lk-chips">
                {{-- getActiveCurrencies() is cached; CurrencyRepository busts it on any change. --}}
                @foreach (getActiveCurrencies() as $currency)
                    <button type="button" class="lk-chip get-currency-change-function" data-code="{{$currency['code']}}" aria-pressed="{{ $currency['code'] === session('currency_code') ? 'true' : 'false' }}">{{ $currency->name }}</button>
                @endforeach
            </div>
        </div>
    @endif
    <div class="lk-place__part">
        <h3>{{ translate('language_of_the_shop') }}</h3>
        <div class="lk-chips">
            @foreach($languages as $data)
                <button type="button" class="lk-chip change-language" data-action="{{route('change-language')}}" data-language-code="{{$data['code']}}" aria-pressed="{{ $data['code'] == getDefaultLanguage() ? 'true' : 'false' }}" lang="{{ \App\Services\Localization\LanguageOfAFolder::of($data['code']) }}">{{ languageNameForItsReaders(code: $data['code'], name: $data['name']) }}</button>
            @endforeach
        </div>
    </div>
    <div class="lk-place__part is-ways">
        <a href="tel:{{ $supportTelephone }}"><x-lk.icon name="phone" /><span>{{ translate('call_us') }}<bdi dir="ltr">{{ $supportTelephone }}</bdi></span></a>
        @if ($businessMode == 'multi')
            @if(getWebConfig(name: 'seller_registration'))
                <a href="{{route('vendor.auth.registration.index')}}"><x-lk.icon name="store" /><span>{{ translate('become_a_vendor')}}</span></a>
                <a href="{{route('vendor.auth.login')}}"><x-lk.icon name="key" /><span>{{ translate('vendor_login')}}</span></a>
            @endif
        @endif
    </div>
</x-lk.window>
