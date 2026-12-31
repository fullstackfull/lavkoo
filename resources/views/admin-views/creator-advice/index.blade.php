@extends('layouts.admin.app')

@section('title', translate('advice_from_the_figures'))

@section('content')
    @php
        use Modules\AI\app\Services\CreatorAdvice\CreatorAdvice;
        $__words = session('advice_in_words');
    @endphp
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('advice_from_the_figures')" :subtitle="translate('it_only_suggests_and_nothing_changes_before_you_save_it_yourself')">
            @if ($profile)
                <x-slot:actions>
                    <form method="get" action="{{ route('admin.creator-advice.index') }}" class="k-advised__whose">
                        <label for="person">{{ translate('for_the_page_of') }}</label>
                        <select class="form-select" id="person" name="person" data-k-send-on-change>
                            @foreach ($people + [$profile->id => $card['name'] ?: $profile->slug] as $id => $name)<option value="{{ $id }}" @selected($id === $profile->id)>{{ $name }}</option>@endforeach
                        </select>
                        <noscript><button class="k-btn k-btn--secondary">{{ translate('show') }}</button></noscript>
                    </form>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        @if ($profile === null)
            <x-k.pane class="k-people__room"><x-k.empty icon="users" :title="translate('nobody_has_a_published_page_yet')" :text="translate('advice_begins_with_the_first_page')"><x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.profiles.index') }}">{{ translate('people_and_shops') }}</a></x-slot:action></x-k.empty></x-k.pane>
        @elseif ($findings === [])
            <x-k.pane class="k-people__room"><x-k.empty icon="check-circle" :title="translate('the_figures_suggest_nothing_now')" :text="translate('small_figures_say_nothing_so_come_back_when_more_orders_are_there')" /></x-k.pane>
        @else
            @if ($__words && $__words['profile'] === $profile->id)
                <div class="k-word k-advised__words" role="status"><x-k.icon name="sparkles" :size="18" /><div><p dir="auto">{{ $__words['text'] }}</p><small>{{ translate('written_by_the_writing_assistant_from_the_suggestions_below') }}</small></div></div>
            @endif
            @include('admin-views.profiles._advice')
            @if ($canBeWorded)
                <form method="post" action="{{ route('admin.creator-advice.words', $profile) }}" class="k-advised__ask">@csrf<button class="k-btn k-btn--ghost"><x-k.icon name="sparkles" :size="16" /> {{ translate('sum_it_up_in_a_few_sentences') }}</button></form>
            @endif
            <p class="k-people__how">{{ translate('days_of_orders_and_openings_that_were_counted') }}: <bdi>{{ CreatorAdvice::DAYS }}</bdi>. {{ translate('a_figure_that_is_too_small_suggests_nothing') }}</p>
        @endif
    </div>
@endsection
