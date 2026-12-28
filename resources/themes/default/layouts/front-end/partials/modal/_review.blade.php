@php
    $__written = $order_details->reviewData ?? null;
    $__stars = [1 => 'poor', 2 => 'average', 3 => 'good', 4 => 'very_Good', 5 => 'excellent'];
    $rating = (int) ($__written?->rating ?? 0);
@endphp
<x-lk.area name="voices" />
<div class="modal fade lk-rises" id="submitReviewModal{{ $id }}" tabindex="-1" role="dialog" aria-labelledby="submitReviewModalLabel{{ $id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="lk-window__head">
                <div><h2 class="lk-window__title" id="submitReviewModalLabel{{ $id }}">{{ translate($__written ? 'update_review' : 'submit_a_review') }}</h2></div>
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
            </div>
            <form action="{{route('review.store')}}" method="post" enctype="multipart/form-data" class="form-advance-validation form-advance-file-validation non-ajax-form-validate lk-window__body lk-review" novalidate="novalidate">
                @csrf
                <input name="product_id" value="{{ $order_details->product_id }}" hidden>
                <input name="order_id" value="{{ $order_details->order_id }}" hidden>
                <input name="review_id" value="{{ $__written?->id }}" hidden>
                @if (isset($order_details->product))
                    <div class="lk-review__what">
                        <img class="get-view-by-onclick" data-link="{{ route('product', $order_details->product['slug']) }}" src="{{ getStorageImages(path: $order_details->product->thumbnail_full_url, type: 'product') }}" alt="" width="72" height="86" loading="lazy">
                        <div>
                            <a dir="auto" href="{{ route('product', [$order_details->product['slug']]) }}">{{ $order_details->product['name'] }}</a>
                            <p>
                                @if ($order_details->variant)<span>{{ translate('variant') }}: <bdi>{{ $order_details->variant }}</bdi></span>@endif
                                <span>{{ translate('qty') }}: <bdi>{{ $order_details->qty }}</bdi></span>
                                <span>{{ translate('price') }}: <bdi>{{ webCurrencyConverter(amount: $order_details->price) }}</bdi></span>
                                @if ($order_details->product->discount > 0)
                                    <span>{{ translate('discount') }}: <bdi dir="ltr">
                                        @if ($order_details->product->discount_type == 'percent')
                                            {{ round($order_details->product->discount) }}%
                                        @elseif ($order_details->product->discount_type =='flat')
                                            {{ webCurrencyConverter(amount: $order_details->product->discount) }}
                                        @endif
                                    </bdi></span>
                                @endif
                            </p>
                        </div>
                    </div>
                @else
                    <x-lk.notice>{{ translate('no_product_found') }}</x-lk.notice>
                @endif

                <fieldset class="star-rating-form lk-rate">
                    <legend>{{ translate('rate_the_quality') }}</legend>
                    <input class="rating" name="rating" value="{{ $__written?->rating }}" hidden>
                    <div class="lk-rate__line">
                        @foreach ($__stars as $index => $word)
                            <input type="radio" id="st-{{ $id }}-{{ $index }}" value="{{ $index }}" name="star-radio" autocomplete="off" aria-label="{{ $index }} / 5, {{ translate($word) }}" @checked($rating === $index)>
                            <label for="st-{{ $id }}-{{ $index }}" aria-hidden="true"></label>
                        @endforeach
                    </div>
                    <output id="result" class="lk-rate__word">{{ $rating ? translate($__stars[$rating]) : '' }}</output>
                </fieldset>

                <x-lk.field :label="translate('have_thoughts_to_share')" for="review-comment-{{ $id }}">
                    <textarea rows="4" id="review-comment-{{ $id }}" name="comment" placeholder="{{ translate('best_product,_highly_recommended') }}" required>{{ $__written?->comment ?? '' }}</textarea>
                </x-lk.field>

                <div class="lk-review__photos">
                    <b>{{ translate('upload_images') }}</b>
                    <div class="coba_review" data-picture="review_photo">
                        @if ($order_details?->reviewData && $order_details?->reviewData?->attachment_full_url && count($order_details->reviewData->attachment_full_url) > 0)
                            @foreach ($order_details->reviewData->attachment_full_url as $key => $attachment)
                                <div class="lk-review__photo img_row{{ $key }}">
                                    <img src="{{ getStorageImages(path: $attachment, type: 'product') }}" alt="" width="84" height="100" loading="lazy">
                                    <button type="button" class="remove-img-row-by-key" data-key="{{ $key }}" data-review-id="{{ $order_details->reviewData->id }}" data-photo="{{ $attachment['key'] }}" data-route="{{ route('delete-review-image') }}" aria-label="{{ translate('delete') }}"><x-lk.icon name="close" size="16" /></button>
                                </div>
                            @endforeach
                        @endif
                    </div>
                    <div class="upload_images_area">
                        <div class="filearray"></div>
                        <div class="selected-files-container"></div>
                        <label class="lk-review__more">
                            <x-lk.icon name="camera" size="24" /><span class="lk-unseen">{{ translate('upload_images') }}</span>
                            <input type="file" data-picture="review_photo" class="reviewFilesValue" data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('image_is_required') }}" multiple accept="{{ getFileUploadFormats() }}">
                        </label>
                    </div>
                    <x-media-guide for="review_photo" />
                </div>
                <button type="submit" class="lk-btn is-main is-wide">{{ translate($__written ? 'update_review' : 'submit_a_review') }}</button>
            </form>
        </div>
    </div>
</div>
@pushOnce('script', 'lk-rate')
    <span id="get-status-text" hidden data-poor="{{ translate('poor') }}" data-average="{{ translate('average') }}" data-good="{{ translate('good') }}" data-great="{{ translate('very_Good') }}" data-excellent="{{ translate('excellent') }}"></span>
    <script>
        'use strict';
        /* Several products of an order are reviewed on one page, each in a window of its own: what is chosen in one stays there. */
        $(document).on("change", ".star-rating-form input[name='star-radio']", function () {
            const form = $(this).closest(".star-rating-form"), words = $("#get-status-text");
            form.find("input[name=rating]").val(this.value);
            form.find("#result").text([words.data("poor"), words.data("average"), words.data("good"), words.data("great"), words.data("excellent")][this.value - 1]);
        });
    </script>
@endPushOnce
