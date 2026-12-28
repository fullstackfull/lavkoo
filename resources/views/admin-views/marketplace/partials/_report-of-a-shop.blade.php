{{-- How one shop does: a bottle filled as far as its orders arrived, and on a ruler for each mark where it stands and where the lines are. $c: its card, $over: which marks lie over a line. --}}
@php
    $tier = $c['tier'] ?? 'new';
    $names = ['cancellation' => translate('cancelled'), 'return' => translate('returned'), 'refund' => translate('refunds'), 'rating' => translate('rating'), 'strikes' => translate('strikes')];
    $rulers = [
        'cancellation' => $c['cancellation_rate'] ?? 0,
        'return' => $c['return_rate'] ?? 0,
        'refund' => $c['refund_rate'] ?? 0,
    ];
    $strikes = $c['moderation_strikes'] ?? 0;
@endphp
<li class="k-shopreport is-{{ $tier }}">
    <svg class="k-shopreport__bottle" viewBox="0 0 44 64" aria-hidden="true" style="--k-full: {{ (float) ($c['fulfillment_rate'] ?? 0) }}">
        <rect class="is-cap" x="16" y="2" width="12" height="9" rx="2.5" />
        <rect class="is-neck" x="18" y="11" width="8" height="6" />
        <rect class="is-glass" x="4" y="17" width="36" height="44" rx="9" />
        <rect class="is-in" x="7" y="20" width="30" height="38" rx="6.5" />
    </svg>
    <div class="k-shopreport__who">
        <h2><bdi>{{ $shops[$seller->id]['name'] ?? '#' . $seller->id }}</bdi> <small class="k-num">#{{ $seller->id }}</small></h2>
        <p class="k-shopreport__tier"><b>{{ translate($tier) }}</b>
            <span>
                @if ($tier === 'new')
                    {{ translate('nothing_to_judge_yet') }}
                @elseif ($over)
                    {{ translate('over_the_line') }}: @foreach (array_intersect_key($names, $over) as $mark => $name)<em class="is-{{ $over[$mark] }}">{{ $name }}</em>@endforeach
                @else
                    {{ translate('every_mark_is_inside_its_line') }}
                @endif
            </span>
        </p>
        @if ($tier !== 'new')
            <p class="k-shopreport__arrived"><b class="k-num">{{ $pct($c['fulfillment_rate'] ?? 0) }}</b> {{ translate('of_the_orders_arrived') }} <span>{{ translate('orders') }} <b class="k-num">{{ $c['orders_total'] ?? 0 }}</b></span></p>
        @endif
    </div>
    @if ($tier !== 'new')
        <dl class="k-shopreport__marks">
            @foreach ($rulers as $mark => $rate)
                @php
                    $end = max($lines['at_risk'][$mark] * 1.6, $rate * 1.1, 0.01);
                @endphp
                <div class="{{ isset($over[$mark]) ? 'is-over-' . $over[$mark] : '' }}">
                    <dt>{{ $names[$mark] }}</dt>
                    <dd class="k-num">{{ $pct($rate) }}</dd>
                    <dd class="k-ruler" aria-hidden="true" style="--k-at: {{ round($rate / $end, 4) }}; --k-watch: {{ round($lines['watch'][$mark] / $end, 4) }}; --k-risk: {{ round($lines['at_risk'][$mark] / $end, 4) }}"><i></i></dd>
                </div>
            @endforeach
        </dl>
        <p class="k-shopreport__rest">
            <span class="{{ isset($over['rating']) ? 'is-over' : '' }}"><x-k.icon name="star" :size="17" /><b class="k-num">{{ ($c['avg_rating'] ?? null) !== null ? number_format($c['avg_rating'], 2) : '—' }}</b> <small class="k-num">({{ $c['review_count'] ?? 0 }})</small></span>
            @if ($strikes > 0)
                <span class="is-over"><i class="k-strikes" aria-hidden="true">@for ($one = 0; $one < min($strikes, 6); $one++)<u></u>@endfor</i>{{ translate('strikes') }} <b class="k-num">{{ $strikes }}</b></span>
            @else
                <span>{{ translate('no_strikes') }}</span>
            @endif
            <span>{{ translate('kyc') }}: {{ translate($c['kyc_status'] ?? 'unverified') }}</span>
        </p>
    @endif
</li>
