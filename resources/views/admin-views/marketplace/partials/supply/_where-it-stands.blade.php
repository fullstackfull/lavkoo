{{-- One product and where its units stand: a length for each warehouse, and what stands nowhere yet is only hatched. --}}
@php
    $places = $warehouses->map(static fn ($warehouse): array => ['name' => $warehouse->name . (isset($shops[$warehouse->seller_id]) ? ' — ' . $shops[$warehouse->seller_id] : ''), 'units' => $breakdown['by_warehouse'][$warehouse->id] ?? 0])->where('units', '>', 0)->values();
    $elsewhere = max(0, $breakdown['allocated'] - $places->sum('units'));
    $all = max(1, $breakdown['allocated'] + $breakdown['unallocated']);
@endphp
<div class="k-stands">
    <img class="k-stands__photo" src="{{ $goods['picture'] ?? '' }}" alt="" width="132" height="156">
    <div class="k-stands__said">
        <h2><bdi>{{ $product->name }}</bdi></h2>
        <p>{{ translate('current_stock') }}: <b class="k-num">{{ number_format($product->current_stock) }}</b></p>
        <div class="k-stands__length" aria-hidden="true">
            @foreach ($places as $place)<i style="--k-units:{{ $place['units'] }}" class="is-{{ $loop->index % 4 }}"></i>@endforeach
            @if ($elsewhere)<i style="--k-units:{{ $elsewhere }}" class="is-elsewhere"></i>@endif
            @if ($breakdown['unallocated'])<i style="--k-units:{{ $breakdown['unallocated'] }}" class="is-nowhere"></i>@endif
        </div>
        <dl class="k-stands__places">
            @foreach ($places as $place)
                <div class="is-{{ $loop->index % 4 }}"><dt><bdi>{{ $place['name'] }}</bdi></dt><dd class="k-num">{{ number_format($place['units']) }}</dd></div>
            @endforeach
            @if ($elsewhere)<div class="is-elsewhere"><dt>{{ translate('in_warehouses_of_shops') }}</dt><dd class="k-num">{{ number_format($elsewhere) }}</dd></div>@endif
            @if ($breakdown['unallocated'])<div class="is-nowhere"><dt>{{ translate('stands_in_no_warehouse') }}</dt><dd class="k-num">{{ number_format($breakdown['unallocated']) }}</dd></div>@endif
            <div class="is-sum"><dt>{{ translate('allocated') }}</dt><dd class="k-num">{{ number_format($breakdown['allocated']) }}</dd></div>
        </dl>
    </div>
    @if ($warehouses->isNotEmpty())
        <div class="k-stands__do">
            @if ($breakdown['unallocated'])
            <form action="{{ route('admin.marketplace.warehouses.place') }}" method="post">
                @csrf
                <h3>{{ translate('put_it_into_a_warehouse') }}</h3>
                <input type="hidden" name="product_id" value="{{ $product->id }}">
                <x-k.field :label="translate('quantity')" for="place-quantity" :hint="translate('stands_in_no_warehouse') . ': ' . number_format($breakdown['unallocated'])">
                    <input type="number" name="quantity" id="place-quantity" class="form-control" min="1" value="1" inputmode="numeric">
                </x-k.field>
                <x-k.field :label="translate('into')" for="place-into">
                    <select name="warehouse_id" id="place-into" class="form-control">
                        @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach
                    </select>
                </x-k.field>
                <button class="k-btn k-btn--primary">{{ translate('place_stock') }}</button>
            </form>
            @endif
            <form action="{{ route('admin.marketplace.warehouses.transfer') }}" method="post">
                @csrf
                <h3>{{ translate('move_it_to_another') }}</h3>
                <input type="hidden" name="product_id" value="{{ $product->id }}">
                <x-k.field :label="translate('quantity')" for="move-quantity"><input type="number" name="quantity" id="move-quantity" class="form-control" min="1" value="1" inputmode="numeric"></x-k.field>
                <div class="k-stands__way">
                    <x-k.field :label="translate('from')" for="move-from">
                        <select name="from_warehouse_id" id="move-from" class="form-control">
                            @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach
                        </select>
                    </x-k.field>
                    <x-k.icon name="arrow-end" :size="18" directional />
                    <x-k.field :label="translate('to')" for="move-to">
                        <select name="to_warehouse_id" id="move-to" class="form-control">
                            @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected($loop->index === 1)>{{ $w->name }}</option>@endforeach
                        </select>
                    </x-k.field>
                </div>
                <button class="k-btn k-btn--secondary">{{ translate('transfer') }}</button>
            </form>
        </div>
    @endif
</div>
