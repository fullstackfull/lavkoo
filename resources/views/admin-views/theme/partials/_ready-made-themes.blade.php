@use('App\Services\Theme\Starters\StarterContent')
@use('App\Services\Theme\Studio\ThemeStudioWords')
@php
    $starterWords = ThemeStudioWords::describing($starters);
    $wordsOfStarters = StarterContent::isArabic(getDefaultLanguage()) ? 'ar' : 'en';
@endphp
<div class="row g-3">
    @foreach($starters as $starter => $about)
        <div class="col-sm-6 col-xl-4">
            <div class="border rounded h-100 d-flex flex-column overflow-hidden" data-starter="{{ $starter }}">
                <img src="{{ dynamicAsset(path: 'public/assets/lavkoo/starters/' . $starter . '.webp') }}" alt="" width="640" height="480" loading="lazy" decoding="async" style="width:100%;height:auto;border-block-end:1px solid rgb(5 53 34 / .12)">
                <div class="p-3 d-flex flex-column gap-2 flex-grow-1">
                    <strong dir="ltr" class="text-start">{{ $about['name'] }}</strong>
                    <span class="text-muted small flex-grow-1">{{ $starterWords[$about['hint']] }}</span>
                    <span class="text-muted small">{{ translate('Home') }}@foreach($about['pages'] as $title) · {{ $title[$wordsOfStarters] }}@endforeach</span>
                    <form action="{{ route('admin.theme.import-preset') }}" method="post">
                        @csrf
                        <input type="hidden" name="preset" value="{{ $starter }}">
                        <button type="submit" class="btn btn-sm btn-outline-primary">
                            {{ isset($installedStarters[$starter]) ? translate('open_the_one_you_have') : translate('start_from_this_theme') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
</div>
