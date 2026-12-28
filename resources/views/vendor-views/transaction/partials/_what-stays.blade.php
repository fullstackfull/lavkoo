{{-- From what the customers paid down to what stays with the shop: each part hangs where the one before it ended, once for each currency. --}}
@php
    use App\Services\Reports\HowASumCameToBe;

    $words = [
        'paid' => translate('your_customers_paid'), 'made_up' => translate('the_platform_added_for_its_own_discounts'), 'commission' => translate('commission_of_the_platform'),
        'delivery' => translate('delivery_by_the_platform'), 'riders' => translate('pay_of_your_riders'),
    ];
@endphp
<section class="k-stays">
    @foreach ($kept['blocks'] as $block)
        @php
            $sums = $block['sums'];
            $parts = ['paid' => ['amount' => $sums['paid']], ...($sums['made_up'] ? ['made_up' => ['amount' => $sums['made_up']]] : [])];
            foreach (['commission', 'delivery', 'riders'] as $taken) {
                $parts[$taken] = ['amount' => $sums[$taken], 'isTakenAway' => true];
            }
            $drawn = HowASumCameToBe::drawn(parts: $parts);
        @endphp
        <div class="k-stays__one" {{ $money->marks($block) }}>
            <dl>
                @foreach ($parts as $name => $part)
                    @php($bar = $drawn['parts'][$name])
                    <div @class(['is-away' => $part['isTakenAway'] ?? false, 'is-nothing' => $bar['isNothing']]) style="--k-from: {{ $bar['from'] }}; --k-tall: {{ $bar['tall'] }}; --k-until: {{ $bar['until'] }}; --k-turn: {{ $loop->index }}">
                        <dt>{{ $words[$name] }}</dt><dd>{{ orderMoney(order: $block, amount: $part['amount']) }}</dd><i aria-hidden="true"></i>
                    </div>
                @endforeach
                <div @class(['is-sum', 'is-below' => $drawn['sum']['isBelow']]) style="--k-from: {{ $drawn['sum']['from'] }}; --k-tall: {{ $drawn['sum']['tall'] }}; --k-turn: {{ count($parts) }}">
                    <dt>{{ translate('what_stays_with_you') }}</dt>
                    <dd data-k-count="{{ $sums['stays'] }}">{{ orderMoney(order: $block, amount: $sums['stays']) }}</dd>
                    <i aria-hidden="true"></i>
                </div>
            </dl>
            <p class="k-stays__foot">
                <span>{{ translate('settled_orders') }}: <b class="k-num">{{ number_format($block['settled']) }}</b></span>
                <span>{{ translate('vat_tax_in_what_was_paid') }}: <b>{{ orderMoney(order: $block, amount: $sums['tax']) }}</b></span>
            </p>
        </div>
    @endforeach
</section>
