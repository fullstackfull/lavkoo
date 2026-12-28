{{--
    The theme each storefront serves (GCC F-01), shown only while themes are kept by storefront. A storefront that has no theme of its own is shown with the default
    storefront's, which is what a visitor of that storefront is served; a storefront with nothing to show is served the built-in pages.
--}}
@use('App\Services\Theme\StorefrontThemeResolver')
@use('App\Services\Theme\ThemePermissionService')
@php
    $themes = app(StorefrontThemeResolver::class);
    $served = $themes->servedByStorefront();
    $permissions = app(ThemePermissionService::class);
    $mayPublish = $permissions->canPublish();
@endphp
@if ($served !== [])
    <div class="k-wears" role="region" id="theme-storefronts" aria-labelledby="k-wears-name">
        <h2 class="k-title" id="k-wears-name">{{ translate('the_design_each_storefront_shows') }}</h2>
        <table class="k-wears__list">
            <thead class="visually-hidden"><tr><th scope="col">{{ translate('theme_storefront') }}</th><th scope="col">{{ translate('design') }}</th></tr></thead>
            <tbody>
                @foreach ($served as $storefront)
                    <tr data-served-storefront="{{ $storefront['country'] }}" class="{{ $storefront['theme'] ? ($storefront['inherited'] ? 'is-shared' : 'is-own') : 'is-bare' }}">
                        <td><x-k.flag :market="$storefront['country']" /><span dir="auto">{{ $storefront['label'] }}</span></td>
                        <td>
                            <span><i class="k-wears__mark" aria-hidden="true"></i> {{ translate($storefront['theme'] ? ($storefront['inherited'] ? 'the_design_of_the_default_storefront' : 'its_own_design') : 'no_theme_the_built_in_pages_are_shown') }}</span>
                            @if ($storefront['theme'])
                                @if (!$storefront['inherited'] && $mayPublish && $themes->mayReturnToTheShared(theme: $storefront['theme']) && $permissions->mayWorkOnTheThemeOf($storefront['theme']))
                                    <form action="{{ route('admin.theme.return-to-shared') }}" method="post"
                                          onsubmit="return confirm(@js(asked(translate('this_market_will_wear_the_shared_theme_and_keep_its_own_for_later'))))">
                                        @csrf
                                        <input type="hidden" name="id" value="{{ $storefront['theme']->id }}">
                                        <button type="submit" class="k-btn k-btn--secondary k-btn--sm">{{ translate('return_to_the_shared_theme') }}</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
