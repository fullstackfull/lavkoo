{{-- What came into the wallet, large on its ticket, and what is in it now. --}}
@use('App\Services\Notification\LetterLook')
@use('App\Services\Wallet\WalletRowMoney')
@php($money = WalletRowMoney::of($data))
<x-letter :title="translate('Add_Fund_Transaction_Status')" :glimpse="translate('new_balance') . ': ' . webWalletBalanceMoney(movement: $data, amount: $data->balance)">
    <x-letter.opening scene="card" ground="lamp">{{ translate('Transaction_Successful') }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}><strong>{{ translate('hi') }} <bdi>{{ $data->user->f_name . ' ' . $data->user->l_name }}</bdi></strong></p>
        <x-letter.ticket :says="translate('letter_came_into_your_wallet')">
            <tr>
                <td {{ LetterLook::of(part: 'gift') }}><span dir="ltr">{{ webOrderMoney(order: $money, amount: $data->credit) }}</span></td>
            </tr>
            <tr>
                <td {{ LetterLook::of(part: 'gift-after') }}>{{ translate('new_balance') }}: <span dir="ltr">{{ webWalletBalanceMoney(movement: $data, amount: $data->balance) }}</span></td>
            </tr>
        </x-letter.ticket>
        <x-letter.facts :facts="[
            translate('note') => match ($data->transaction_type) {
                'add_fund_by_admin' => translate('add_fund_by_admin'),
                'add_fund' => translate('add_fund'),
                default => translate('loyalty_point_to_wallet'),
            },
            translate('debit') => webOrderMoney(order: $money, amount: $data->debit),
            translate('transaction_date') => dateForItsReaders($data->created_at, 'j F Y, H:i'),
            translate('transaction_Id') => $data->transaction_id,
        ]"/>
        <br>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
