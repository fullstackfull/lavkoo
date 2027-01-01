{{-- What is OTO's own about a shipment: its carrier and cost, a price or a refusal that waits, and the way back. Expects $fulfillment. --}}
@php
    use App\Enums\Fulfillment\FulfillmentStatus;
    use App\Models\OtoParcel;
    use App\Models\OtoReturn;

    $parcel = OtoParcel::where('provider_fulfillment_id', $fulfillment->id)->first();
@endphp
@if ($parcel)
    @php
        $returns = OtoReturn::with('units')->where('provider_fulfillment_id', $fulfillment->id)->latest('id')->get();
        $comesBack = $fulfillment->status === FulfillmentStatus::Delivered ? app(\App\Services\Fulfillment\Providers\Oto\OtoReturns::class)->stillOut($fulfillment->id)->where('left', '>', 0) : collect();
        $price = static fn (mixed $amount): string => amountWithCode((float) $amount, (string) $parcel->price_currency);
    @endphp
    <section class="k-oto k-oto__asides">
        <h2 class="k-title">{{ translate('oto_through_oto') }}</h2>
        <x-k.facts lines :items="[
            [translate('oto_carrier'), $parcel->option_name],
            [translate('oto_contract'), $parcel->contract ? translate('oto_contract_' . $parcel->contract) : null],
            [translate('oto_cost'), $parcel->carrier_price !== null ? $price($parcel->carrier_price) : null],
            [translate('oto_promised'), $parcel->promised_on ? dateForItsReaders(\Illuminate\Support\Carbon::parse($parcel->promised_on), 'j M') : null],
            [translate('oto_number_there'), $parcel->order_number],
            [translate('oto_number_of_shipment'), $parcel->shipment_number],
        ]" />
        @if ($parcel->replaces_fulfillment_id)<p><a href="{{ route('admin.fulfillment-providers.fulfillments.show', $parcel->replaces_fulfillment_id) }}">{{ translate('oto_replaces_this_parcel') }}</a></p>@endif
        @if ($parcel->price_to_review !== null)
            <p role="alert">{{ translate('oto_price_went_up_before_sending') }} <b class="k-num" dir="ltr">{{ $price($parcel->price_to_review) }}</b></p>
            <form method="POST" action="{{ route('admin.fulfillment-providers.oto.parcels.accept-price', $fulfillment->id) }}">@csrf<button class="k-btn k-btn--secondary" type="submit">{{ translate('oto_accept_this_price') }}</button></form>
        @endif
        @if ($parcel->shipment_state === OtoParcel::MADE)
            <form method="POST" action="{{ route('admin.fulfillment-providers.fulfillments.label', $fulfillment->id) }}">@csrf<button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="barcode" :size="17" />{{ translate('download_awb') }}</button></form>
        @endif
        @if ($parcel->shipment_state === OtoParcel::REFUSED && !$fulfillment->status->isTerminal())
            <p role="alert">{{ translate('oto_carrier_refused_help') }}</p>
            <form method="POST" action="{{ route('admin.fulfillment-providers.oto.parcels.offers', $fulfillment->id) }}">@csrf<button class="k-btn k-btn--secondary" type="submit">{{ translate('oto_see_the_offers') }}</button></form>
            @if (session('oto_offers'))
                <form method="POST" action="{{ route('admin.fulfillment-providers.oto.parcels.book-again', $fulfillment->id) }}">@csrf
                    @foreach (session('oto_offers') as $offer)<label class="k-choice"><input class="form-check-input" type="radio" name="option_id" value="{{ $offer['optionId'] }}" required><span class="k-oto__offer"><bdi>{{ $offer['name'] }}</bdi> <b class="k-num" dir="ltr">{{ amountWithCode((float) $offer['price'], $offer['currency']) }}</b></span></label>@endforeach
                    <x-k.step-up id="oto-book-again" action="stock_release" :words="false" />
                    <button class="k-btn k-btn--primary" type="submit" data-k-sure="{{ asked(translate('are_you_sure')) }}">{{ translate('oto_book_again') }}</button></form>
            @endif
        @endif
        @if ($comesBack->isNotEmpty())
            <details class="k-dock__anyway"><summary>{{ translate('oto_bring_back') }}</summary>
                <p>{{ translate('oto_bring_back_help') }}</p>
                <form method="POST" action="{{ route('admin.fulfillment-providers.oto.parcels.returns', $fulfillment->id) }}">@csrf
                    @foreach ($comesBack as $unit)<x-k.field :label="$unit->title" :for="'back-' . $unit->line"><input class="form-control" type="number" min="0" max="{{ $unit->left }}" id="back-{{ $unit->line }}" name="units[{{ $unit->line }}]" value="{{ $unit->left }}"></x-k.field>@endforeach
                    <x-k.field :label="translate('oto_back_to')" for="back-to"><select class="form-control" id="back-to" name="pickup_code">@foreach (app(\App\Services\Fulfillment\Providers\Oto\OtoPickupPlaces::class)->usable($parcel->oto_account_id) as $place)<option value="{{ $place->code }}" @selected($place->code === $parcel->pickup_location_code)>{{ $place->title }}</option>@endforeach</select></x-k.field>
                    <x-k.step-up id="oto-return" action="stock_release" :words="false" />
                    <button class="k-btn k-btn--secondary" type="submit" data-k-sure="{{ asked(translate('are_you_sure')) }}">{{ translate('oto_bring_back') }}</button></form></details>
        @endif
        @foreach ($returns as $return)
            <p><b>{{ translate('oto_return_number') }}</b> <bdi class="k-num">{{ $return->return_reference ?? '—' }}</bdi>: {{ translate('oto_return_state_' . $return->state) }}, <span class="k-num" dir="ltr">×{{ $return->units->sum('quantity') }}</span></p>
            @if ($return->state === OtoReturn::ASKED)<form method="POST" action="{{ route('admin.fulfillment-providers.oto.parcels.returns.not-made', [$fulfillment->id, $return->id]) }}">@csrf<x-k.step-up :id="'oto-not-made-' . $return->id" :words="false" /><button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ asked(translate('are_you_sure')) }}">{{ translate('oto_return_was_not_made') }}</button></form>@endif
        @endforeach
        @if (in_array($fulfillment->status, [FulfillmentStatus::Delivered, FulfillmentStatus::Returned, FulfillmentStatus::NeedsAttention], true))
            <x-k.button variant="secondary" :href="route('admin.fulfillment-providers.oto.parcels.prepare', [$fulfillment->order_id, 'replaces' => $fulfillment->id])">{{ translate('oto_prepare_a_replacement') }}</x-k.button>
        @endif
    </section>
@endif
