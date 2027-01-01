{{-- Where parcels are collected, as OTO knows it, and which of our warehouses each is. Expects $account, $pickupPlaces, $warehouses. --}}
<div class="k-dock__do"><form method="POST" action="{{ route('admin.fulfillment-providers.oto.places.read', $account->id) }}">@csrf<button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="17" />{{ translate('oto_read_the_places') }}</button></form></div>
@if ($pickupPlaces->isEmpty())
    <x-k.empty scene="rings_link" :title="translate('oto_no_places_yet')" :text="translate('oto_no_places_yet_help')" />
@else
    <form method="POST" action="{{ route('admin.fulfillment-providers.oto.places.save', $account->id) }}" class="k-pane k-sheet">@csrf
        @foreach ($pickupPlaces as $place)
            <x-k.part :title="$place->title" :lead="implode(', ', array_filter([$place->city_word, $place->country, $place->code]))">
                @if ($place->missing_since)<p class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span>{{ translate('oto_place_left_the_list') }}</span></p>@endif
                <x-k.line :label="translate('oto_send_from_here')" :for="'used-' . $place->id" kind="switch"><input class="k-switch" type="checkbox" role="switch" id="used-{{ $place->id }}" name="places[{{ $place->id }}][is_used]" value="1" @checked($place->is_used)></x-k.line>
                <x-k.line :label="translate('oto_our_warehouse')" :for="'warehouse-' . $place->id"><select class="form-control" id="warehouse-{{ $place->id }}" name="places[{{ $place->id }}][inventory_location_id]"><option value="">{{ translate('oto_not_linked') }}</option>@foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected($place->inventory_location_id === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select></x-k.line>
                <x-k.line :label="translate('oto_how_goods_leave')" :for="'mode-' . $place->id"><select class="form-control" id="mode-{{ $place->id }}" name="places[{{ $place->id }}][source_mode]">@foreach (\App\Models\OtoPickupPlace::SOURCE_MODES as $mode)<option value="{{ $mode }}" @selected($place->source_mode === $mode)>{{ translate('oto_source_' . $mode) }}</option>@endforeach</select></x-k.line>
                @if ($place->hours)<x-k.line :label="translate('oto_hours')"><bdi dir="ltr" class="k-num">{{ collect($place->hours)->map(static fn ($hours, $day): string => $day . ': ' . (is_array($hours) ? implode('–', array_filter($hours, is_scalar(...))) : $hours))->implode(', ') }}</bdi></x-k.line>@endif
            </x-k.part>
        @endforeach
        <x-k.save><button class="btn btn-primary" type="submit">{{ translate('save_settings') }}</button></x-k.save>
    </form>
@endif
