{{-- The head of a list on one half and its campaign on the other. The picture is the merchant's own, or the banner the department or the brand has. --}}
@php
    $__brand = $brandPageHeader['brand'] ?? null;
    $__department = $__brand ? null : ($categoryPageHeader['category'] ?? null);
    $__banner = $__brand ? ($brandPageHeader['banner'] ?? null) : ($categoryPageHeader['banner'] ?? null);
    $__title = $__brand['name'] ?? $__department['name'] ?? $pageTitleContent;
    $__words = $text ?: (string) $__banner?->said('sub_title');
    $__hasPicture = !empty($campaign['image']) || !empty($campaign['image_mobile']);
    $__link = $campaign['link'] ?? null;
    $__tag = $__hasPicture && $__link ? 'a' : 'div';
@endphp
<header class="lk-head @if ($__hasPicture || $__banner) has-picture @endif" dir="{{ session('direction') }}">
    <div class="lk-head__words">
        <h1>{{ $__title }}</h1>
        @if ($__words)
            <p>{{ $__words }}</p>
        @endif
        @if (!$__brand && ($categoryPageHeader['subCategories'] ?? collect())->isNotEmpty())
            <nav class="lk-head__parts" aria-label="{{ translate('sub_categories') }}">
                @foreach ($categoryPageHeader['subCategories'] as $__part)
                    @php($__icon = category_icon_url($__part))
                    <a href="{{ route('category-products', ['slug' => $__part->wordInItsAddress()]) }}">
                        <span class="lk-head__icon">@if ($__icon)<img loading="lazy" src="{{ $__icon }}" alt="" width="56" height="56">@else<span aria-hidden="true">{{ mb_substr(trim((string) $__part['name']), 0, 1) }}</span>@endif</span>
                        <span>{{ $__part['name'] }}</span>
                    </a>
                @endforeach
            </nav>
        @elseif ($__brand && ($brandPageHeader['categories'] ?? collect())->isNotEmpty())
            <nav class="lk-head__chips" aria-label="{{ translate('categories') }}">
                <a href="{{ route('brand-products', ['slug' => $__brand->wordInItsAddress()]) }}" @if (empty($brandPageHeader['activeCategoryId'])) aria-current="true" @endif>{{ translate('all') }}</a>
                @foreach ($brandPageHeader['categories'] as $__part)
                    <a href="{{ route('brand-products', ['slug' => $__brand->wordInItsAddress(), 'category_ids' => [$__part['id']]]) }}" @if (($brandPageHeader['activeCategoryId'] ?? null) === (int) $__part['id']) aria-current="true" @endif>{{ $__part['name'] }}</a>
                @endforeach
            </nav>
        @endif
    </div>
    @if ($__hasPicture)
        <{{ $__tag }} class="lk-head__picture" @if ($__tag === 'a') href="{{ $__link }}" @endif>@include('theme-sections.partials.picture', ['card' => $campaign, 'loading' => 'eager'])</{{ $__tag }}>
    @elseif ($__banner)
        <div class="lk-head__picture"><img loading="eager" fetchpriority="high" {{ sizedPicture(getStorageImages(path: $__banner->photo_full_url, type: 'banner'), sizes: '(max-width: 767.98px) 100vw, 1200px') }} alt="{{ $__banner['title'] ?: $__title }}"></div>
    @endif
</header>
