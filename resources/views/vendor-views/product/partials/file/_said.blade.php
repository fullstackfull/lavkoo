{{-- What customers say of it: how the stars spread, then the words, each with the shop's answer or the place to write one. --}}
@php
    $total = $product->reviews->whereNull('delivery_man_id')->count();
    $mean = count($product->rating) > 0 ? (float) $product->rating[0]->average : 0;
    $vendorReviewReplyStatus = getWebConfig('vendor_review_reply_status') ?? 0;
@endphp
<section class="k-file__said" aria-label="{{ translate('customer_reviews') }}">
    <h2 class="k-title">{{ translate('what_customers_say_of_it') }} <span class="k-num">{{ number_format($total) }}</span></h2>
    @if ($total > 0)
        <div class="k-spread">
            <div class="k-spread__mean"><strong class="k-num">{{ sprintf('%.1f', $mean) }}</strong>@include('admin-views.reviews.partials._stars', ['rating' => $mean])</div>
            <ol class="k-spread__bars">
                @foreach ([5, 4, 3, 2, 1] as $star)
                    @php($many = getRatingCount($product['id'], $star))
                    <li><span class="k-num">{{ $star }}</span><i style="--k-part:{{ round($many / $total * 100, 1) }}%"></i><span class="k-num">{{ number_format($many) }}</span></li>
                @endforeach
            </ol>
        </div>
    @endif
    <div class="k-voices">
        @foreach ($reviews as $review)
            @if (isset($review->customer))
                @include('vendor-views.product.partials.file._voice')
            @endif
            @include('admin-views.reviews._review-modal', ['review' => $review])
        @endforeach
    </div>
    <div>{!! $reviews->links() !!}</div>

    @if (count($reviews) == 0)
        <x-k.empty scene="star" :title="translate('no_review_found')" :text="translate('what_a_customer_writes_of_it_stands_here_and_you_can_answer')" />
    @endif
</section>
