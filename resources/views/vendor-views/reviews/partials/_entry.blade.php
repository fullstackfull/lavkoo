{{-- What one customer wrote in the visitors' book: the words largest, then who wrote them and of what, and the answer of the shop with the place to write it. Expects $review, $vendorReviewReplyStatus, $isWaiting. --}}
@php
    $said = trim((string) $review->comment);
    $answer = $review->reply?->reply_text;
    $customerName = $review->customer ? trim($review->customer->f_name . ' ' . $review->customer->l_name) : translate('customer_removed');
    $mayAnswer = $vendorReviewReplyStatus && $review->customer;
@endphp
<article class="k-entry" id="review-{{ $review['id'] }}">
    <header>
        <span class="k-stars" style="--k-part:{{ (int) $review->rating * 20 }}%" role="img" aria-label="{{ translate('stars') }}: {{ (int) $review->rating }}"></span>
        <time datetime="{{ $review->created_at }}">{{ dateForItsReaders(date: $review->created_at, format: 'j F Y') }}</time>
        <form action="{{ route('vendor.reviews.update-status', [$review['id'], $review->status ? 0 : 1]) }}" method="post" id="reviews-status{{ $review['id'] }}-form" class="reviews_status_form">
            @csrf
            <span class="k-entry__hidden">{{ translate('hidden_from_the_shop') }}</span>
            <label class="switcher" data-k-tip="{{ translate('shown_in_the_shop') }}">
                <input type="checkbox" class="switcher_input toggle-switch-message" id="reviews-status{{ $review['id'] }}" {{ $review->status ? 'checked' : '' }}
                       aria-label="{{ translate('shown_in_the_shop') }}: {{ translate('review') }} {{ $review->id }}"
                       data-modal-id="toggle-status-modal"
                       data-toggle-id="reviews-status{{ $review['id'] }}"
                       data-on-title="{{ asked(translate('show_this_review_in_the_shop')) }}"
                       data-off-title="{{ asked(translate('hide_this_review_from_the_shop')) }}"
                       data-on-message="<p>{{ translate('if_enabled_anyone_can_see_this_review_on_the_user_website_and_customer_app') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_this_review_will_be_hidden_from_the_user_website_and_customer_app') }}</p>">
                <span class="switcher_control"></span>
            </label>
        </form>
    </header>

    <blockquote dir="auto" @class(['is-none' => $said === ''])>{{ $said !== '' ? $said : translate('left_stars_and_no_words') }}</blockquote>

    @if (count($review->attachment_full_url) > 0)
        <div class="k-entry__seen">
            @foreach ($review->attachment_full_url as $img)
                <a href="{{ getStorageImages(path: $img, type: 'backend-basic') }}" data-lightbox="mygallery{{ $review['id'] }}"><img src="{{ getStorageImages(path: $img, type: 'backend-basic') }}" alt="{{ translate('review_image') }}" width="84" height="100" loading="lazy"></a>
            @endforeach
        </div>
    @endif

    <footer>
        <span class="k-entry__who"><x-k.avatar :name="$customerName" :src="$review->customer?->image ? getStorageImages(path: $review->customer->image_full_url, type: 'backend-profile') : null" /><b dir="auto">{{ $customerName }}</b></span>
        <a class="k-entry__of" @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$review['product_id']]) }}" @endif><img src="{{ getStorageImages(path: $review->product['thumbnail_full_url'], type: 'backend-product') }}" alt="" width="34" height="42" loading="lazy"><span dir="auto">{{ $review->product->nameForItsReader() }}</span></a>
        @if ($review['order_id'])<a class="k-entry__order" href="{{ route('vendor.orders.details', [$review['order_id']]) }}">{{ translate('order_no') }} <span class="k-num">{{ $review['order_id'] }}</span></a>@endif
        <span class="k-entry__no">{{ translate('review') }} <span class="k-num">{{ $review->id }}</span></span>
    </footer>

    @if ($answer)
        <div class="k-entry__answer"><b>{{ translate('your_answer') }}</b> <time datetime="{{ $review->reply->created_at }}">{{ dateForItsReaders(date: $review->reply->created_at, format: 'j F Y') }}</time><p dir="auto">{{ $answer }}</p></div>
    @endif

    @if ($mayAnswer)
        <details class="k-entry__write" id="review-update-for-{{ $review['id'] }}" @if ($isWaiting && $loop->first) open @endif>
            <summary><x-k.icon :name="$answer ? 'edit' : 'message'" :size="16" /> {{ $answer ? translate('change_your_answer') : translate('answer_this_review') }}</summary>
            <form method="POST" action="{{ route('vendor.reviews.add-review-reply') }}">
                @csrf
                <input type="hidden" name="review_id" value="{{ $review['id'] }}">
                <textarea class="k-textarea" rows="3" name="reply_text" dir="auto" required aria-label="{{ translate('Write_the_reply_of_the_product_review') }}" placeholder="{{ translate('Write_the_reply_of_the_product_review') }}">{{ $answer }}</textarea>
                <p>{{ translate('everybody_who_reads_the_review_reads_your_answer') }}</p>
                <button type="submit" class="k-btn k-btn--primary">{{ $answer ? translate('Update') : translate('publish_the_answer') }}</button>
            </form>
        </details>
    @endif
</article>
