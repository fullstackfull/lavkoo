{{--
    The storefront a new theme is made for (GCC F-01), shown only while themes are kept by storefront. It is chosen once, when the theme is created: the theme is
    activated, published and served for that storefront alone. Every storefront this employee may work on is offered, open or not, because a theme is prepared before
    its storefront opens, and the one whose themes are on the page is chosen to begin with.
--}}
@use('App\Services\Theme\StorefrontThemeResolver')
@use('App\Services\Theme\ThemeStorefrontSelection')
@if (app(StorefrontThemeResolver::class)->keepsThemesByStorefront())
    <div>
        <label class="form-label mb-1" for="theme-storefront">{{ translate('theme_storefront') }}</label>
        <select class="form-control form-control-sm" name="storefront_country" id="theme-storefront" title="{{ translate('the_storefront_a_theme_is_made_for_it_cannot_be_changed_after_the_theme_is_created') }}">
            @foreach (app(ThemeStorefrontSelection::class)->options() as $country => $label)
                <option value="{{ $country }}" @selected(old('storefront_country', $selectedStorefront) === $country)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
@endif
