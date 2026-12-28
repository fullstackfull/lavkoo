{{--
    What one customer said, with what belongs to it: of which product, its photographs, the answer and the place to write one, and whether the shop shows it.
    Expects `review`; `ofOneProduct` leaves the product out, on the page of that product.
--}}
@php
    $ofOneProduct ??= false;
    $isProductUnavailable = $review?->product === null;
    $productDetails = $review?->product;
    if ($isProductUnavailable) {
        $getOrderProduct = $review?->order?->details?->where('product_id', $review['product_id'])?->first()?->product_details ?? null;
        $productDetails = $getOrderProduct ? json_decode($getOrderProduct, true) : null;
    }
@endphp
<article @class(['k-voice', 'is-hidden' => !$review['status']])>
    @unless ($ofOneProduct)
        @if(isset($review?->product))
            <a class="k-voice__of" title="{{ $review->product['name'] }}" href="{{$review['product_id'] ? route('admin.products.view', ['addedBy'=>($review->product->added_by =='seller'?'vendor' : 'in-house'),'id'=>$review->product->id]) : 'javascript:'}}">
                <img src="{{ getStorageImages(path: $review->product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="84" height="100" loading="lazy">
                <span dir="auto">{{ $review->product['name'] }}</span>
            </a>
        @else
            <span class="k-voice__of is-gone" title="{{ translate('Product_has_been_deleted') }}">
                <img src="{{ getStorageImages(path: '', type: 'backend-product') }}" alt="" width="84" height="100" loading="lazy">
                <span dir="auto">{{ $productDetails ? $productDetails['name'] : translate('Product_has_been_deleted') }}</span>
            </span>
        @endif
    @endunless

    <div class="k-voice__said">
        <header>
            @include('admin-views.reviews.partials._stars', ['rating' => $review->rating])
            @if ($review->customer)
                <a href="{{ route('admin.customer.view', [$review['customer_id']]) }}"><img src="{{ getStorageImages(path: $review->customer->image_full_url, type: 'backend-profile') }}" alt="" width="26" height="26" loading="lazy"><bdi>{{ $review->customer->f_name . ' ' . $review->customer->l_name }}</bdi></a>
            @else
                <span>{{ translate('customer_removed') }}</span>
            @endif
            <time datetime="{{ $review->created_at }}">{{ dateForItsReaders(date: $review->created_at, format: 'd M Y') }}</time>
        </header>

        @if ($review->comment)
            <p class="k-voice__words" dir="auto">{{ $review->comment }}</p>
        @else
            <p class="k-voice__words is-none">{{ translate('no_comment_found') }}</p>
        @endif

        @if (count($review->attachment_full_url) > 0)
            <div class="k-voice__seen">
                @foreach ($review->attachment_full_url as $img)
                    <a href="{{ getStorageImages(path: $img, type: 'backend-basic') }}" data-lightbox="review-gallery{{ $review['id'] }}"><img src="{{ getStorageImages(path: $img, type: 'backend-basic') }}" alt="{{ translate('review_image') }}" width="64" height="64" loading="lazy"></a>
                @endforeach
            </div>
        @endif

        @if ($review?->reply?->reply_text)
            <blockquote class="k-voice__answer"><b>{{ translate('Reply') }}</b><p dir="auto">{{ $review->reply->reply_text }}</p></blockquote>
        @endif

        @if(isset($review->product) && $review?->product?->added_by == 'admin' && isset($review->customer))
            <div class="collapse k-voice__write" id="review-update-for-{{ $review['id'] }}">
                <form method="POST" action="{{ route('admin.reviews.add-review-reply') }}">
                    @csrf
                    <input type="hidden" name="review_id" value="{{ $review['id'] }}">
                    <label class="form-group k-field"><span class="k-field__label">{{ translate('Reply') }}</span>
                        <textarea class="form-control k-textarea" rows="3" name="reply_text" dir="auto" data-maxlength="250" placeholder="{{ translate('Write_the_reply_of_the_product_review') }}">{{ $review?->reply?->reply_text ?? '' }}</textarea>
                        <span class="text-body-light k-field__hint k-num"></span>
                    </label>
                    <button type="submit" class="k-btn k-btn--primary">{{ $review?->reply?->reply_text ? translate('Update') : translate('submit') }}</button>
                </form>
            </div>
        @endif
    </div>

    <div class="k-voice__do">
        <form action="{{ route('admin.reviews.status') }}" method="post" id="reviews-status{{ $review['id'] }}-form" class="no-reload-form">
            @csrf
            <input type="hidden" name="id" value="{{ $review['id'] }}">
            <label class="switcher" for="reviews-status{{ $review['id'] }}" title="{{ translate('status') }}">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" aria-label="{{ translate('status') }}"
                       id="reviews-status{{ $review['id'] }}"
                       {{ $review['status'] == 1 ? 'checked' : '' }}
                       data-modal-type="input-change-form"
                       data-modal-form="#reviews-status{{ $review['id'] }}-form"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/customer-reviews-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/customer-reviews-off.png') }}"
                       data-on-title="{{ translate('Want_to_Turn_ON_Customer_Reviews') . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                       data-off-title="{{ translate('Want_to_Turn_OFF_Customer_Reviews') . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                       data-on-message="<p>{{ translate('if_enabled_anyone_can_see_this_review_on_the_user_website_and_customer_app') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_this_review_will_be_hidden_from_the_user_website_and_customer_app') }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
        </form>
        @if(isset($review->product) && $review?->product?->added_by == 'admin')
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-bs-toggle="collapse" data-bs-target="#review-update-for-{{ $review['id'] }}" aria-expanded="false" @disabled($review->customer === null)><x-k.icon :name="$review?->reply ? 'edit' : 'message'" :size="15" /> {{ $review?->reply ? translate('edit') : translate('Reply') }}</button>
        @elseif($review?->product?->added_by == 'seller')
            <small title="{{ translate('Admin_can_not_reply_to_vendor_product_review') }}">{{ translate('the_reply_is_with') }} <b><bdi>{{ $review->product->seller?->shop?->name ?? translate('vendor') }}</bdi></b></small>
        @else
            <small>{{ translate('product_not_found') }}</small>
        @endif
        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('View') }}" aria-label="{{ translate('View') }}" data-bs-toggle="modal" data-bs-target="#review-view-for-{{ $review['id'] }}"><x-k.icon name="eye" :size="16" /></button>
    </div>
</article>
