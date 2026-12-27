<x-letter :title="translate('you_left_something_in_your_cart')">
    <div class="lk-mail-body">
        <x-letter.opening icon="cart">{{ translate('you_left_something_in_your_cart') }}</x-letter.opening>
        <p>{{ translate('the_items_below_are_still_waiting_for_you') }}</p>
        @if ($lines->count())
            <div class="lk-mail-panel">
                <table class="lk-mail-rows">
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td class="lk-mail-thumb">
                                    @if ($line->thumbnail)
                                        <img src="{{ getStorageImages(path: $line->thumbnail, type: 'backend-product') }}" width="56" height="56" alt="{{ $line->name ?? translate('product') }}">
                                    @endif
                                </td>
                                <td>
                                    {{ $line->name ?? optional($line->product)->name }}
                                    <div class="lk-mail-quiet"><span dir="ltr">&times; {{ (int) $line->quantity }}</span></div>
                                </td>
                                <td class="lk-mail-end lk-mail-strong">{{ webCurrencyConverter(amount: ((float) $line->price - (float) $line->discount) * (int) $line->quantity) }}</td>
                            </tr>
                        @endforeach
                        <tr class="lk-mail-total">
                            <td colspan="2">{{ translate('total') }}</td>
                            <td class="lk-mail-end">{{ webCurrencyConverter(amount: $cartValue) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
        <div class="lk-mail-action">
            <a href="{{ $recoveryUrl }}">{{ translate('return_to_my_cart') }}</a>
        </div>
        <p class="lk-mail-quiet">{{ translate('prices_and_availability_are_confirmed_at_checkout') }}</p>
    </div>
    <x-letter.closing :shop="$shopName ?? null">
        <p>{{ translate('you_are_receiving_this_because_you_left_items_in_your_cart_on_our_store') }}</p>
        @if (!empty($unsubscribeUrl))
            <p><a href="{{ $unsubscribeUrl }}">{{ translate('stop_offers_and_news_by_email') }}</a></p>
        @endif
    </x-letter.closing>
</x-letter>
