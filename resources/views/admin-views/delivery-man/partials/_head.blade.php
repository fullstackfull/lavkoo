{{-- The head of a rider's file, the same on every page of it. Expects `deliveryMan`. A rider of a shop is changed by the shop. --}}
<x-k.page-header :title="translate('their_file')" :back="route('admin.delivery-man.list')" :backLabel="translate('delivery_men')">
    @if ((int) $deliveryMan['seller_id'] === 0)
        <x-slot:actions>
            <x-k.button variant="secondary" icon="edit" :href="route('admin.delivery-man.edit', [$deliveryMan['id']])">{{ translate('change_their_details') }}</x-k.button>
        </x-slot:actions>
    @endif
</x-k.page-header>
