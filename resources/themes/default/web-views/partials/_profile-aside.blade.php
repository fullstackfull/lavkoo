<x-lk.area name="account" />
{{-- Beside every room on a wide screen; a phone has the rooms as a page of their own (my-account) and the way back to it in each room. --}}
<div class="col-lg-3 d-none d-lg-block">
    <div class="__customer-sidebar lk-pane lk-aside" id="shop-sidebar">
        @include('web-views.partials._account-who')
        @include('web-views.partials._account-doors')
        <a class="lk-aside__out" href="{{ route('customer.auth.logout') }}"><x-lk.icon name="power" />{{ translate('sign_out') }}</a>
    </div>
</div>
