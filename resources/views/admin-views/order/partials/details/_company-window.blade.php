{{-- The courier company that carries the parcel, and its number. The page of an order and the page of a counter sale open it. Expects $order. --}}
<x-k.dialog id="third_party_delivery_service_modal" size="narrow" scene="van_drive" :title="translate('a_courier_company')" :lead="translate('the_customer_sees_the_company_and_the_number_with_the_order')">
    <form action="{{route('admin.orders.update-deliver-info')}}" method="POST">
        @csrf
        <input type="hidden" name="order_id" value="{{$order['id']}}">
        <div class="modal-body k-order__fields is-one">
            <x-k.field :label="translate('delivery_service_name')" for="k-company" required>
                <input class="form-control" type="text" name="delivery_service_name" value="{{$order['delivery_service_name']}}" id="k-company" dir="auto" required>
            </x-k.field>
            <x-k.field :label="translate('tracking_id') . ' (' . translate('optional') . ')'" for="k-tracking">
                <input class="form-control" type="text" name="third_party_delivery_tracking_id" value="{{$order['third_party_delivery_tracking_id']}}" id="k-tracking" dir="auto">
            </x-k.field>
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
            <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
        </div>
    </form>
</x-k.dialog>
