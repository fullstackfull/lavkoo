{{-- One thing on its way back: what it is and why, how far it has come, and what can be done now. --}}
@php
    $steps = ['authorized', 'in_transit', 'received'];
    $here = in_array($r->status, ['received', 'restocked'], true) ? 2 : array_search($r->status, $steps, true);
@endphp
<li @class(['is-closed' => ! $r->isOpen()])>
    <div class="k-back__what">
        @include('admin-views.marketplace.partials.supply._goods', ['one' => $goods[$r->product_id] ?? null, 'number' => $r->product_id, 'called' => $r->product_id ? null : translate('the_whole_order'), 'beside' => null])
    </div>
    <div class="k-back__why">
        @if ($r->order_id)<b>{{ translate('order') }}: <span class="k-num">{{ $r->order_id }}</span></b>@endif
        <span>{{ translate('pieces') }}: <span class="k-num">{{ $r->qty }}</span></span>
        @if ($r->seller_id)<span><bdi>{{ $shops[$r->seller_id]['name'] ?? '' }}</bdi></span>@endif
        @if ($r->reason)<q dir="auto">{{ $r->reason }}</q>@endif
        <small class="k-num">{{ $r->reference }}</small>
        @if ($r->created_by_type === \App\Services\Marketplace\GoodsThatCameBack::OPENED_BY)<span>{{ translate('its_order_was_marked_returned_or_failed') }}</span>@endif
        @if ($r->isOpen() && $r->restock)<em>{{ translate('expected_back_fit_for_sale') }}</em>@elseif (! $r->isOpen() && ! $r->restock)<em>{{ translate('stays_off_the_shelf') }}</em>@endif
        @if ($r->note)<q dir="auto">{{ $r->note }}</q>@endif
    </div>
    <div class="k-back__way">
        @if ($here === false)
            <p class="is-no">{{ translate($places[$r->status][0] ?? $r->status) }}</p>
        @else
            <ol aria-hidden="true">@foreach ($steps as $step)<li @class(['is-done' => $loop->index < $here, 'is-here' => $loop->index === $here])></li>@endforeach</ol>
            <p>{{ translate($places[$r->status][0] ?? $r->status) }}</p>
        @endif
        @if ($r->tracking_number || $r->carrier)<small><bdi>{{ $r->carrier }}</bdi> <span class="k-num">{{ $r->tracking_number }}</span></small>@endif
    </div>
    <div class="k-back__do">
        @if (in_array($r->status, ['authorized','in_transit']))
            @if ($r->product_id)
                <button class="k-btn k-btn--primary k-btn--sm" type="button" data-bs-toggle="collapse" data-bs-target="#rc-{{ $r->id }}" aria-expanded="false" aria-controls="rc-{{ $r->id }}">{{ translate('it_arrived') }}</button>
            @else
                <form action="{{ route('admin.marketplace.returns.receive', $r->id) }}" method="post">
                    @csrf <button class="k-btn k-btn--primary k-btn--sm" data-k-sure="{{ translate('yes_it_is_here') }}">{{ translate('it_arrived') }}</button>
                </form>
            @endif
            @if ($r->status === 'authorized')
                <button class="k-btn k-btn--quiet k-btn--sm" type="button" data-bs-toggle="collapse" data-bs-target="#tr-{{ $r->id }}" aria-expanded="false" aria-controls="tr-{{ $r->id }}">{{ translate('it_is_on_its_way') }}</button>
            @endif
            <form action="{{ route('admin.marketplace.returns.reject', $r->id) }}" method="post">
                @csrf <button class="k-round k-round--small" data-k-sure="{{ translate('do_not_take_it_back') }}" aria-label="{{ translate('do_not_take_it_back') }}: {{ $r->reference }}"><x-k.icon name="close" :size="16" /></button>
            </form>
        @endif
    </div>
    @if ($r->isOpen() && $r->product_id)
        <div class="collapse k-back__sent" id="rc-{{ $r->id }}">
            <form action="{{ route('admin.marketplace.returns.receive', $r->id) }}" method="post">
                @csrf
                <select name="is_fit_for_sale" class="form-control" required aria-label="{{ translate('are_the_goods_here_and_fit_for_sale') }}">
                    <option value="" selected disabled>{{ translate('are_the_goods_here_and_fit_for_sale') }}</option>
                    <option value="1">{{ translate('whole_and_unopened_put_them_on_the_shelf') }}</option>
                    <option value="0">{{ translate('opened_damaged_or_expired_keep_them_off_the_shelf') }}</option>
                </select>
                <input type="text" name="note" class="form-control" maxlength="500" placeholder="{{ translate('what_did_you_see') }}" aria-label="{{ translate('what_did_you_see') }}">
                <button class="k-btn k-btn--primary k-btn--sm">{{ translate('it_arrived') }}</button>
            </form>
        </div>
    @endif
    @if ($r->status === 'authorized')
        <div class="collapse k-back__sent" id="tr-{{ $r->id }}">
            <form action="{{ route('admin.marketplace.returns.transit', $r->id) }}" method="post">
                @csrf
                <input type="text" name="carrier" class="form-control" maxlength="120" placeholder="{{ translate('who_carries_it') }}" aria-label="{{ translate('who_carries_it') }}">
                <input type="text" name="tracking_number" class="form-control" maxlength="120" dir="ltr" placeholder="{{ translate('tracking_number') }}" aria-label="{{ translate('tracking_number') }}">
                <button class="k-btn k-btn--primary k-btn--sm">{{ translate('it_is_on_its_way') }}</button>
            </form>
        </div>
    @endif
</li>
