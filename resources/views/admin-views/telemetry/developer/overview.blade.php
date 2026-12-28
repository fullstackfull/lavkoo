@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- Every client comes into the shop by a door of its own. The taller the arch, the more there is behind it. --}}
@php($most = max(1, ...array_values($data['summary']['by_audience'])))
<section class="k-pane k-night k-doors">
    <header>
        <h2>{{ translate('the_doors_of_the_shop') }}</h2>
        <p class="k-apart">
            <span>{{ translate('endpoints') }}: <b class="k-num">{{ number_format($data['summary']['api']) }}</b></span>
            <span>{{ translate('only_with_a_key') }}: <b class="k-num">{{ number_format($data['summary']['authenticated']) }}</b></span>
            <span>{{ translate('open_to_everybody') }}: <b class="k-num">{{ number_format($data['summary']['public']) }}</b></span>
            @if ($data['summary']['deprecated'] > 0)<span>{{ translate('going_away') }}: <b class="k-num">{{ $data['summary']['deprecated'] }}</b></span>@endif
        </p>
    </header>
    <ul>
        @foreach ($data['summary']['by_audience'] as $audience => $count)
            <li><a href="{{ route('admin.developer.section', ['section' => 'explorer', 'audience' => $audience]) }}">
                <span class="k-doors__arch" style="--k-tall: {{ round(sqrt($count / $most), 3) }}"><b class="k-num">{{ $count }}</b></span>
                <span>{{ Words::ofCaller(audience: $audience) }}</span>
            </a></li>
        @endforeach
    </ul>
</section>

<div class="k-manual__pair">
    <section class="k-pane k-page">
        <h2>{{ translate('how_the_api_is_doing') }}</h2>
        @if ($data['health']['measured'])
            <x-k.figures :rows="[
                ['label' => translate('calls_in_a_day'), 'value' => number_format($data['health']['requests'])],
                ['label' => translate('failed'), 'value' => $data['health']['error_rate'] . '%'],
                ['label' => translate('95_of_100_answers_come_within'), 'value' => $data['health']['p95'] !== null ? number_format($data['health']['p95']) . ' ms' : '—'],
                ['label' => translate('99_of_100_answers_come_within'), 'value' => $data['health']['p99'] !== null ? number_format($data['health']['p99']) . ' ms' : '—'],
            ]" />
            <a class="k-page__on" href="{{ route('admin.developer.section', ['section' => 'health']) }}">{{ translate('which_are_called_most') }}</a>
        @else
            <p>{{ translate('no_call_has_been_counted_so_nothing_is_said_about_it') }}</p>
        @endif
    </section>
    <section class="k-pane k-page">
        <h2>{{ translate('how_complete_this_manual_is') }}</h2>
        @include('admin-views.telemetry.developer._complete', ['score' => $data['quality']])
        <a class="k-page__on" href="{{ route('admin.developer.section', ['section' => 'quality']) }}">{{ translate('what_is_missing') }}</a>
    </section>
</div>

<div class="k-manual__pair">
    <section class="k-pane k-page">
        <h2>{{ translate('what_changed_last') }}</h2>
        @forelse ($data['recent_changes'] as $change)
            @include('admin-views.telemetry.developer._change', ['change' => $change])
        @empty
            <p>{{ translate('changes_are_found_by_comparing_two_pictures_of_the_api_take_one_now_and_the_next_has_something_to_be_compared_with') }}</p>
        @endforelse
    </section>
    <section class="k-pane k-page">
        <h2>{{ translate('take_a_picture_of_the_api') }}</h2>
        @if ($data['latest_snapshot'])
            <p>{{ translate('the_last_one') }}: <b dir="auto">{{ $data['latest_snapshot']->label }}</b>، {{ \Carbon\Carbon::parse($data['latest_snapshot']->captured_at)->diffForHumans() }}، {{ translate('endpoints') }}: <b class="k-num">{{ number_format($data['latest_snapshot']->endpoint_count) }}</b></p>
        @else
            <p>{{ translate('no_picture_has_been_taken_yet') }}</p>
        @endif
        <form action="{{ route('admin.developer.snapshot') }}" method="POST" class="k-take">
            @csrf
            <x-k.field :label="translate('name_of_this_release')" for="snapshot-label">
                <input type="text" name="label" id="snapshot-label" class="form-control" maxlength="96" dir="auto">
            </x-k.field>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('take_it') }}</button>
        </form>
    </section>
</div>
