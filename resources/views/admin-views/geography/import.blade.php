@extends('layouts.admin.app')

@section('title', translate('import_and_coverage'))

@section('content')
    @php
        $in = array_filter($world, static fn (array $one): bool => $one['released_at'] !== null);
        $lacking = array_filter($in, static fn (array $one): bool => $one['lacks'] !== []);
        $last = collect($in)->max('released_at');
        $sorted = collect($world)->sortByDesc(static fn (array $one): int => (in_array($one['code'], $near, true) ? 2 : 0) + ($one['released_at'] !== null ? 1 : 0))->values();
        $isBusy = $works->contains(static fn (object $work): bool => in_array($work->state, ['waiting', 'building', 'installing'], true));
    @endphp
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('import_and_coverage')" :subtitle="translate('import_and_coverage_subtitle')" />
        @include('admin-views.geography.partials._way', ['active' => 'import'])

        <section class="k-night k-world__stage">
            <div><b class="k-num">{{ number_format(array_sum(array_column($world, 'places'))) }}</b><span>{{ translate('places_in_the_directory') }}</span></div>
            <x-k.facts :items="[[translate('countries_brought_in'), number_format(count($in))], [translate('countries_that_lack_a_level'), number_format(count($lacking))], [translate('last_import'), $last ? dateForItsReaders(date: $last, format: 'j F Y') : translate('not_yet')]]" />
            @if ($mayImport)
                <div class="k-world__asks">
                    <form method="POST" action="{{ route('admin.geography.import.ask') }}" data-k-asks="{{ translate('bring_the_world_in_sure') }}">@csrf<input type="hidden" name="what" value="world"><x-k.button type="submit" variant="primary" icon="download">{{ translate('bring_the_world_in') }}</x-k.button></form>
                    <form method="POST" action="{{ route('admin.geography.import.ask') }}">@csrf<input type="hidden" name="what" value="missing"><x-k.button type="submit" icon="plus" data-k-tip="{{ translate('complete_what_is_missing_help') }}">{{ translate('complete_what_is_missing') }}</x-k.button></form>
                </div>
            @endif
        </section>

        @if ($works->isNotEmpty())
            <section class="k-world__part" @if ($isBusy) data-k-again="20" @endif>
                <h2 class="k-title">{{ translate('work_going_on_and_lately') }}</h2>
                @include('admin-views.geography.partials._works')
            </section>
        @endif

        @if ($mayImport)
            <section class="k-world__part">
                <h2 class="k-title">{{ translate('a_file_of_your_own') }}</h2>
                <p class="k-note">{{ translate('a_file_of_your_own_help') }}</p>
                @include('admin-views.geography.partials._upload')
            </section>
        @endif

        <section class="k-world__part">
            <h2 class="k-title">{{ translate('what_is_here_of_each_country') }}</h2>
            <p class="k-note">{{ translate('coverage_is_what_the_source_names') }}</p>
            @include('admin-views.geography.partials._countries', ['rows' => $sorted->filter(static fn (array $one): bool => in_array($one['code'], $near, true)), 'id' => 'world-near'])
            @php($others = $sorted->reject(static fn (array $one): bool => in_array($one['code'], $near, true)))
            @if ($others->isNotEmpty())
                <details class="k-world__deed"><summary>{{ translate('all_other_countries') }} <span class="k-num">{{ $others->count() }}</span></summary>
                    <input class="form-control k-world__sift" type="search" data-k-sift="#world-countries" aria-label="{{ translate('search_a_country') }}" placeholder="{{ translate('search_a_country') }}">
                    @include('admin-views.geography.partials._countries', ['rows' => $others, 'id' => 'world-countries'])
                </details>
            @endif
        </section>

        @include('admin-views.geography.partials._sources')
    </div>
@endsection
