{{-- What the shop sent at one side, what the customer shows at the other, and their words between the two. Expects $refund. --}}
@php
    $line = $refund->orderDetails;
    $isProductUnavailable = $refund->product === null;
    $written = json_decode((string) $line->product_details, true);
    $customer = $refund->customer;
    $name = $customer ? trim($customer->f_name . ' ' . $customer->l_name) : translate('Customer_not_found!');
    $hasPhotographs = $refund->images && count($refund->images_full_url) > 0;
@endphp
<section @class(['k-pane k-night k-stage k-came__faces', 'has-no-photographs' => !$hasPhotographs]) aria-label="{{ translate('what_the_customer_sent') }}">
    <figure @class(['k-came__sent', 'is-gone' => $isProductUnavailable])>
        <h2>{{ translate('as_it_left_your_shop') }}</h2>
        <span>
            <img src="{{ getStorageImages(path: $isProductUnavailable ? '' : $refund->product->thumbnail_full_url, type: 'backend-product') }}" alt="">
            <b class="k-num" dir="ltr">× {{ $refund->quantity ?? $line->qty }}</b>
        </span>
        <figcaption>
            @if($isProductUnavailable)
                <b dir="auto">{{ $written['name'] ?? translate('product_name_not_found') }}</b>
                <small>{{ translate('This_product_has_been_deleted') }}</small>
            @else
                <a @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{route('vendor.products.view',[$refund->product->id])}}" @endif dir="auto">{{ $refund->product->nameForItsReader() }}</a>
            @endif
            @if ($refund->orderDetails->variant)<small>{{ translate('variation') }}: <bdi>{{ $line->variant }}</bdi></small>@endif
            @if($refund->orderDetails->digital_file_after_sell)
                @php($downloadPath = $refund->orderDetails->digital_file_after_sell_full_url['path'] ?? null)
                <a class="k-btn k-btn--secondary k-btn--sm {{ $downloadPath ? '' : 'download-path-not-found' }}" href="{{ $downloadPath ?: 'javascript:' }}"><x-k.icon name="download" :size="16" /> {{ translate('download') }}</a>
            @endif
        </figcaption>
    </figure>

    <div @class(['k-came__words', 'is-long' => mb_strlen((string) $refund->refund_reason) > 140])>
        <blockquote dir="auto"><bdi>{{ $refund->refund_reason }}</bdi></blockquote>
        <div class="k-came__who">
            <x-k.avatar :src="$customer ? getStorageImages(path: $customer->image_full_url, type: 'backend-profile') : null" :name="$name" />
            <span>
                <b><bdi>{{ $name }}</bdi></b>
                @if (!$hasPhotographs)<small>{{ translate('no_photographs_came_with_this_request') }}</small>@endif
            </span>
        </div>
    </div>

    @if ($hasPhotographs)
        <div class="k-came__shown">
            <h2>{{ translate('as_the_customer_shows_it') }}</h2>
            <ul class="k-came__prints">
                @foreach ($refund->images_full_url as $key => $photo)
                    <li>
                        <button type="button" data-toggle="modal" data-target="#imgViewModal" data-index="{{ $key }}" aria-label="{{ translate('photograph') }} {{ $key + 1 }}">
                            <img src="{{ getStorageImages(path: $photo,type:'backend-basic') }}" alt="">
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</section>
