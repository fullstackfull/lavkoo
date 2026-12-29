{{-- The sale while it is written: the receipt and the counter under it are one part of both tills (partials/till/_bill); the address it goes to is this panel's own. --}}
<form action="{{route('admin.pos.place-order') }}" method="post" id="order-place" class="k-sale" data-k-many="{{ $cartItems['countItem'] ?? 0 }}" data-k-sum="{{ cartMoney(cart: $cartItems, amount: $cartItems['saleTotal']) }}">
    @csrf
    @include('partials.till._bill', ['house' => 'admin'])
</form>
