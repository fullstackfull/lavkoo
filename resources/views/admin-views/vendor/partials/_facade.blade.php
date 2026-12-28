{{-- The front of the shop over the whole width, and beside its door what one has to know before anything else. Expects `seller`. --}}
@php
    use App\Services\Vendor\ShopsByTheirDoor;

    $shop = $seller->shop;
    $door = ShopsByTheirDoor::of(seller: $seller);
@endphp
<section class="k-facade is-{{ $door }}" data-k-cloth="{{ $seller->id % 4 }}">
    @include('admin-views.vendor.partials._front')
    <div class="k-facade__wall">
        <p class="k-facade__door"><span class="k-door is-{{ $door }}">@include('admin-views.vendor.partials._door')</span></p>
        <p class="k-facade__since">{{ translate($seller['status'] == 'pending' ? 'asked_on' : 'with_us_since') }} {{ dateForItsReaders($seller['created_at'], 'j F Y') }}</p>
        @if ($door === ShopsByTheirDoor::AWAY)
            <p class="k-facade__away">
                @if ($shop?->temporary_close){{ translate('this_shop_currently_close_now') }}
                @elseif ($shop?->vacation_start_date && $shop?->vacation_end_date && $shop?->vacation_duration_type !== 'until_change'){{ translate('this_shop_currently_on_vacation') }}: <x-k.term :from="$shop->vacation_start_date" :to="$shop->vacation_end_date" />
                @else{{ translate('this_shop_currently_on_vacation') }}
                @endif
            </p>
        @endif
        <div class="k-facade__do">
            @include('admin-views.vendor.partials._decide')
            @if ($seller['status'] != 'pending' && $seller['status'] != 'suspended' && $seller['status'] != 'rejected' && $seller?->shop)
                <a class="k-btn k-btn--ghost" href="{{ route('vendor-shop', ['slug' => $seller?->shop['slug']]) }}" target="_blank" rel="noopener"><x-k.icon name="external" :size="16" /> {{ translate('visit_shop') }}</a>
            @endif
        </div>
    </div>
</section>
