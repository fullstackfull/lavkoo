@use('App\Services\Wallet\WalletRowMoney')
<div>
    <div class="text-center">
        <img width="100" class="mb-4" id="view-mail-icon"
             src="{{ $template->image_full_url['path'] ?? dynamicAsset(path: 'public/assets/back-end/img/email-template/add-fund-wallet.png')}}"
             alt="">
        <h3 class="mb-3 view-mail-title text-capitalize">
            {{$title ?? translate('transaction_successful')}}
        </h3>
    </div>

    <div class="view-mail-body">
        {!! $body !!}
    </div>
    <div class="text-center">
        <p><span class="text-primary">{{translate('note')}}:</span> {{ match ($data['walletTransaction']->transaction_type ?? 'add_fund_by_admin') {
                'add_fund_by_admin' => translate('add_fund_by_admin'),
                'add_fund' => translate('add_fund'),
                default => translate('loyalty_point_to_wallet'),
            } }}</p>
    </div>
    <div class="email-table p-2 bg-color-white-smoke table-responsive">
        <table class="table table-borderless align-middle mx-auto">
            <tbody>
            <tr>
                <th>{{ translate('transaction_Id') }}</th>
                <td class="word-break">{{$data['walletTransaction']->transaction_id ?? 'ebdaa18c'}}</td>
            </tr>
            <tr>
                <th>{{ translate('transaction_date') }}</th>
                <td class="word-break">{{date('Y-m-d H:i',strtotime($data['walletTransaction']->created_at??now()))}}</td>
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
    <hr>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
