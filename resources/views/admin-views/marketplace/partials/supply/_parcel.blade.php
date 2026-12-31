{{-- A parcel at its station: what lies in it, whose it is, and the one thing that comes next. --}}
@php
    $in = $parcels[$f->id];
    $idx = array_search($f->status, $flow, true);
    $next = ($idx !== false && $idx < count($flow) - 1) ? $flow[$idx + 1] : null;
    $photos = collect($in['products'])->map(static fn (int $id): ?array => $goods[$id] ?? null)->filter();
@endphp
<li class="k-packing">
    <div class="k-packing__goods" aria-hidden="true">
        @foreach ($photos->take(3) as $one)<img src="{{ $one['picture'] }}" alt="" width="44" height="52" loading="lazy">@endforeach
        @if ($photos->isEmpty())<i><x-k.icon name="catalog" :size="20" /></i>@elseif ($photos->count() > 3)<b class="k-num">+{{ $photos->count() - 3 }}</b>@endif
    </div>
    <p class="k-packing__of"><b>{{ translate('order') }}: <span class="k-num">{{ $f->order_id }}</span></b>@if ($in['pieces'])<span>{{ translate('pieces') }}: <span class="k-num">{{ number_format($in['pieces']) }}</span></span>@endif</p>
    <p class="k-packing__more">
        <span class="k-num">{{ $f->reference }}</span>
        @if ($f->seller_id)<bdi>{{ $shops[$f->seller_id]['name'] ?? '' }}</bdi>@endif
        @if ($f->warehouse_id)<bdi>{{ $in['warehouse'] ?? translate('warehouse') . ' #' . $f->warehouse_id }}</bdi>@endif
    </p>
    @if ($in['items'])
        <details class="k-packing__list">
            <summary>{{ translate('what_lies_in_it') }}</summary>
            <ul>@foreach ($in['items'] as $item)<li><b class="k-num">{{ $item['units'] }}×</b> <bdi>{{ $item['name'] }}</bdi>@if ($item['variant']) <small><bdi>{{ $item['variant'] }}</bdi></small>@endif</li>@endforeach</ul>
        </details>
    @endif
    @if ($f->isOpen() && $next)
        <div class="k-packing__do">
            @if ($next === 'shipped')
                <form action="{{ route('admin.marketplace.fulfillments.advance', $f->id) }}" method="post" class="k-packing__leave">
                    @csrf <input type="hidden" name="to_status" value="shipped">
                    <input type="text" name="carrier" class="form-control" maxlength="120" placeholder="{{ translate('carrier') }}" aria-label="{{ translate('carrier') }}">
                    <input type="text" name="tracking_number" class="form-control" maxlength="120" dir="ltr" placeholder="{{ translate('tracking_number') }}" aria-label="{{ translate('tracking_number') }}">
                    <button class="k-btn k-btn--primary k-btn--sm">{{ translate($does[$next]) }}</button>
                </form>
            @else
                <form action="{{ route('admin.marketplace.fulfillments.advance', $f->id) }}" method="post">
                    @csrf <input type="hidden" name="to_status" value="{{ $next }}">
                    <button class="k-btn k-btn--primary k-btn--sm">{{ translate($does[$next]) }}</button>
                </form>
            @endif
            <form action="{{ route('admin.marketplace.fulfillments.cancel', $f->id) }}" method="post">
                @csrf <button class="k-round k-round--small" data-k-sure="{{ translate('stop_it') }}" aria-label="{{ translate('cancel') }}: {{ $f->reference }}"><x-k.icon name="close" :size="16" /></button>
            </form>
        </div>
    @endif
</li>
