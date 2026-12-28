{{-- A shop has something to pack. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="translate('Order_Received_Notify_Seller')" :glimpse="translate('order_number') . ': ' . $id">
    <x-letter.opening scene="parcel_open" ground="street" :number="translate('order_number') . ': ' . $id">{{ translate('letter_a_new_order_for_your_shop') }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ translate('letter_open_it_and_pack_it') }}</p>
        <x-letter.press :href="route('vendor.orders.details', ['id' => $id])">{{ translate('letter_open_the_order') }}</x-letter.press>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
