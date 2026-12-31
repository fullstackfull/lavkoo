@use('App\Services\Catalog\FilmOfAProduct')
@use('App\Services\Catalogue\ProductFacts')
@use('App\Services\Catalogue\ProductQuestions')
@use('App\Services\Fulfillment\Support\HtmlSanitizer')
{{-- What is written about it: by the shop, and by those who have it. --}}
@php($film = FilmOfAProduct::addressOf($product->video_url))
@php($facts = app(ProductFacts::class)->of(product: $product))
@php($questions = app(ProductQuestions::class))
@php($asked = $questions->areOn() ? array_map($questions->told(...), $questions->shownOf(productId: $product->id, many: 30)->items()) : null)
<div class="lk-words-of-it">
    <ul class="nav lk-line-of-tabs" role="tablist" data-lk-pill>
        <li role="presentation"><a class="nav-link tab_link active" data-toggle="tab" href="#overview" role="tab" aria-controls="overview">{{ translate('overview') }}</a></li>
        <li role="presentation"><a class="nav-link tab_link" data-toggle="tab" href="#reviews" role="tab" aria-controls="reviews">{{ translate('reviews') }} @if ($overallRating[1] > 0)<bdi>{{ $overallRating[1] }}</bdi>@endif</a></li>
        @if ($asked !== null)
            <li role="presentation"><a class="nav-link tab_link" data-toggle="tab" href="#questions" role="tab" aria-controls="questions">{{ translate('questions') }} @if ($asked !== [])<bdi>{{ count($asked) }}</bdi>@endif</a></li>
        @endif
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="overview" role="tabpanel">
            @includeWhen($facts !== [], 'web-views.products.partials._told')
            @if ($film || $product['details'])
                <div class="lk-telling details-content-wrap">
                    @if ($film)
                        <div class="lk-telling__film"><iframe src="{{ $film }}" title="{{ $product->name }}" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe></div>
                    @endif
                    @if ($product['details'])
                        <h2 class="lk-unseen">{{ translate('Detail_Description') }}</h2>
                        <div class="p-details-description rich-editor-html-content" dir="auto">{!! HtmlSanitizer::ofAnEditor($product['details']) !!}</div>
                    @endif
                </div>
                <button type="button" class="lk-btn is-text see-more-details" hidden aria-expanded="false">{{ translate('see_more') }}</button>
            @elseif ($facts === [])
                <x-lk.empty scene="shelf" :level="3" :title="translate('product_details_not_found')" />
            @endif
        </div>

        <div class="tab-pane fade" id="reviews" role="tabpanel">
            @if (count($product->reviews) == 0 && $productReviews->total() == 0)
                <x-lk.empty scene="star" :level="3" :title="translate('No_review_given_yet')" />
            @elseif ($overallRating[0] > 0)
                <div class="lk-heard">
                    <div class="lk-heard__all">
                        <b><bdi>{{ rtrim(rtrim((string) $overallRating[0], '0'), '.') }}</bdi></b>
                        <x-lk.stars :value="$overallRating[0]" />
                        <span>{{ translate('ratings') }}: <bdi>{{ $productReviews->total() }}</bdi></span>
                    </div>
                    <ol class="lk-heard__spread">
                        @foreach (['excellent', 'good', 'average', 'below_Average', 'poor'] as $place => $word)
                            <li><span>{{ translate($word) }}</span><i style="--share:{{ $overallRating[1] > 0 ? round($rating[$place] / $overallRating[1] * 100, 1) : 0 }}%"></i><bdi>{{ $rating[$place] }}</bdi></li>
                        @endforeach
                    </ol>
                </div>
            @endif
            @if ($productReviews->total() > 2)
                <label class="lk-voices__sort"><span>{{ translate('sort_reviews') }}</span>
                    <x-lk.select><select id="product-review-sort">
                        @foreach (\App\Services\Reviews\ReviewSort::cases() as $sort)
                            <option value="{{ $sort->value }}">{{ $sort->name() }}</option>
                        @endforeach
                    </select></x-lk.select>
                </label>
            @endif
            <div class="lk-voices" id="product-review-list">
                @include('web-views.partials._product-reviews')
            </div>
            @if (count($product->reviews) > 2)
                <button type="button" class="lk-btn is-line view_more_button" data-all="{{ $productReviews->total() }}">{{ translate('view_more') }}</button>
            @endif
        </div>
        @if ($asked !== null)
            <div class="tab-pane fade" id="questions" role="tabpanel">@include('web-views.products.partials._asked')</div>
        @endif
    </div>
</div>
@push('script')
    <script>
        "use strict";
        $(function () {
            /* A long description stands folded, and says so only when there is more of it than is seen. */
            const words = document.querySelector(".details-content-wrap"), more = document.querySelector(".see-more-details"), said = $("#all-msg-container");
            const fold = () => {
                if (!words || !more || more.getAttribute("aria-expanded") === "true" || !words.offsetHeight) return;
                words.classList.remove("active");
                const isLong = words.scrollHeight > 560;
                words.classList.toggle("active", isLong);
                more.hidden = !isLong;
            };
            if (more) more.addEventListener("click", () => {
                const isOpen = words.classList.toggle("active") === false;
                more.setAttribute("aria-expanded", isOpen);
                more.textContent = isOpen ? said.data("afterextend") : said.data("seemore");
                if (!isOpen) words.scrollIntoView({ block: "nearest" });
            });
            fold();
            addEventListener("load", fold);
            @if ($asked !== null)
                if (location.hash === "#questions") $('.tab_link[href="#questions"]').tab("show");
            @endif
            $(document).on("shown.bs.tab", ".tab_link", fold);
        });
    </script>
@endpush
