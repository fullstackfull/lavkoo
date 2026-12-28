{{--
    Search index: how many of the products can a customer find? The index is a drawer of cards, one card for every hundredth part of the catalogue:
    a card that stands is found, one that leans still says the old name, a gap is a product nobody finds by searching.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;
    use App\Services\Monitoring\Support\Clock;

    $metrics = $panel['metrics'] ?? [];
    $locales = $panel['locales'] ?? [];
    $rebuild = $panel['rebuild'] ?? null;
    $task = $panel['task'] ?? null;
    $read = fn (string $name): ?int => ($metrics[$name] ?? null)?->isOk() ? (int) $metrics[$name]->value : null;
    $catalogue = $read('catalogue_products');
    $found = $read('indexed_products') ?? 0;
    $part = fn (?int $count): int => $count && $catalogue ? max(1, (int) floor($count / $catalogue * 100)) : 0;
    $standing = min(100, $part($found));
    $leaning = min($standing, $part($read('stale')));
    $moment = fn (?string $at): ?string => $at === null ? null : dateForItsReaders(date: Clock::display($at), format: 'j M Y, H:i');
    $most = max(1, (int) collect($locales)->max('rows'));
@endphp

@if (!($panel['available'] ?? false))
    <x-mon.missing state="not_configured" :title="translate('the_search_index_is_not_installed')" note="The table product_search_index does not exist." remedy="php artisan migrate" />
@else
    <section class="k-index k-pane k-night k-stage" aria-labelledby="k-index-title">
        <header>
            <h2 id="k-index-title"><x-k.icon name="search" :size="26" /><span>{{ $catalogue ? strtr(translate('the_search_finds_:found_of_:all_products'), [':found' => InWords::figure(value: $found), ':all' => InWords::figure(value: $catalogue)]) : translate('there_is_no_product_to_find_yet') }}</span></h2>
            @if (($metrics['coverage'] ?? null)?->isOk())<b>{{ InWords::share(percent: $metrics['coverage']->value) }}</b>@endif
        </header>
        <div class="k-index__drawer" aria-hidden="true">
            <div>@for ($card = 1; $card <= 100; $card++)<i class="{{ $card <= $standing - $leaning ? 'is-found' : ($card <= $standing ? 'is-old' : '') }}"></i>@endfor</div>
            <span></span>
        </div>
        <ul>
            <li class="is-found"><b class="k-num">{{ InWords::figure(value: max(0, $found - ($read('stale') ?? 0))) }}</b><span>{{ translate('found_under_their_name_of_today') }}</span></li>
            <li class="is-old"><b class="k-num">{{ InWords::reads(metric: $metrics['stale'] ?? null) }}</b><span>{{ translate('changed_since_and_found_under_the_old_name') }}</span></li>
            <li><b class="k-num">{{ InWords::reads(metric: $metrics['missing'] ?? null) }}</b><span>{{ translate('nobody_finds_them_by_searching') }}</span></li>
        </ul>
        @if (($read('empty_names') ?? 0) > 0)<p>{{ strtr(translate('cards_without_a_name_:count'), [':count' => InWords::figure(value: $read('empty_names'))]) }}</p>@endif
    </section>

    <div class="k-anew">
        <section aria-labelledby="k-anew-title">
            <h2 class="k-title" id="k-anew-title">{{ translate('write_the_whole_index_anew') }}</h2>
            <p class="k-mr-lead">{{ translate('products_that_came_in_a_file_are_often_not_in_the_index_until_it_is_written_anew') }}</p>
            @if ($permissions->canEditSettings())
                <form action="{{ route('admin.monitoring.search.rebuild') }}" method="POST">
                    @csrf
                    <button type="submit" class="k-btn k-btn--primary"><x-k.icon name="refresh" :size="16" />{{ translate('rebuild_the_index') }}</button>
                </form>
                <p class="k-anew__note">{{ translate('it_goes_into_the_line_of_work_and_the_search_goes_on_meanwhile') }}</p>
            @endif
            <x-mon.server-says :remedy="$panel['command']" />
        </section>
        <x-k.story>
            @if ($rebuild)
                <x-k.moment icon="check" :name="translate('last_written_anew')" :when="$moment($rebuild['finished_at'] ?? null)">
                    @isset($rebuild['indexed']){{ countOf(of: 'product', count: (int) $rebuild['indexed']) }}@endisset
                    @isset($rebuild['duration_seconds']) {{ strtr(translate('in_:time'), [':time' => InWords::lasting(seconds: (int) $rebuild['duration_seconds'])]) }}@endisset
                    @if (!empty($rebuild['requested_by'])) {{ translate('asked_for_by') }} <bdi>{{ $rebuild['requested_by'] }}</bdi>@endif
                </x-k.moment>
            @endif
            @if ($task)
                <x-k.moment icon="clock" :name="translate('by_itself_every_week')" :when="$moment($task['started_at'])">{{ match ($task['status']) { 'success' => translate('went_well'), 'failed' => translate('ended_with_an_error'), 'running' => translate('running_now'), 'skipped' => translate('was_not_needed'), default => $task['status'] } }}</x-k.moment>
                @if ($task['expected_next_at'])<x-k.moment icon="calendar" :name="translate('next_run')" :when="$moment($task['expected_next_at'])" />@endif
            @else
                <x-k.moment icon="clock" :name="translate('by_itself_every_week')">{{ translate('never_seen_so_far_the_plan_may_stand_still') }} <a href="{{ route('admin.monitoring.section', ['section' => 'scheduler']) }}">{{ translate('scheduler') }}</a></x-k.moment>
            @endif
            @if (($metrics['newest_write'] ?? null)?->isOk())<x-k.moment icon="edit" :name="translate('the_newest_card')" :when="dateForItsReaders(date: (string) $metrics['newest_write']->value, format: 'j M Y, H:i')" />@endif
        </x-k.story>
    </div>

    @if (!empty($locales))
        <section aria-labelledby="k-index-languages">
            <h2 class="k-title" id="k-index-languages">{{ translate('in_which_languages_it_can_be_searched') }}</h2>
            <ul class="k-mr-bars">
                @foreach ($locales as $row)
                    <li><span>{{ $row['locale'] === 'default' ? translate('as_the_product_was_written') : languageNameForItsReaders(code: $row['locale'], name: getLanguageName(key: $row['locale'])) }}</span><i style="--k-share: {{ round($row['rows'] / $most * 100, 1) }}%" aria-hidden="true"></i><b>{{ countOf(of: 'product', count: $row['rows']) }}</b></li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="k-mr-folds">
        <x-mon.fold :title="translate('the_index_in_figures')" :lead="translate('a_product_has_one_card_for_every_language_so_there_are_more_cards_than_products')"><x-mon.readings :metrics="$metrics" /></x-mon.fold>
    </div>
@endif
