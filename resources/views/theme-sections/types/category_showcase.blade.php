{{-- One category as its own block: its page banner, its sub-categories and its products, those filed under it included. The banner is the same row the category page shows, so editing it
     in Banner Setup or on the category form changes both. --}}
@if ($showcase)
    @php
        $categoryUrl = $viewAllUrl ?: route('products', ['category_id' => $showcase['category']->id]);
        $showcaseRail = ($s['style'] ?? 'rail') !== 'grid';
        $showcaseId = 'ml-showcase-' . ($__section['id'] ?? $loop->index);
        $banner = $showcase['banner'];
        $says = $banner && (!empty($banner['title']) || !empty($banner['subtitle']) || !empty($banner['button_text']));
    @endphp
    @if ($banner)
        {{-- Shown whole, at the artwork's own proportions: a banner is designed art, and cropping it to a fixed band cuts the merchant's own words off. --}}
        <a class="ml-showcase__banner ml-reveal" href="{{ $banner['link'] ?: $categoryUrl }}" @if (!$says) aria-label="{{ $showcase['category']->name }}" @endif>
            @include('theme-sections.partials.picture', ['card' => ['image' => $banner['image'] ?: $__placeholder, 'image_mobile' => $banner['image_mobile'] ?? null, 'title' => $banner['title'] ?? $showcase['category']->name], 'section' => []])
            @if ($says)
                <span class="ml-showcase__words">
                    @if (!empty($banner['title']))<b>{{ $banner['title'] }}</b>@endif
                    @if (!empty($banner['subtitle']))<span>{{ $banner['subtitle'] }}</span>@endif
                    @if (!empty($banner['button_text']))<span class="ml-btn">{{ $banner['button_text'] }}</span>@endif
                </span>
            @endif
        </a>
    @endif

    @include('theme-sections.partials.heading', ['head' => [
        'title' => $showcase['category']->name,
        'way' => ($s['view_all'] ?? true) ? $categoryUrl : null,
        'row' => $showcaseRail && $showcase['products']->isNotEmpty() ? $showcaseId : null,
    ]])

    @if ($showcase['sub_categories']->isNotEmpty())
        <div class="ml-cat-chips ml-chips ml-reveal">
            @foreach ($showcase['sub_categories'] as $subCategory)
                <a class="ml-chip" href="{{ route('products', ['category_id' => $subCategory->id]) }}"><span>{{ $subCategory->name }}</span></a>
            @endforeach
        </div>
    @endif

    @if ($showcase['products']->isNotEmpty())
        @include('theme-sections.partials.shelf', ['rail' => $showcaseRail, 'id' => $showcaseId, 'products' => $showcase['products']])
    @endif
@endif
