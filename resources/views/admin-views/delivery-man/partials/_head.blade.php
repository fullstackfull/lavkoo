{{-- The head of a rider's file, the same on every page of it. Expects `deliveryMan`. --}}
<x-k.page-header :title="translate('their_file')" :back="route('admin.delivery-man.list')" :backLabel="translate('delivery_men')">
    <x-slot:actions>
        @if ((int) $deliveryMan['seller_id'] === 0)<x-k.button variant="secondary" icon="edit" :href="route('admin.delivery-man.edit', [$deliveryMan['id']])">{{ translate('change_their_details') }}</x-k.button>@endif
    </x-slot:actions>
</x-k.page-header>
