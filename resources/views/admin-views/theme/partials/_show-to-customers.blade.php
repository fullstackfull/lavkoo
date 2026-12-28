{{-- Expects $theme. Where another theme of its storefront is the one customers see, publishing this one leaves that as it is unless this is ticked. --}}
@if($theme && !$theme->is_active && app(\App\Services\Theme\StorefrontThemeResolver::class)->otherThemesIn(app(\App\Services\Theme\StorefrontThemeResolver::class)->storefrontOf(theme: $theme))->contains('id', $theme->id))
    <label class="k-agree">
        <input type="checkbox" class="k-tick" name="activate" value="1"> <span>{{ translate('show_this_theme_to_customers_instead_of_the_one_they_see_now') }}</span>
    </label>
@endif
