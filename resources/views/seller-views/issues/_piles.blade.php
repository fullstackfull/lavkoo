{{-- What needs a hand, one pile for each matter: the first on the stage with its things laid out one after the other, two beside each other under it, and what can wait folded. --}}
@php
    use App\Services\SellerCenter\Copy;

    $scenes = ['orders' => 'hourglass', 'shipping' => 'van', 'inventory' => 'bottle_empty', 'catalog' => 'shelf', 'pricing' => 'ticket', 'returns' => 'parcel_open', 'finance' => 'receipt', 'integrations' => 'rings_apart'];
    $first = $piles[0];
    $next = array_slice($piles, 1, 2);
    $later = array_slice($piles, 3);
    $slips = 3;
@endphp
<section class="k-pane k-night k-stage k-pile is-first" data-k-pile>
    <header>
        <x-k.scene :name="$scenes[$first['category']] ?? 'bell'" :height="118" />
        <b class="k-num">{{ number_format($first['count']) }}</b>
        <h2>{{ translate($first['title']) }}</h2>
        <p class="k-pile__state">
            <span>{{ translate($first['severity']) }}@if ($first['pressing'] && $first['pressing'] < $first['count']): <b class="k-num">{{ $first['pressing'] }}</b>@endif</span>
        </p>
        @if ($first['together']['href'])<a class="k-btn k-btn--primary" href="{{ $first['together']['href'] }}">{{ $first['together']['label'] }}</a>@endif
    </header>
    <div class="k-pile__table">
        <ol class="k-pile__deck" data-k-deck tabindex="0" aria-label="{{ translate($first['title']) }}">
            @foreach ($first['issues'] as $issue)@include('seller-views.issues._one', ['as' => 'label'])@endforeach
            @if ($first['count'] > $first['issues']->count())
                <li class="k-pile__one is-rest"><a href="{{ route('seller.issues.index', ['kind' => $first['title']]) }}"><b class="k-num">+{{ number_format($first['count'] - $first['issues']->count()) }}</b>{{ translate('show_all_of_them') }}</a></li>
            @endif
        </ol>
        @if ($first['issues']->count() > 1)
            <p class="k-pile__walk" data-k-walk="{{ $first['count'] }}" hidden>
                <button type="button" class="k-round" data-k-walks="-1" aria-label="{{ translate('previous') }}"><x-k.icon name="chevron-start" directional :size="17" /></button>
                <span class="k-num" data-k-walked aria-live="polite">1 / {{ $first['count'] }}</span>
                <button type="button" class="k-round" data-k-walks="1" aria-label="{{ translate('next') }}"><x-k.icon name="chevron-end" directional :size="17" /></button>
            </p>
        @endif
    </div>
</section>

@if ($next)
    <div class="k-piles__next">
        @foreach ($next as $pile)
            <section class="k-pane k-pile is-next is-{{ $pile['severity'] }}" data-k-pile>
                <header>
                    <b class="k-num">{{ number_format($pile['count']) }}</b>
                    <div>
                        <h2>{{ translate($pile['title']) }}</h2>
                        <p class="k-pile__state"><span>{{ translate($pile['severity']) }}@if ($pile['pressing'] && $pile['pressing'] < $pile['count']): <b class="k-num">{{ $pile['pressing'] }}</b>@endif</span></p>
                    </div>
                    <x-k.scene :name="$scenes[$pile['category']] ?? 'bell'" :height="78" />
                </header>
                <ol>@foreach ($pile['issues'] as $issue)@include('seller-views.issues._one', ['as' => 'slip', 'most' => $slips])@endforeach</ol>
                @if ($pile['count'] > 1)
                    <footer>
                        @if ($pile['issues']->count() > $slips)<button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-more>{{ Copy::line('show_the_other_n', ['count' => $pile['issues']->count() - $slips]) }}</button>@endif
                        @if ($pile['together']['href'])<a class="k-btn k-btn--ghost k-btn--sm" href="{{ $pile['together']['href'] }}">{{ $pile['together']['label'] }}</a>@endif
                    </footer>
                @endif
            </section>
        @endforeach
    </div>
@endif

@if ($later)
    <section class="k-piles__later">
        <h2>{{ translate('when_these_are_done') }}</h2>
        @foreach ($later as $pile)
            <details class="k-pile is-later">
                <summary>
                    <x-k.icon :name="$icons[$pile['category']] ?? 'alert'" :size="20" />
                    <b>{{ translate($pile['title']) }}</b>
                    @if ($pile['count'] > 1)<span class="k-num">× {{ number_format($pile['count']) }}</span>@endif
                    <span class="k-pile__state">{{ translate($pile['severity']) }}</span>
                    <x-k.icon name="chevron-down" :size="17" class="k-pile__turn" />
                </summary>
                <ol>@foreach ($pile['issues'] as $issue)@include('seller-views.issues._one', ['as' => 'slip'])@endforeach</ol>
                @if ($pile['count'] > 1 && $pile['together']['href'])<footer><a class="k-btn k-btn--ghost k-btn--sm" href="{{ $pile['together']['href'] }}">{{ $pile['together']['label'] }}</a></footer>@endif
            </details>
        @endforeach
    </section>
@endif
