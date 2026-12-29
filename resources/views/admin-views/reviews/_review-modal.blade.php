{{-- One review with everything that belongs to it, read in a window. Both panels open it. --}}
@php
    $isProductUnavailable = $review?->product === null;
    $productDetails = $review?->product;
    if ($isProductUnavailable) {
        $getOrderProduct = $review?->order?->details?->where('product_id', $review['product_id'])?->first()?->product_details ?? null;
        $productDetails = $getOrderProduct ? json_decode($getOrderProduct, true) : null;
    }
@endphp
<x-k.dialog :id="'review-view-for-' . $review['id']" :title="translate('Review') . ' ' . $review->id">
    <div class="modal-body k-letter">
        <div class="k-letter__of">
            <img src="{{ getStorageImages(path: $review?->product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="54" height="64" loading="lazy">
            @if(isset($review?->product))
                <b dir="auto">{{ $review->product->nameForItsReader() }}</b>
            @else
                <b dir="auto" title="{{ translate('Product_has_been_deleted') }}">{{ $productDetails ? $productDetails['name'] : translate('Product_has_been_deleted') }}</b>
            @endif
            <span class="k-stars" style="--k-part:{{ (int) $review->rating * 20 }}%" role="img" aria-label="{{ $review->rating }} / 5"></span>
        </div>

        <div class="k-letter__part">
            <header>
                <img src="{{ getStorageImages(path: $review?->customer?->image_full_url, type: 'backend-profile') }}" alt="" width="30" height="30" loading="lazy">
                <b><bdi>{{ ($review->customer?->f_name || $review->customer?->l_name) ? ($review->customer->f_name . ' ' . $review->customer->l_name) : translate('Customer') }}</bdi></b>
                <time>{{ dateForItsReaders(date: $review->created_at, format: 'j F Y, g:i A') }}</time>
            </header>
            <p dir="auto">{{ $review->comment ?? translate('no_comment_found') }}</p>
            @if(count($review->attachment_full_url) > 0)
                <div class="k-letter__seen">
                    @foreach ($review->attachment_full_url as $img)
                        <a href="{{ getStorageImages(path: $img, type: 'backend-basic') }}" data-lightbox="review_attachment{{ $review['id'] }}"><img src="{{ getStorageImages(path: $img, type: 'backend-basic') }}" alt="{{ translate('image') }}" width="76" height="76" loading="lazy"></a>
                    @endforeach
                </div>
            @endif
        </div>

        @if($review->reply)
            <div class="k-letter__part k-letter__part--back">
                <header>
                    @if($review?->product?->added_by == 'seller')
                        <img src="{{ getStorageImages(path: $review?->product?->seller?->shop?->image_full_url, type: 'shop') }}" alt="" width="30" height="30" loading="lazy">
                        <b><bdi>{{ $review?->product?->seller?->shop?->name ?? translate('Not_found') }}</bdi></b>
                    @else
                        <img src="{{ getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'logo') }}" alt="" width="30" height="30" loading="lazy">
                        <b><bdi>{{ getInHouseShopConfig(key: 'name') }}</bdi></b>
                    @endif
                    <time>{{ dateForItsReaders(date: $review->reply->created_at, format: 'j F Y, g:i A') }}</time>
                </header>
                <p dir="auto">{{ $review->reply->reply_text }}</p>
            </div>
        @endif
    </div>
</x-k.dialog>
