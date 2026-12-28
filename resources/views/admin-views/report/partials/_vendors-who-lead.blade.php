{{-- The vendors who earned most in the currency that is open, each as long as its share of the first in the same money. --}}
<section class="k-leading">
    <header class="k-pane__head"><h2 class="k-title">{{ translate('who_earned_the_most') }}</h2></header>
    @foreach ($total_earning_blocks as $block)
        @php
            $leading = $rowsOf($block)->filter(static fn (array $row): bool => $row['vendor_id'] && $row['total_earning'] > 0);
            $mostOf = $leading->groupBy(static fn (array $row): string => $money::keyOf($row))->map(static fn ($rows): float => (float) $rows->max('total_earning'));
            $shareOf = static fn (array $row): float => $row['total_earning'] / $mostOf[$money::keyOf($row)];
            $leading = $leading->sortByDesc($shareOf)->take(9);
        @endphp
        <div {{ $money->marks($block) }}>
            @if ($leading->isNotEmpty())
                <ol class="k-bars">
                    @foreach ($leading as $leader)
                        @php($share = round($shareOf($leader), 4))
                        <li>
                            <span class="k-bars__name"><a href="{{ route('admin.vendors.view', ['id' => $leader['vendor_id']]) }}" dir="auto">{{ $leader['vendor_info'] }}</a></span>
                            <b class="k-bars__value" dir="ltr">{{ orderMoney(order: $leader, amount: $leader['total_earning']) }}</b>
                            <span class="k-bars__track" aria-hidden="true"><i style="--k-share: {{ $share }}"></i></span>
                        </li>
                    @endforeach
                </ol>
            @else
                <x-k.empty scene="star" :title="translate('nothing_was_earned_in_this_period')" />
            @endif
        </div>
    @endforeach
</section>
