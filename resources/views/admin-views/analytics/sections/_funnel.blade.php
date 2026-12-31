{{-- From a visit to an order as a stair that goes down: how high a step stands is how many visits reached it, and what was lost on the way to it is hatched above it. A later
     step can stand higher than the one before (the cart is reached without opening a product), and then nothing was lost there. Two shares for each step, because they are two questions: of everyone who came,
     and of those who stood on the step before. --}}
@php
    $steps = $funnel['steps'] ?? [];
    $worst = collect($steps)->filter(static fn (array $step): bool => ($step['dropped'] ?? 0) > 0 && $step['step_conversion'] !== null)->sortByDesc('dropped')->first();
    $asked = ['section' => 'funnel', ...$window->asked()];
@endphp
<section @class(['k-pane k-stair', 'k-stair--small' => $compact ?? false, 'k-night k-stage' => !($compact ?? false)]) aria-label="{{ translate('from_a_visit_to_an_order') }}">
    @if (($funnel['state'] ?? '') !== 'ok')
        <header class="k-pane__head"><h2 class="k-title">{{ translate('from_a_visit_to_an_order') }}</h2></header>
        @include('admin-views.analytics.sections._empty', ['state' => $funnel['state'] ?? 'no_traffic'])
    @else
        <header class="k-stair__head">
            <h2 class="k-title">{{ $compact ?? false ? translate('from_a_visit_to_an_order') : translate('most_are_lost_before') }}</h2>
            @if ($worst)
                @if ($compact ?? false)<p class="k-note">{{ translate('most_are_lost_before') }}: {{ translate($worst['label']) }} ({{ number_format($worst['dropped']) }})</p>
                @else
                    <p class="k-stair__worst"><strong>{{ translate($worst['label']) }}</strong><span>{{ translate('lost_here') }}: <b class="k-num">{{ number_format($worst['dropped']) }}</b></span></p>
                @endif
            @endif
            @if ($compact ?? false)<a class="k-round k-round--small k-pane__more" href="{{ route('admin.analytics.section', $asked) }}" aria-label="{{ translate('funnel') }}"><x-k.icon name="arrow-out" :size="16" :directional="true" /></a>@endif
        </header>
        <ol class="k-stair__steps">
            @foreach ($steps as $step)
                @php($lost = $step['dropped'] ?? 0)
                <li @class(['k-stair__step', 'is-worst' => $worst && $worst['key'] === $step['key'], 'is-last' => $loop->last, 'is-thin' => $lost > 0 && $lost < .16 * $funnel['sessions']]) data-k-step="{{ $step['key'] }}" data-k-reached="{{ $step['sessions'] }}"
                    style="--k-tall: {{ min(100, $step['share_of_all']) }}; --k-lost: {{ round(100 * $lost / max(1, $funnel['sessions']), 2) }}; --k-turn: {{ $loop->index }}">
                    <span class="k-stair__field" aria-hidden="true"><i class="k-stair__lost"></i><i class="k-stair__stone"></i></span>
                    @if ($lost > 0)<span class="k-stair__gone">{{ translate('lost_here') }}: <b class="k-num">{{ number_format($lost) }}</b></span>@endif
                    <span class="k-stair__said">
                        <b class="k-num">{{ number_format($step['sessions']) }}</b>
                        <strong>{{ translate($step['label']) }}</strong>
                        <small>{{ translate('of_all_visits') }}: <bdi class="k-num">{{ percentInFigures(figure: $step['share_of_all']) }}</bdi></small>
                        @if ($step['step_conversion'] !== null)<small>{{ translate('of_the_previous_step') }}: <bdi class="k-num">{{ percentInFigures(figure: $step['step_conversion']) }}</bdi></small>@endif
                    </span>
                </li>
            @endforeach
        </ol>
    @endif
</section>
