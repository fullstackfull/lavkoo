@extends('layouts.admin.app')

@section('title', translate('Theme_Management'))

@use('App\Models\ThemeVersion')
@use('App\Services\Storefront\ProductCountry')
@use('App\Services\Theme\PublishValidator')
@use('App\Services\Theme\StorefrontThemeResolver')
@use('App\Services\Theme\ThemeCopyToMarket')
@use('App\Services\Theme\ThemeScheduleClock')

@section('content')
    @php
        $storefrontThemes = app(StorefrontThemeResolver::class);
        $clock = app(ThemeScheduleClock::class);
        // F-02: with per-channel publishing a theme can have TWO live versions, the website's and the apps', and every one of them is listed. `firstWhere` showed one
        // and hid the other, which read as "this is what is live" while something else also was. With the switch off there is one.
        $publishesPerChannel = (bool) config('gcc.theme.publish_per_channel', false);
    @endphp
    <x-k.area name="studio" script />
    <div class="content container-fluid k-studio">
        <x-k.page-header :title="translate('design_of_the_store')">
            <x-slot:actions>
                <form action="{{ route('admin.theme.index') }}" method="get">
                    {{-- F-15: which storefront's themes this page is about. Rendered only where there is a choice to make, so a single-market installation sees the page it always saw. --}}
                    @if (!empty($storefrontChoices))
                        <select name="storefront" class="k-select k-studio__market" onchange="this.form.submit()"
                            aria-label="{{ translate('storefront') }}">
                            @foreach ($storefrontChoices as $storefrontCode => $storefrontLabel)
                                <option value="{{ $storefrontCode }}" @selected($storefrontCode === $selectedStorefront)>
                                    {{ $storefrontLabel }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </form>
                <a href="{{ route('admin.theme.settings.index') }}" class="k-btn k-btn--secondary"><x-k.icon name="sparkles" :size="16" /> {{ translate('logo_and_icon_of_the_store') }}</a>
                <a href="{{ route('admin.theme.builder.index') }}" class="k-btn k-btn--primary"><x-k.icon name="palette" :size="16" /> {{ translate('Open_Theme_Builder') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @forelse ($themes as $theme)
            @php
                $published = $theme->versions->firstWhere('status', 'published');
                $latestDraft = $theme->versions->where('status', 'draft')->sortByDesc('id')->first();
                $liveVersions = $publishesPerChannel
                    ? $theme->versions->where('status', 'published')->sortBy('published_channel')->values()
                    : collect(array_filter([$published]));
                $findings = $readiness[$theme->id] ?? ['blocking' => [], 'warnings' => []];
                $report = $compatibility[$theme->id] ?? null;
                $exportable = $published ?? $latestDraft;
            @endphp
            @include('admin-views.theme.partials._on-the-stage')
            @if ($latestDraft)
                @include('admin-views.theme.partials._before-publishing')
            @endif
        @empty
            <section class="k-pane k-night k-stage k-atelier k-atelier--bare">
                <x-k.empty scene="door" :title="translate('this_storefront_has_no_design_of_its_own_yet')">
                    <x-slot:action>
                        <form action="{{ route('admin.theme.store') }}" method="post">
                            @csrf
                            <input type="hidden" name="storefront" value="{{ $selectedStorefront }}">
                            <button type="submit" class="k-btn k-btn--primary k-btn--lg">{{ translate('start_the_design_of_this_storefront') }}</button>
                        </form>
                    </x-slot:action>
                </x-k.empty>
            </section>
        @endforelse

        @include('admin-views.theme.partials._storefronts-served')
        @include('admin-views.theme.partials._theme-choice')
        @include('admin-views.theme.partials._workshop')

        @if ($assetsReady)
            @include('admin-views.theme.partials._pictures')
        @endif
    </div>
@endsection
