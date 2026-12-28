{{--
    Where two books of the shop do not say the same: one line for every comparison, the ones that disagree first, with how often they do.
    Unfolded, a line says what to do and lists what was found. What agrees stands together at the end, what could not be compared says so.
    $disagreements: key, count, exact, loud, state, note, remedy, source, more (server notes), said (how much is at stake), money (the same in each currency, a list), columns, rows, truncated.
--}}
@php
    use App\Services\Monitoring\InWords;

    $found = collect($disagreements);
    $wrong = $found->filter(fn (array $one) => $one['state'] === 'ok' && $one['count'] > 0);
    $agreed = $found->filter(fn (array $one) => $one['state'] === 'ok' && !$one['count']);
    $closed = $found->filter(fn (array $one) => $one['state'] !== 'ok');
@endphp
<section class="k-books" aria-labelledby="k-books-title">
    <h2 class="k-title" id="k-books-title">{{ $wrong->isEmpty() ? translate($agreed->isEmpty() ? 'the_books_could_not_be_compared' : 'the_books_agree_with_each_other') : translate('where_the_books_do_not_agree') }}</h2>
    @if ($wrong->isNotEmpty())
        <ol class="k-cases">
            @foreach ($wrong as $one)
                <li class="k-case" id="found-{{ $one['key'] }}" data-loud="{{ $one['loud'] }}">
                    <details>
                        <summary>
                            <b class="k-books__count k-num">{{ InWords::figure(value: $one['count']) }}{{ $one['exact'] ? '' : '+' }}</b>
                            <span class="k-case__what"><b>{{ translate('disagrees_' . $one['key']) }}</b>@if ($one['said'])<small>{{ $one['said'] }}</small>@endif
                                @if (!empty($one['money']))<small class="k-books__money">{{ translate('money_in_them') }} @foreach ($one['money'] as $sum)<bdi class="k-num">{{ $sum }}</bdi>@endforeach</small>@endif</span>
                        </summary>
                        <div class="k-case__more">
                            <p class="k-books__advice">{{ translate('advice_' . $one['key']) }}</p>
                            <x-mon.table :columns="$one['columns']" :rows="$one['rows']" />
                            @if ($one['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
                            <x-mon.server-says :note="$one['note']" :remedy="$one['remedy']" :source="$one['source']" />
                        </div>
                    </details>
                </li>
            @endforeach
        </ol>
    @endif
    @if ($closed->isNotEmpty())
        <ul class="k-warns">
            @foreach ($closed as $one)<li data-loud="{{ $one['state'] === 'failed' ? 'warning' : 'info' }}"><b>{{ strtr(translate('could_not_be_compared_:what'), [':what' => translate('disagrees_' . $one['key'])]) }}</b><x-mon.server-says :note="$one['note']" :remedy="$one['remedy']" :source="$one['source']" /></li>@endforeach
        </ul>
    @endif
    @if ($agreed->isNotEmpty())
        <details class="k-books__well">
            <summary>{{ strtr(translate('compared_and_found_in_order_:count'), [':count' => $agreed->count()]) }}</summary>
            <ul>@foreach ($agreed as $one)<li><x-k.icon name="check" :size="16" />{{ translate('disagrees_' . $one['key']) }}</li>@endforeach</ul>
        </details>
    @endif
</section>
