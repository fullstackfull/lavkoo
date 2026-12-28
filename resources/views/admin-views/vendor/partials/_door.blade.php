{{-- How the door of a shop stands, in a word. Expects `seller`. --}}
@php
    use App\Services\Vendor\ShopsByTheirDoor;

    $door = ShopsByTheirDoor::of(seller: $seller);
@endphp
@if ($door === ShopsByTheirDoor::AWAY)
    @if (checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $seller?->shop)){{ translate('closed_for_now') }}
    @elseif (checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $seller?->shop)){{ translate('On_Vacation') }}
    @endif
@else
    @switch($seller->status)
        @case('approved') {{ translate('open_for_customers') }} @break
        @case('pending') {{ translate('waits_for_your_approval') }} @break
        @case('suspended') {{ translate('stopped_by_the_platform') }} @break
        @case('rejected') {{ translate('rejected') }} @break
        @default {{ $seller->status }}
    @endswitch
@endif
