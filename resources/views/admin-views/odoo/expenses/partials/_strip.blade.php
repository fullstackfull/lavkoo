{{-- What the costs are made of, as one strip: the five largest kinds and the rest, each as long as its share. Expects $parts (category => Money). --}}
@use('App\Enums\Expenses\ExpenseCategory')
@use('App\Services\OperationalCosts\Support\Money')
@php
    $parts = array_filter($parts, static fn (Money $cost): bool => $cost->isPositive());
    $whole = Money::sum($parts);
    $shown = array_slice($parts, 0, 5, true);
    $rest = Money::sum(array_slice($parts, 5, null, true));
    $share = static fn (Money $cost): string => $cost->times(100)->dividedBy($whole, 6)->toScale(1);
@endphp
@if ($parts !== [])
    <ul class="k-exp-strip">
        @foreach ($shown as $category => $cost)
            <li style="--k-share: {{ $share($cost) }}; --k-ink: var(--p-chart-{{ $loop->iteration }})"><i aria-hidden="true"></i><span>{{ ExpenseCategory::from($category)->label() }}</span><b class="k-num">{{ percentInFigures(figure: $share($cost)) }}</b></li>
        @endforeach
        @if ($rest->isPositive())<li style="--k-share: {{ $share($rest) }}; --k-ink: var(--p-quiet-2)"><i aria-hidden="true"></i><span>{{ translate('the_rest') }}</span><b class="k-num">{{ percentInFigures(figure: $share($rest)) }}</b></li>@endif
    </ul>
@endif
