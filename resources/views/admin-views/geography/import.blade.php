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
            <x-k.facts :items="[[translate('countries_brought_in'), number_format(count($in))], [translate('countries_that_lack_a_level'), number_format(count($lacking))], [translate('last_brought_in'), $last ? dateForItsReaders(date: $last, format: 'j F Y') : translate('not_yet')]]" />
            @if ($mayImport)
                <div class="k-world__asks">
                    <form method="POST" action="{{ route('admin.geography.import.ask') }}" data-k-asks="{{ translate('bring_the_world_in_sure') }}">@csrf<input type="hidden" name="what" value="world"><x-k.button type="submit" variant="primary" icon="download">{{ translate('bring_the_world_in') }}</x-k.button></form>
                    <form method="POST" action="{{ route('admin.geography.import.ask') }}">@csrf<input type="hidden" name="what" value="missing"><x-k.button type="submit" icon="plus" data-k-tip="{{ translate('complete_what_is_missing_help') }}">{{ translate('complete_what_is_missing') }}</x-k.button></form>
                </div>
            @endif
        </section>

        @if ($works->isNotEmpty())
            <section class="k-world__part" @if ($isBusy) data-k-again="20" @endif>
                <h2 class="k-title">{{ translate('what_was_asked_for') }}</h2>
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
            <header class="k-world__head"><h2 class="k-title">{{ translate('what_is_here_of_each_country') }}</h2>
                <input class="form-control" type="search" data-k-sift="#world-countries" aria-label="{{ translate('search_a_country') }}" placeholder="{{ translate('search_a_country') }}"></header>
            <p class="k-note">{{ translate('coverage_is_what_the_source_names') }}</p>
            <table class="k-table k-table--folds" id="world-countries">
                <thead><tr><th>{{ translate('country') }}</th><th>{{ translate('places') }}</th><th>{{ translate('by_level') }}</th><th>{{ translate('what_is_missing') }}</th><th>{{ translate('last_brought_in') }}</th></tr></thead>
                <tbody>
                    @foreach ($sorted as $one)
                        <tr data-k-words="{{ mb_strtolower($one['name'] . ' ' . $one['code']) }}">
                            <td data-label="{{ translate('country') }}"><a href="{{ route('admin.geography.import.country', $one['code']) }}"><x-k.flag :market="$one['code']" :size="20" /> <b>{{ $one['name'] }}</b></a></td>
                            <td data-label="{{ translate('places') }}" class="k-num">{{ number_format($one['places']) }}</td>
                            <td data-label="{{ translate('by_level') }}"><span class="k-world__levels">@foreach ($one['levels'] as $code => $many)<span>{{ translate('level_' . $code) }} <b class="k-num">{{ number_format($many) }}</b></span>@endforeach</span></td>
                            <td data-label="{{ translate('what_is_missing') }}">@if ($one['released_at'] === null)<x-k.badge>{{ translate('not_brought_in_yet') }}</x-k.badge>@elseif ($one['held'])<x-k.badge tone="warning">{{ translate('waits_for_you') }}</x-k.badge>@elseif ($one['lacks'] !== [])<x-k.badge tone="warning">@foreach ($one['lacks'] as $code){{ translate('level_' . $code) }}@unless ($loop->last), @endunless @endforeach</x-k.badge>@elseif ($one['is_old'])<x-k.badge>{{ translate('older_than_half_a_year') }}</x-k.badge>@endif</td>
                            <td data-label="{{ translate('last_brought_in') }}">{{ $one['released_at'] ? dateForItsReaders(date: $one['released_at'], format: 'j F Y') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        @include('admin-views.geography.partials._sources')
    </div>
@endsection
