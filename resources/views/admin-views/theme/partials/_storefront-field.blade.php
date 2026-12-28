{{--
    The storefront a new theme is made for (GCC F-01), shown only while themes are kept by storefront. It is chosen once, when the theme is created: the theme is
    activated, published and served for that storefront alone. Every storefront this employee may work on is offered, open or not, because a theme is prepared before
    its storefront opens, and the one whose themes are on the page is chosen to begin with.
--}}
@use('App\Services\Theme\StorefrontThemeResolver')
@use('App\Services\Theme\ThemeStorefrontSelection')
@if (app(StorefrontThemeResolver::class)->keepsThemesByStorefront())
    <x-k.field :label="translate('theme_storefront')" for="theme-storefront" :hint="translate('the_storefront_a_theme_is_made_for_it_cannot_be_changed_after_the_theme_is_created')">
        <select class="k-select" name="storefront_country" id="theme-storefront">
            @foreach (app(ThemeStorefrontSelection::class)->options() as $country => $label)
                <option value="{{ $country }}" @selected(old('storefront_country', $selectedStorefront) === $country)>{{ $label }}</option>
            @endforeach
        </select>
    </x-k.field>
@endif
