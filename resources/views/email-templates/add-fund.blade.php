<x-letter :title="translate('Add_Fund_Transaction_Status')">
    <div class="lk-mail-body">
        <x-letter.opening icon="wallet">{{ translate('Transaction_Successful') }}</x-letter.opening>
        <p>{{ translate('dear') }} {{ $data->user->f_name . ' ' . $data->user->l_name }}</p>
        <p>{{ translate('amount_successfully_credited to_your_wallet') }}</p>
        <p><strong>{{ translate('note') }}:</strong> {{ match ($data->transaction_type) {
            'add_fund_by_admin' => translate('add_fund_by_admin'),
            'add_fund' => translate('add_fund'),
            default => translate('loyalty_point_to_wallet'),
        } }}</p>
        <div class="lk-mail-panel">
            <table class="lk-mail-rows">
                <tbody>
                    <tr>
                        <th>{{ translate('transaction_Id') }}</th>
                        <td><span dir="ltr">{{ $data->transaction_id }}</span></td>
                    </tr>
                    <tr>
                        <th>{{ translate('transaction_date') }}</th>
                        <td><span dir="ltr">{{ $data->created_at }}</span></td>
                    </tr>
                    <tr>
                        <th>{{ translate('credit') }}</th>
                        <td>{{ webCurrencyConverter($data->credit) }}</td>
                    </tr>
                    <tr>
                        <th>{{ translate('debit') }}</th>
                        <td>{{ webCurrencyConverter($data->debit) }}</td>
                    </tr>
                    <tr>
                        <th>{{ translate('balance') }}</th>
                        <td>{{ webCurrencyConverter($data->balance) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="lk-mail-quiet">{{ translate('If you require any assistance or have feedback or suggestions about our site, you can email us at') }} <span dir="ltr">{{ getWebConfig(name: 'company_email') }}</span></p>
    </div>
    <x-letter.closing></x-letter.closing>
</x-letter>
