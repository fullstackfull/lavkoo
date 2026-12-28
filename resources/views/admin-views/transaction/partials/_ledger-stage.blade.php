{{-- The open book of the platform: on one page what came in, way by way, on the other what went back, and over both what is left of it. --}}
@php
    $ways = ['cash_payment' => [translate('cash_payments'), 'var(--p-sand)'], 'digital_payment' => [translate('digital_payments'), 'var(--p-em)'], 'wallet_payment' => [translate('wallet'), 'var(--p-fall)'], 'offline_payment' => [translate('offline_payments'), 'var(--p-info)']];
@endphp
<section class="k-pane k-night k-stage k-open-book">
    @foreach ($payment_blocks as $block)
        @php
            $statistics = $block['statistics'];
            $most = max(0.01, (float) $statistics['return_amount'], ...array_map(static fn (string $way): float => (float) $statistics[$way], array_keys($ways)));
            $shares = array_map(static fn ($figure): float => is_numeric($figure) ? round($figure / $most * 100, 2) : 0.0, $statistics);
            $back = $shares['return_amount'];
        @endphp
        <div class="k-open-book__one" {{ $money->marks($block) }}>
            <div class="k-lead">
                <h2 class="k-lead__name">{{ translate('completed_payments') }}</h2>
                <b class="k-lead__value" data-k-count="{{ $block['statistics']['total_payment'] }}">{{ orderMoney(order: $block, amount: $block['statistics']['total_payment']) }}</b>
            </div>
            <div class="k-open-book__book">
                <div class="k-open-book__page">
                    <h3>{{ translate('what_came_in') }}</h3>
                    <dl>
                        @foreach ($ways as $way => [$words, $colour])
                            <div style="--k-share: {{ $shares[$way] }}; --p-key: {{ $colour }}"><dt>{{ $words }}</dt><dd dir="ltr">{{ orderMoney(order: $block, amount: $block['statistics'][$way]) }}</dd></div>
                        @endforeach
                    </dl>
                </div>
                <div class="k-open-book__page is-out">
                    <h3>{{ translate('what_went_back') }}</h3>
                    <dl><div style="--k-share: {{ $back }}; --p-key: var(--p-fall)"><dt>{{ translate('Returned_Amount') }}</dt><dd dir="ltr">{{ orderMoney(order: $block, amount: $block['statistics']['return_amount']) }}</dd></div></dl>
                </div>
            </div>
        </div>
    @endforeach
</section>
