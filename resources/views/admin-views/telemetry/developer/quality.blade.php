@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- A few gaps, each shared by hundreds of endpoints. One of them closes by itself: an answer that is seen is learned. --}}
<div class="k-manual__pair">
    <section class="k-pane k-page">
        <h2>{{ translate('how_complete_this_manual_is') }}</h2>
        @include('admin-views.telemetry.developer._complete', ['score' => $data['score']])
    </section>
    <section class="k-pane k-page">
        <h2>{{ translate('what_is_missing') }}</h2>
        <ul class="k-bars k-bars--gaps">
            @foreach ($data['by_reason'] as $reason => $count)
                <li><span class="k-bars__name">{{ Words::ofGap(reason: $reason) }}</span><b class="k-bars__value k-num">{{ number_format($count) }}</b><span class="k-bars__track"><i style="--k-share: {{ round($count / max(1, $data['api_endpoints']), 3) }}"></i></span></li>
            @endforeach
        </ul>
        <p>{{ translate('an_apidoc_mark_above_the_method_in_the_code_describes_it_and_says_what_it_takes') }}</p>
    </section>
</div>
<section class="k-pane k-page k-page--learned">
    <div>
        <h2>{{ translate('answers_are_learned_by_being_seen') }}</h2>
        <p>{{ translate('every_answer_that_works_teaches_the_manual_its_fields_and_their_kinds_never_what_stood_in_them') }}</p>
    </div>
    <x-k.figures :rows="[
        ['label' => translate('learned'), 'value' => number_format($data['observed']['with_success'])],
        ['label' => translate('seen_only_with_an_error'), 'value' => number_format(max(0, $data['observed']['endpoints'] - $data['observed']['with_success']))],
        ['label' => translate('waiting_for_their_first_call'), 'value' => number_format(max(0, $data['api_endpoints'] - $data['observed']['endpoints']))],
    ]" />
</section>
<section class="k-pane k-reference">
    <h2>{{ translate('endpoints_with_gaps') }} <span class="k-num">{{ number_format($data['total_flagged']) }}</span></h2>
    @if ($data['total_flagged'] > $data['table_limit'])
        <p class="k-reference__first">{{ translate('the_first_ones_shown') }}: <b class="k-num">{{ $data['table_limit'] }}</b></p>
    @endif
    <ul class="k-gappy">
        @foreach ($data['endpoints'] as $warning)
            <li>
                <a href="{{ route('admin.developer.endpoint', ['id' => $warning['id']]) }}"><code class="k-address" dir="ltr">{{ $warning['endpoint'] }}</code></a>
                <span>{{ Words::ofCaller(audience: $warning['audience']) }}</span>
                <small class="k-apart">@foreach ($warning['missing'] as $gap)<span>{{ Words::ofGap(reason: $gap) }}</span>@endforeach</small>
            </li>
        @endforeach
    </ul>
</section>
