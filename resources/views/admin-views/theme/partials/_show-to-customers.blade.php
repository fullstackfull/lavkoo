{{-- Expects $theme. Where another theme of its storefront is the one customers see, publishing this one leaves that as it is unless this is ticked. --}}
@if($theme && !$theme->is_active && app(\App\Services\Theme\StorefrontThemeResolver::class)->otherThemesIn(app(\App\Services\Theme\StorefrontThemeResolver::class)->storefrontOf(theme: $theme))->contains('id', $theme->id))
    <label class="d-flex align-items-center gap-2">
        <input type="checkbox" name="activate" value="1"> {{ translate('show_this_theme_to_customers_instead_of_the_one_they_see_now') }}
    </label>
@endif
