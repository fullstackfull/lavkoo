{{-- What customers say of it: how the stars spread, then the words. --}}
@php
    $total = $product->reviews->whereNull('delivery_man_id')->count();
    $stars = array_combine([5, 4, 3, 2, 1], array_map(static fn (int $star): int => getRatingCount($product['id'], $star), [5, 4, 3, 2, 1]));
@endphp
<section class="k-file__said" aria-label="{{ translate('reviews') }}">
    <h2 class="k-title">{{ translate('customer_reviews') }} <span class="k-num">{{ number_format($total) }}</span></h2>
    @if ($total > 0)
        <div class="k-spread">
            <div class="k-spread__mean"><strong class="k-num">{{ count($product->rating) > 0 ? sprintf('%.1f', $product->rating[0]->average) : 0 }}</strong>@include('admin-views.reviews.partials._stars', ['rating' => count($product->rating) > 0 ? $product->rating[0]->average : 0])</div>
            <ol class="k-spread__bars">
                @foreach ($stars as $star => $many)
                    <li><span class="k-num">{{ $star }}</span><i style="--k-part:{{ round($many / $total * 100, 1) }}%"></i><span class="k-num">{{ number_format($many) }}</span></li>
                @endforeach
            </ol>
        </div>
    @endif
    <div class="k-voices">
        @foreach ($reviews as $key => $review)
            @if (isset($review->customer))
                @include('admin-views.reviews.partials._voice', ['ofOneProduct' => true])
            @endif
            @include("admin-views.reviews._review-modal", ['review' => $review])
        @endforeach
    </div>
    <div>{!! $reviews->links() !!}</div>

    @if (count($reviews) == 0)
        <x-k.empty scene="star" :title="translate('no_review_found')" />
    @endif
</section>
