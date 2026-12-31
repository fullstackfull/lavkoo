{{-- How much of the API the manual can explain, with the three things it is made of. --}}
<div class="k-complete" data-score="{{ $score['score'] }}">
    <p class="k-complete__score"><b class="k-num">{{ $score['score'] }}</b> <span>{{ Str::lcfirst(translate('of')) }} 100</span></p>
    <ul class="k-bars">
        @foreach ([[translate('described_by_somebody'), $score['documented_pct']], [translate('it_is_known_what_they_take'), $score['schema_pct']], [translate('it_is_known_who_calls_them'), $score['classified_pct']]] as [$label, $share])
            <li><span class="k-bars__name">{{ $label }}</span><b class="k-bars__value k-num">{{ percentInFigures(figure: $share) }}</b><span class="k-bars__track"><i style="--k-share: {{ $share / 100 }}"></i></span></li>
        @endforeach
    </ul>
</div>
