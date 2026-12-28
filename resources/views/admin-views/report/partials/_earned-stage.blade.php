{{-- What the platform earned, one part after the other: each begins where the one before it ended, and the last column is what stays. --}}
@php
    use App\Services\Reports\HowASumCameToBe;

    $parts = [
        'total_inhouse_earning' => ['in_House', false],
        'total_commission' => ['commission', false],
        'total_shipping_earn' => ['shipping', false],
        'total_tax' => ['VAT/TAX', false],
        'total_discount_given' => ['discount_Given', true],
        'total_refund_given' => ['refund_Given', true],
        'total_deliveryman_incentive' => ['deliveryman_incentive', true],
    ];
@endphp
<section class="k-pane k-night k-stage k-earned-stage" data-k-cut="top-end" data-k-stage-of-the-report>
    <a class="k-round k-round--lamp k-round--large k-cut__button" href="{{ route('admin.report.admin-earning-excel-export', ['date_type'=>$date_type, 'from'=>$from, 'to'=>$to]) }}" aria-label="{{ translate('export') }}" data-k-tip="{{ translate('export') }}"><x-k.icon name="download" :size="20" /></a>
    @foreach ($earning_statistics_blocks as $block)
        @php
            $earned = array_sum($block['statistics']['total_earning_statistics'] ?? []);
            $drawn = HowASumCameToBe::drawn(parts: array_map(static fn (string $part, array $told): array => ['amount' => $block['statistics'][$part] ?? 0, 'isTakenAway' => $told[1]], array_keys($parts), $parts));
        @endphp
        <div class="k-earned-stage__one" {{ $money->marks($block) }}>
            <div class="k-lead">
                <h2 class="k-lead__name">{{ translate('total_earnings') }}</h2>
                <b class="k-lead__value" data-k-earned data-k-count="{{ $earned }}">{{ orderMoney(order: $block, amount: $earned) }}</b>
                <span class="k-lead__facts">
                    <span>{{ translate('total_Shop') }}: <b class="k-num">{{ number_format($earning_data['total_stores']) }}</b></span>
                    <span>{{ translate('total_In_House_Products') }}: <b class="k-num">{{ number_format($earning_data['total_in_house_products']) }}</b></span>
                </span>
            </div>
            <ol @class(['k-cascade', 'is-empty' => !array_filter($drawn['parts'], static fn (array $line): bool => !$line['isNothing']), 'is-tight' => mb_strlen(orderMoney(order: $block, amount: $earned)) > 14]) style="--k-ground: {{ $drawn['ground'] }}" aria-label="{{ translate('how_it_came_to_this') }}">
                @foreach (array_keys($parts) as $index => $part)
                    @php($line = $drawn['parts'][$index])
                    <li @class(['k-cascade__part', 'is-away' => $parts[$part][1], 'is-nothing' => $line['isNothing']]) style="--k-from: {{ $line['from'] }}; --k-tall: {{ $line['tall'] }}; --k-until: {{ $line['until'] }}; --k-turn: {{ $index }}">
                        <span class="k-cascade__field" aria-hidden="true"><i></i></span>
                        <span class="k-cascade__name">{{ translate($parts[$part][0]) }}</span>
                        <b class="k-cascade__value"><span dir="ltr">@if ($parts[$part][1] && !$line['isNothing'])<span aria-hidden="true">−</span>@endif{{ orderMoney(order: $block, amount: $block['statistics'][$part] ?? 0) }}</span></b>
                    </li>
                @endforeach
                <li @class(['k-cascade__part is-sum', 'is-below' => $drawn['sum']['isBelow']]) style="--k-from: {{ $drawn['sum']['from'] }}; --k-tall: {{ $drawn['sum']['tall'] }}; --k-until: {{ $drawn['sum']['until'] }}; --k-turn: 7">
                    <span class="k-cascade__field" aria-hidden="true"><i></i></span>
                    <span class="k-cascade__name">{{ translate('what_stays') }}</span>
                    <b class="k-cascade__value"><span dir="ltr">{{ orderMoney(order: $block, amount: $earned) }}</span></b>
                </li>
            </ol>
        </div>
    @endforeach
</section>
