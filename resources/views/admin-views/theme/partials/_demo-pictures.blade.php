@use('App\Services\Theme\ShopScreens')
@use('App\Services\Theme\Studio\ThemeStudioWords')
{{-- Where pictures that came with the theme are still shown: said before publishing, and nothing waits for it. --}}
@if ($shown !== [])
    @php
        $systemPages = ThemeStudioWords::pages();
        $byPage = collect($shown)->sortBy(static fn (array $finding): bool => $finding['page'] !== 'home')->groupBy('page');
    @endphp
    <div class="{{ $class }} k-demo" data-demo-pictures>
        <strong>{{ translate('demonstration_pictures_are_still_shown_in_these_places') }}</strong>
        <span>{{ translate('you_can_publish_now_and_it_is_better_to_put_your_own_pictures_first') }}</span>
        <ul>
            @foreach ($byPage as $slug => $places)
                <li title="{{ sideBySide($places->groupBy('label')->map(static fn ($alike, string $label): string => translate($label) . ' (' . $alike->sum('pictures') . ')')->all()) }}">
                    <span dir="auto">{{ $systemPages[$slug] ?? (ShopScreens::has(slug: $slug) ? translate(ShopScreens::titleOf(slug: $slug)) : ($places[0]['page_title'] ?? $slug)) }}</span>
                    <b class="k-num">{{ $places->sum('pictures') }}</b>
                </li>
            @endforeach
        </ul>
    </div>
@endif
