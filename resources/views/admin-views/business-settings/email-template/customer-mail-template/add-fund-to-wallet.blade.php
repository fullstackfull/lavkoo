{{-- What came into the wallet, large on its ticket, and what is in it now. --}}
@use('App\Services\Notification\LetterLook')
@use('App\Services\Wallet\WalletRowMoney')
<div>
    <x-letter.opening scene="card" ground="lamp" :image="$template->image_full_url['path'] ?? null">
        {{ $title ?? translate('transaction_successful') }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        <x-letter.ticket :says="translate('letter_came_into_your_wallet')">
            <tr>
                <td {{ LetterLook::of(part: 'gift') }}><span dir="ltr">{{ isset($data['walletTransaction']) ? webOrderMoney(order: WalletRowMoney::of($data['walletTransaction']), amount: $data['walletTransaction']->credit) : setCurrencySymbol(amount: usdToDefaultCurrency(amount: 5000), currencyCode: getCurrencyCode()) }}</span></td>
            </tr>
            <tr>
                <td {{ LetterLook::of(part: 'gift-after') }}>{{ translate('new_balance') }}: <span dir="ltr">{{ isset($data['walletTransaction']) ? webWalletBalanceMoney(movement: $data['walletTransaction'], amount: $data['walletTransaction']->balance) : setCurrencySymbol(amount: usdToDefaultCurrency(amount: 6000), currencyCode: getCurrencyCode()) }}</span></td>
            </tr>
        </x-letter.ticket>
        <x-letter.facts :facts="[
            translate('note') => match ($data['walletTransaction']->transaction_type ?? 'add_fund_by_admin') {
                'add_fund_by_admin' => translate('add_fund_by_admin'),
                'add_fund' => translate('add_fund'),
                default => translate('loyalty_point_to_wallet'),
            },
            translate('debit') => isset($data['walletTransaction']) ? webOrderMoney(order: WalletRowMoney::of($data['walletTransaction']), amount: $data['walletTransaction']->debit) : setCurrencySymbol(amount: usdToDefaultCurrency(amount: 0), currencyCode: getCurrencyCode()),
            translate('transaction_date') => dateForItsReaders($data['walletTransaction']->created_at ?? now(), 'j F Y, H:i'),
            translate('transaction_Id') => $data['walletTransaction']->transaction_id ?? 'ebdaa18c',
        ]"/>
        <br>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
