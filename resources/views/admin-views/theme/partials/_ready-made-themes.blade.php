@use('App\Services\Theme\Starters\StarterContent')
@use('App\Services\Theme\Studio\ThemeStudioWords')
@php
    $starterWords = ThemeStudioWords::describing($starters);
    $wordsOfStarters = StarterContent::isArabic(getDefaultLanguage()) ? 'ar' : 'en';
@endphp
<ul class="k-showcase">
    @foreach ($starters as $starter => $about)
        <li class="k-showpiece {{ isset($installedStarters[$starter]) ? 'is-owned' : '' }}" data-starter="{{ $starter }}">
            <img src="{{ dynamicAsset(path: 'public/assets/lavkoo/starters/' . $starter . '.webp') }}" alt="" width="640" height="480" loading="lazy" decoding="async">
            <div class="k-showpiece__said">
                <strong><bdi>{{ $about['name'] }}</bdi></strong>
                <p>{{ $starterWords[$about['hint']] }}</p>
                <small>{{ translate('pages') }}: {{ collect($about['pages'])->map(static fn (array $title): string => $title[$wordsOfStarters])->prepend(translate('Home'))->implode($wordsOfStarters === 'ar' ? '، ' : ', ') }}</small>
                <form action="{{ route('admin.theme.import-preset') }}" method="post">
                    @csrf
                    <input type="hidden" name="preset" value="{{ $starter }}">
                    <button type="submit" class="k-btn k-btn--secondary k-btn--sm">{{ isset($installedStarters[$starter]) ? translate('open_the_one_you_have') : translate('start_from_this_theme') }}</button>
                </form>
            </div>
        </li>
    @endforeach
</ul>
