@use('App\Services\Wallet\WalletRowMoney')
<div>
    <div class="lk-mail-body">
        <x-letter.opening icon="wallet" :image="$template->image_full_url['path'] ?? null">{{ $title ?? translate('transaction_successful') }}</x-letter.opening>
        <div class="view-mail-body">
            {!! $body !!}
        </div>
        <p><strong>{{ translate('note') }}:</strong> {{ match ($data['walletTransaction']->transaction_type ?? 'add_fund_by_admin') {
                'add_fund_by_admin' => translate('add_fund_by_admin'),
                'add_fund' => translate('add_fund'),
                default => translate('loyalty_point_to_wallet'),
            } }}</p>
        <div class="lk-mail-panel">
            <table class="lk-mail-rows">
                <tbody>
                <tr>
                    <th>{{ translate('transaction_Id') }}</th>
                    <td><span dir="ltr">{{$data['walletTransaction']->transaction_id ?? 'ebdaa18c'}}</span></td>
                </tr>
                <tr>
                    <th>{{ translate('transaction_date') }}</th>
                    <td><span dir="ltr">{{date('Y-m-d H:i',strtotime($data['walletTransaction']->created_at??now()))}}</span></td>
                </tr>
                <tr>
                    <th>{{ translate('credit') }}</th>
                    <td>{{ isset($data['walletTransaction']) ? webOrderMoney(order: WalletRowMoney::of($data['walletTransaction']), amount: $data['walletTransaction']->credit) :setCurrencySymbol(amount: usdToDefaultCurrency(amount: 5000), currencyCode: getCurrencyCode())}}</td>
                </tr>
                <tr>
                    <th>{{ translate('debit') }}</th>
                    <td>{{ isset($data['walletTransaction']) ? webOrderMoney(order: WalletRowMoney::of($data['walletTransaction']), amount: $data['walletTransaction']->debit) :setCurrencySymbol(amount: usdToDefaultCurrency(amount: 700), currencyCode: getCurrencyCode())}}</td>
                </tr>
                <tr>
                    <th>{{ translate('balance') }}</th>
                    <td>{{ isset($data['walletTransaction']) ? webWalletBalanceMoney(movement: $data['walletTransaction'], amount: $data['walletTransaction']->balance) :setCurrencySymbol(amount: usdToDefaultCurrency(amount: 1000), currencyCode: getCurrencyCode())}}</td>
                </tr>
                </tbody>
            </table>
        </div>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </div>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
