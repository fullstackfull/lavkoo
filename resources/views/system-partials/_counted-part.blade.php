{{-- What a part of a page that no theme arranges says of itself while the shop follows its products. $part one of WayToTheBasket::PARTS --}}
@if (app(\App\Services\Analytics\WayToTheBasket::class)->isFollowed()) data-analytics-view="section_viewed" data-analytics-type="theme_section" data-analytics-id="{{ $part }}" @endif
