{{-- The shops as a street, one front beside the other on one pavement. Expects `vendors`, `markets`. --}}
<ul class="k-street">
    @foreach ($vendors as $seller)
        @php $name = $seller->shop?->name ?? translate('shop_not_found'); @endphp
        <li class="k-street__shop" data-k-row="{{ $seller->id }}">
            <input class="k-street__pick" type="checkbox" data-k-row-select value="{{ $seller->id }}"
                   aria-label="{{ translate('select_vendor') }} {{ $name }}">
            @include('admin-views.vendor.partials._front', ['href' => route('admin.vendors.view', ['id' => $seller->id])])
            @include('admin-views.vendor.partials._away-with-it')
            <div class="k-street__said">
                <p class="k-street__who"><bdi>{{ $seller->f_name }} {{ $seller->l_name }}</bdi>@include('admin-views.vendor.partials._reach')</p>
                <p class="k-street__counts">
                    @if ($seller->status === 'pending')
                        <span>{{ translate('asked_on') }} {{ dateForItsReaders($seller->created_at, 'j F Y') }}</span>
                    @else
                        <a href="{{ route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'product']) }}">{{ translate('products') }}: <b class="k-num">{{ number_format($seller->product_count) }}</b></a>
                        <a href="{{ route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'order']) }}">{{ translate('orders') }}: <b class="k-num">{{ number_format($seller->shipped_orders_count) }}</b></a>
                    @endif
                    @include('admin-views.vendor.partials._markets', ['sells' => $markets[$seller->id] ?? []])
                </p>
                @if ($seller->status === 'pending')
                    <a class="k-btn k-btn--primary k-btn--sm" href="{{ route('admin.vendors.view', $seller->id) }}">{{ translate('look_at_the_request') }}</a>
                @endif
            </div>
        </li>
    @endforeach
</ul>
