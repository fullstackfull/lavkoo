{{-- What has to leave the house before midnight, hung on the rail the longest waiting first. Expects what ParcelsOnTheTable::leavingToday() answers as $leaving, and $nextStep. --}}
@php
    $behind = $leaving['late'] + $leaving['due'] - $leaving['parcels']->count();
@endphp
<section class="k-leaving" data-k-fresh="leaving" aria-labelledby="k-leaving-name">
    <header>
        <h2 id="k-leaving-name">{{ translate('must_leave_the_house_today') }}</h2>
        @if ($leaving['late'])<p class="is-late">{{ translate('late') }} <b class="k-num">{{ $leaving['late'] }}</b></p>@endif
        @if ($leaving['due'])<p>{{ translate('their_time_ends_today') }} <b class="k-num">{{ $leaving['due'] }}</b></p>@endif
        @if ($behind > 0)
            <a href="{{ route('vendor.orders.list', ['status' => 'all', 'order_current_status' => \App\Services\Vendor\ParcelsOnTheTable::PLACES, 'sorted' => 'number']) }}">{{ translate('all_that_wait_the_oldest_first') }}</a>
        @endif
    </header>
    @if ($leaving['parcels']->isEmpty())
        <div class="k-leaving__none"><x-k.scene name="van" :height="74" /><p>{{ translate('nothing_has_to_leave_today') }}</p></div>
    @else
        <ol class="k-leaving__rail">
            @foreach ($leaving['parcels'] as ['order' => $parcel, 'before' => $before, 'isLate' => $isLate, 'left' => $left])
                @php $next = $nextStep->of(order: $parcel); @endphp
                <li @class(['k-ticket', 'is-late' => $isLate]) style="--k-left:{{ round($left, 3) }}">
                    <i class="k-ticket__time" aria-hidden="true"></i>
                    <a href="{{ route('vendor.orders.details', [$parcel['id']]) }}"><b class="k-num">{{ $parcel['id'] }}</b></a>
                    <time datetime="{{ $before->toIso8601String() }}">{{ translate($isLate ? 'should_have_left_by' : 'leaves_before') }} <span>{{ dateForItsReaders($before, $before->isToday() ? 'g:i A' : 'j M, g:i A') }}</span></time>
                    <span class="k-goods">
                        @foreach ($parcel->details->take(3) as $line)<img src="{{ getStorageImages(path: $line->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="44" height="44" loading="lazy">@endforeach
                        <span class="k-goods__many k-num" title="{{ translate('quantity') }}">× {{ $parcel->details->sum('qty') }}</span>
                    </span>
                    @if ($next)
                        <button type="button" class="k-ticket__next" value="{{ $parcel['id'] }}" data-k-move="{{ $next['status'] }}" data-k-sure="{{ translate('press_again_to_confirm') }}"><span>{{ $next['words'] }}</span></button>
                    @else
                        <span class="k-ticket__next is-said">@include('vendor-views.order.partials._state', ['status' => $parcel['order_status']])</span>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>
