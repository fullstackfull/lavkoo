{{-- What one customer said of this product, and what the shop says to it. Expects `review` and `vendorReviewReplyStatus`. --}}
@php($asks = Session::get('direction') === 'rtl' ? '؟' : '?')
<article @class(['k-voice', 'is-hidden' => !$review['status']])>
    <div class="k-voice__said">
        <header>
            @include('admin-views.reviews.partials._stars', ['rating' => $review->rating])
            <span class="k-voice__who" title="{{ $review->customer->email }}"><img src="{{ getStorageImages(path: $review->customer->image_full_url, type: 'backend-profile') }}" alt="" width="26" height="26" loading="lazy"><bdi>{{ $review->customer['f_name'] . ' ' . $review->customer['l_name'] }}</bdi></span>
            <time datetime="{{ $review->created_at }}">{{ dateForItsReaders(date: $review->created_at, format: 'd M Y') }}</time>
        </header>

        <p @class(['k-voice__words', 'is-none' => !$review->comment]) dir="auto">{{ $review->comment ?: translate('no_comment_found') }}</p>

        @if (count($review->attachment_full_url) > 0)
            <div class="k-voice__seen">
                @foreach ($review->attachment_full_url as $img)
                    <a href="{{ getStorageImages(path: $img, type: 'backend-basic') }}" data-lightbox="review-gallery{{ $review['id'] }}"><img src="{{ getStorageImages(path: $img, type: 'backend-basic') }}" alt="{{ translate('review_image') }}" width="64" height="64" loading="lazy"></a>
                @endforeach
            </div>
        @endif

        @if ($vendorReviewReplyStatus)
            @if ($review?->reply?->reply_text)
                <blockquote class="k-voice__answer"><b>{{ translate('your_answer') }}</b><p dir="auto">{{ $review->reply->reply_text }}</p></blockquote>
            @endif
            <div class="collapse k-voice__write" id="review-update-for-{{ $review['id'] }}">
                <form method="POST" action="{{ route('vendor.reviews.add-review-reply') }}">
                    @csrf
                    <input type="hidden" name="review_id" value="{{ $review['id'] }}">
                    <label class="form-group k-field"><span class="k-field__label">{{ translate('your_answer') }}</span>
                        <textarea class="form-control k-textarea" rows="3" name="reply_text" dir="auto" placeholder="{{ translate('Write_the_reply_of_the_product_review') }}">{{ $review?->reply?->reply_text ?? '' }}</textarea>
                    </label>
                    <button type="submit" class="k-btn k-btn--primary">{{ $review?->reply?->reply_text ? translate('save_the_answer') : translate('send_the_answer') }}</button>
                </form>
            </div>
        @endif
    </div>

    <div class="k-voice__do">
        <form action="{{ route('vendor.reviews.update-status', [$review['id'], $review->status ? 0 : 1]) }}" method="post" id="reviews-status{{ $review['id'] }}-form">
            @csrf
            <label class="switcher" title="{{ translate('customers_see_it') }}">
                <input type="checkbox" class="switcher_input toggle-switch-message" name="status" aria-label="{{ translate('customers_see_it') }}"
                       id="reviews-status{{ $review['id'] }}" value="1"
                       {{ $review['status'] == 1 ? 'checked' : '' }}
                       data-modal-id="toggle-status-modal"
                       data-toggle-id="reviews-status{{ $review['id'] }}"
                       data-on-title="{{ translate('Want_to_Turn_ON_Customer_Reviews') . $asks }}"
                       data-off-title="{{ translate('Want_to_Turn_OFF_Customer_Reviews') . $asks }}"
                       data-on-message="<p>{{ translate('if_enabled_anyone_can_see_this_review_on_the_user_website_and_customer_app') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_this_review_will_be_hidden_from_the_user_website_and_customer_app') }}</p>">
                <span class="switcher_control"></span>
            </label>
        </form>
        @if ($vendorReviewReplyStatus)
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-toggle="collapse" data-target="#review-update-for-{{ $review['id'] }}" aria-expanded="false"><x-k.icon :name="$review?->reply ? 'edit' : 'message'" :size="15" /> {{ $review?->reply ? translate('edit') : translate('Reply') }}</button>
        @endif
        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('View') }}" aria-label="{{ translate('View') }}" data-toggle="modal" data-target="#review-view-for-{{ $review['id'] }}"><x-k.icon name="eye" :size="16" /></button>
    </div>
</article>
