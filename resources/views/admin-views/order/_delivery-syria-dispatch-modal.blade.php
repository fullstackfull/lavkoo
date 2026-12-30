@php($deliverySyriaRates = \App\Models\DeliverySyriaGovernorateRate::orderBy('governorate')->get())
@php($deliverySyriaParcel = \App\Models\DeliverySyriaParcel::where('invoice_no', (string) $order['id'])->first())
<x-k.dialog id="delivery_syria_dispatch_modal" size="narrow" scene="parcel" :title="translate('dispatch_to_delivery_syria')">
    @if($deliverySyriaParcel?->isWithTheCourier())
        <div class="modal-body">
            <p class="k-order__nobody">{{ $deliverySyriaParcel->wordOfItsState() ?? translate('already_dispatched') }}</p>
            <x-k.facts lines :items="[[translate('tracking'), $deliverySyriaParcel->tracking_number], [translate('wallet_status'), $deliverySyriaParcel->wallet_status]]" />
        </div>
    @elseif($deliverySyriaRates->isEmpty())
        <div class="modal-body"><p class="k-order__nobody">{{ translate('no_rates_synced_yet') }}</p></div>
        <div class="modal-footer"><a class="k-btn k-btn--primary" href="{{ route('admin.third-party.delivery-syria') }}">{{ translate('verify_and_sync') }}</a></div>
    @else
        <form action="{{ route('admin.orders.delivery-syria.dispatch') }}" method="POST">
            @csrf
            <input type="hidden" name="order_id" value="{{ $order['id'] }}">
            <div class="modal-body k-order__fields is-one">
                <x-k.field :label="translate('destination_governorate')" for="k-governorate" required>
                    <select class="form-select" name="governorate_code" id="k-governorate" required>
                        <option value="">{{ translate('select') }}</option>
                        @foreach($deliverySyriaRates as $rate)
                            <option value="{{ $rate->code }}">{{ $rate->governorate }} ({{ translate('per_kg') }}: {{ amountWithoutCode(amount: $rate->base_cost, currencyCode: 'SYP') }})</option>
                        @endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('total_weight_kg')" for="k-weight" :hint="translate('the_courier_calculates_the_final_charge_this_is_an_estimate_helper')" required>
                    <input class="form-control" type="number" step="0.001" min="0.001" name="weight" id="k-weight" required>
                </x-k.field>
            </div>
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('dispatch') }}</button>
            </div>
        </form>
    @endif
    <form action="{{ route('admin.orders.delivery-syria.number') }}" method="POST">
        @csrf
        <input type="hidden" name="order_id" value="{{ $order['id'] }}">
        <div class="modal-body k-order__fields is-one">
            <x-k.field :label="translate('tracking_number_at_the_courier')" for="k-courier-number" :hint="translate('if_the_courier_has_the_parcel_write_its_number_here_and_it_is_not_sent_again')">
                <input class="form-control" type="text" name="tracking_number" id="k-courier-number" value="{{ $deliverySyriaParcel?->tracking_number }}" maxlength="100" dir="ltr" required>
            </x-k.field>
        </div>
        <div class="modal-footer"><button class="k-btn k-btn--secondary" type="submit">{{ translate('save_the_number') }}</button></div>
    </form>
</x-k.dialog>
