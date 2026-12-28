{{-- A shop in a line of the marketplace desk: its mark, its name and its number. $shop: what ShopsByName says of it. $href: where its name leads. --}}
<span class="k-shop">
    <x-k.avatar :name="$shop['name'] ?? null" :src="$shop['logo'] ?? null" />
    <span class="k-shop__said">
        @isset($href)<a class="k-shop__name" href="{{ $href }}" dir="auto">{{ $shop['name'] ?? '#' . $id }}</a>@else<b class="k-shop__name" dir="auto">{{ $shop['name'] ?? '#' . $id }}</b>@endisset
        <small class="k-num">#{{ $id }}</small>
    </span>
</span>
