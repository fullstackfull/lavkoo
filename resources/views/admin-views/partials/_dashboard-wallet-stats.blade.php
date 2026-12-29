@php
    $columns = [
        'inhouse_earning' => translate('in-house_earning'),
        'commission_earned' => translate('commission_earned'),
        'delivery_charge_earned' => translate('delivery_charge_earned'),
        'total_tax_collected' => translate('total_tax_collected'),
        'pending_amount' => translate('pending_amount'),
    ];
@endphp
{{-- One line for every currency: amounts of different currencies are never added to each other here, so there is no line of totals, and the bar under an amount
     is as long as its share of the largest amount of its own line. A wallet kept in one row since
     before its currencies were kept apart holds their sum already: its line names them all, says so once, and writes its figures without a sign. --}}
<x-k.pane class="k-accounts" :title="translate('Admin_Wallet')">
    <div class="k-accounts__frame" tabindex="0" role="group" aria-label="{{ translate('Admin_Wallet') }}">
        <table>
            <thead>
                <tr>
                    <th scope="col">{{ translate('currency') }}</th>
                    @foreach ($columns as $label)<th scope="col">{{ $label }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($data['platformWallets'] as $wallet)
                    @php
                        $isMixed = $wallet['money']->addsSeveralCurrencies();
                        $most = max(1e-9, ...array_map(fn (string $figure): float => (float) $wallet['figures'][$figure], array_keys($columns)));
                    @endphp
                    <tr @class(['is-mixed' => $isMixed])>
                        <th scope="row">
                            {{ collect($wallet['money']->currencyCodes())->sort()->implode(' + ') }}
                            @if ($isMixed)<small>{{ translate('several_currencies_added_together') }}</small>@endif
                        </th>
                        @foreach ($columns as $figure => $label)
                            <td @class(['k-num', 'is-waiting-for' => $figure === 'pending_amount']) data-label="{{ $label }}" style="--k-part:{{ round(max(0, $wallet['figures'][$figure]) / $most * 100, 1) }}">{{ $isMixed ? number_format($wallet['money']->figure(amount: $wallet['figures'][$figure]), $wallet['money']->decimals()) : $wallet['money']->written(amount: $wallet['figures'][$figure]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-k.pane>
