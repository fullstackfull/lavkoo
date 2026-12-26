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
    <div class="card mb-3" id="theme-storefronts">
        <div class="card-header"><h5 class="mb-0">{{ translate('the_design_each_storefront_shows') }}</h5></div>
        <div class="card-body p-0">
            <div class="k-table-wrap">
                <table class="k-table">
                    <thead>
                        <tr>
                            <th>{{ translate('theme_storefront') }}</th>
                            <th>{{ translate('design') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($served as $storefront)
                        <tr data-served-storefront="{{ $storefront['country'] }}">
                            <td class="fw-bold"><span dir="ltr">{{ $storefront['label'] }}</span></td>
                            <td>
                                @if ($storefront['theme'])
                                    {{ translate($storefront['inherited'] ? 'the_design_of_the_default_storefront' : 'its_own_design') }}
                                    @if (!$storefront['inherited'] && $mayPublish && $themes->mayReturnToTheShared(theme: $storefront['theme']) && $permissions->mayWorkOnTheThemeOf($storefront['theme']))
                                        <form class="d-inline-block ms-2" action="{{ route('admin.theme.return-to-shared') }}" method="post"
                                              onsubmit="return confirm(@js(translate('this_market_will_wear_the_shared_theme_and_keep_its_own_for_later') . '?'))">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $storefront['theme']->id }}">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">{{ translate('return_to_the_shared_theme') }}</button>
                                        </form>
                                    @endif
                                @else
                                    <span class="text-muted">{{ translate('no_theme_the_built_in_pages_are_shown') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
