{{-- How long the orders of this stage have been standing in line: the oldest at the counter, a bag for each of them or for as many as the note says. Pressed, a group narrows the list to its days. --}}
@php
    $names = ['longer' => translate('longer_than_a_week'), 'week' => translate('from_3_to_7_days'), 'days' => translate('a_day_or_two'), 'today' => translate('since_today')];
    $most = max(array_column($waiting, 'count'));
    $each = collect([1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000])->first(fn (int $step): bool => $most / $step <= 16, 10000);
    $isAsked = fn (array $group): bool => request('date_type') === 'custom_date' && request('from') === $group['from'] && request('to') === $group['to'];
@endphp
<nav class="k-queue" aria-labelledby="k-queue-title">
    <header>
        <h2 class="k-title" id="k-queue-title">{{ translate('how_long_they_have_been_waiting') }}</h2>
        @if ($each > 1)<span class="k-note">{{ translate('every_bag_stands_for') }}: <span class="k-num">{{ number_format($each) }}</span></span>@endif
    </header>
    <ol>
        @foreach ($waiting as $name => $group)
            <li>
                <a class="k-queue__group k-queue__group--{{ $name }}" style="--k-many:{{ $group['count'] > 0 ? max(1, round($group['count'] / $each)) : 0 }}" @if ($isAsked($group)) aria-current="true" @endif
                   href="{{ $isAsked($group) ? $list($without('date_type', 'from', 'to')) : $list(['date_type' => 'custom_date', 'from' => $group['from'], 'to' => $group['to']] + $without('date_type', 'from', 'to')) }}">
                    <i aria-hidden="true"></i>
                    <b class="k-num">{{ number_format($group['count']) }}</b>
                    <span>{{ $names[$name] }}</span>
                </a>
            </li>
        @endforeach
    </ol>
</nav>
