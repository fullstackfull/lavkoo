{{-- Lets a shop in, stops it, or opens it again; each is asked once more. Expects `seller`. --}}
@if ($seller['status']=="pending")
    <form action="{{route('admin.vendors.updateStatus')}}" id="approve-form" method="POST">
        @csrf
        <input type="hidden" name="id" value="{{$seller['id']}}">
        <input type="hidden" name="status" value="approved">
        <button type="button" class="k-btn k-btn--primary form-alert" data-message="{{ translate('let_this_shop_in') }}" data-id="approve-form"><x-k.icon name="check" :size="17" /> {{ translate('approve') }}</button>
    </form>
    <form action="{{route('admin.vendors.updateStatus')}}" id="reject-form" method="POST">
        @csrf
        <input type="hidden" name="id" value="{{$seller['id']}}">
        <input type="hidden" name="status" value="rejected">
        <button type="button" class="k-btn k-btn--secondary form-alert" data-message="{{ translate('turn_this_shop_away') }}" data-id="reject-form">{{ translate('reject') }}</button>
    </form>
@endif
@if ($seller['status']=="approved")
    <form action="{{route('admin.vendors.updateStatus')}}" id="suspend-form" method="POST">
        @csrf
        <input type="hidden" name="id" value="{{$seller['id']}}">
        <input type="hidden" name="status" value="suspended">
        <button type="button" class="k-btn k-btn--secondary form-alert" data-message="{{ translate('stop_this_shop_now') }}" data-id="suspend-form"><x-k.icon name="pause" :size="16" /> {{ translate('stop_this_shop') }}</button>
    </form>
@endif
@if ($seller['status']=="suspended" || $seller['status']=="rejected")
    <form action="{{route('admin.vendors.updateStatus')}}" id="active-form" method="POST">
        @csrf
        <input type="hidden" name="id" value="{{$seller['id']}}">
        <input type="hidden" name="status" value="approved">
        <button type="button" class="k-btn k-btn--primary form-alert" data-message="{{ translate('open_it_for_customers_again') }}" data-id="active-form"><x-k.icon name="play" :size="16" /> {{ translate('open_this_shop_again') }}</button>
    </form>
@endif
