@php
    $columns = [
        'inhouse_earning' => translate('in-house_earning'),
        'commission_earned' => translate('commission_earned'),
        'delivery_charge_earned' => translate('delivery_charge_earned'),
        'total_tax_collected' => translate('total_tax_collected'),
        'pending_amount' => translate('pending_amount'),
    ];
@endphp
{{-- One line for every currency: amounts of different currencies are never added to each other, so there is no line of totals. --}}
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
                    <tr>
                        <th scope="row">{{ $wallet['money']->currencyCode() ?? getCurrencyCode() }}</th>
                        @foreach ($columns as $figure => $label)
                            <td class="k-num" data-label="{{ $label }}">{{ $wallet['money']->written(amount: $wallet['figures'][$figure]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-k.pane>
