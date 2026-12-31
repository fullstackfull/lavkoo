{{-- The words themselves, as large as they were asked for; what the shop had no answer to stands in rose with a dotted line under it, because each of those is somebody who wanted something it does not sell, or
     does not call by the name they do. --}}
@php
    $unanswered = collect($data['no_results']['rows'] ?? [])->sortByDesc('events')->values();
    $without = $unanswered->pluck('events', 'key');
    $words = collect($data['terms']['rows'] ?? [])->map(static fn (array $row): array => ['word' => (string) $row['key'], 'times' => $row['events']])
        ->concat($unanswered->whereNotIn('key', collect($data['terms']['rows'] ?? [])->pluck('key'))->map(static fn (array $row): array => ['word' => (string) $row['key'], 'times' => $row['events']]))
        ->sortByDesc('times')->take(34)->values();
    [$most, $least] = [max(1, (int) $words->max('times')), (int) $words->min('times')];
    $searches = max(1, (int) $words->sum('times'));
    $spread = $words->sortBy(static fn (array $one): string => md5($one['word']));
@endphp
<section class="k-pane k-words" aria-label="{{ translate('what_customers_searched_for') }}">
    @if ($words->isEmpty())
        @include('admin-views.analytics.sections._empty', ['state' => $data['terms']['state'] ?? 'no_traffic'])
    @else
        <header class="k-words__head">
            @if ($unanswered->isNotEmpty())
                <p>{{ translate('asked_for_most_and_not_found') }}<strong><bdi>{{ $unanswered[0]['key'] }}</bdi></strong></p>
                <p>{{ translate('searches_that_found_nothing') }}<b class="k-num">{{ number_format($unanswered->sum('events')) }}</b></p>
            @else
                <p>{{ translate('no_customer_searched_for_a_term_the_catalogue_could_not_answer_in_this_period') }}<strong class="is-good">{{ translate('every_search_found_something') }}</strong></p>
            @endif
        </header>
        <ul class="k-words__sky">
            @foreach ($spread as $one)
                <li @class(['is-unanswered' => isset($without[$one['word']])]) style="--k-big: {{ round(sqrt(($one['times'] - $least) / max(1, $most - $least)), 3) }}" tabindex="0"
                    data-k-tip="{{ $one['word'] }}" data-k-tip-note="{{ translate('searches') }}: {{ number_format($one['times']) }}@isset($without[$one['word']]){{ "\n" }}{{ translate('found_nothing') }}: {{ number_format($without[$one['word']]) }}@endisset"><bdi>{{ $one['word'] }}</bdi></li>
            @endforeach
        </ul>
        @if ($unanswered->isNotEmpty())<p class="k-legend"><span class="k-words__key">{{ translate('found_nothing') }}</span></p>@endif
    @endif
</section>
@if ($words->isNotEmpty())
<div class="k-visits__two is-even">
    @if ($unanswered->isNotEmpty() || ($data['no_results']['state'] ?? 'ok') !== 'ok' && $data['no_results']['state'] !== 'no_traffic')
        @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['no_results'], 'title' => translate('searches_that_found_nothing'), 'label' => translate('term'), 'dimension' => 'search_no_results', 'counts' => 'events', 'counted' => translate('searches'), 'showVisitors' => true, 'showEngagement' => false, 'showOrders' => false, 'showRevenue' => false, 'foot' => translate('each_of_these_is_a_customer_who_wanted_something_this_shop_does_not_sell_or_does_not_name_the_way_they_do')])
    @else
        <section class="k-pane"><x-k.empty icon="check-circle" :title="translate('every_search_found_something')" :text="translate('no_customer_searched_for_a_term_the_catalogue_could_not_answer_in_this_period')" /></section>
    @endif
    @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['terms'], 'title' => translate('what_customers_searched_for'), 'label' => translate('term'), 'dimension' => 'search_term', 'counts' => 'events', 'counted' => translate('searches'), 'showVisitors' => true, 'showEngagement' => false, 'showOrders' => false, 'showRevenue' => false])
</div>
@endif
@if ($data['words'] ?? null)
<form action="{{ route('admin.analytics.search-words') }}" method="post" class="k-pane k-sheet">
    @csrf
    @if ($data['words']['unanswered'] !== [])
        <fieldset>
            <legend>{{ translate('what_did_they_mean') }}</legend>
            @foreach ($data['words']['unanswered'] as $place => $word)
                <x-k.line :label="$word" :for="'same-' . $place" kind="middle">
                    <input type="hidden" name="same[{{ $place }}][word]" value="{{ $word }}">
                    <input type="text" class="k-input" id="same-{{ $place }}" name="same[{{ $place }}][as]" value="{{ old("same.$place.as") }}" maxlength="191" placeholder="{{ translate('the_word_this_shop_uses_for_it') }}">
                </x-k.line>
            @endforeach
        </fieldset>
    @endif
    <fieldset>
        <legend>{{ translate('how_the_search_understands_words') }}</legend>
        <x-k.field :label="translate('words_that_mean_the_same')" name="equal_words" :hint="translate('one_line_for_each_group_with_an_equals_sign_between_the_words')" :error="$errors->first('equal_words') ?: null">
            <textarea class="k-input" id="equal_words" name="equal_words" rows="4" dir="auto" maxlength="30000">{{ old('equal_words', $data['words']['equal_words']) }}</textarea>
        </x-k.field>
        <x-k.line :label="translate('forgive_one_wrong_letter')" for="forgives_a_letter" kind="switch" :hint="translate('only_where_the_word_as_it_was_typed_finds_nothing')">
            <input type="hidden" name="forgives_a_letter" value="0">
            <label class="switcher"><input type="checkbox" class="switcher_input" id="forgives_a_letter" name="forgives_a_letter" value="1" @checked(old('forgives_a_letter', $data['words']['forgives_a_letter']))><span class="switcher_control"></span></label>
        </x-k.line>
    </fieldset>
    <x-k.save><button class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
</form>
@endif
