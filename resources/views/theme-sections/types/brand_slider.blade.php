{{-- The marks of the brands, on plates of ivory because they were drawn for paper. marquee: a strip that runs past and stands still under a hand. grid: a wall of plates with the names.
     story: a front for each brand. Every one leads to the brand's own page. --}}
@php
    $brands = $__resolver->brands((int) ($s['limit'] ?? 12));
    $brandStyle = $s['style'] ?? 'marquee';
    $brandUrl = fn ($brand) => \Illuminate\Support\Facades\Route::has('brand-products') && $brand->slug
        ? route('brand-products', ['slug' => $brand->slug])
        : route('products', ['brand_id' => $brand->id]);
@endphp
@if ($brands->isNotEmpty())
    @include('theme-sections.partials.heading', ['head' => ['way' => \Illuminate\Support\Facades\Route::has('brands') ? route('brands') : null, 'said' => translate('all_brands')]])
    @if ($brandStyle === 'marquee')
        <div class="ml-marquee">
            <div class="ml-marquee__track" style="--lk-many:{{ $brands->count() }}">
                @foreach ($brands->concat($brands) as $brand)
                    <a href="{{ $brandUrl($brand) }}" class="ml-brand" @if ($loop->index >= $brands->count()) aria-hidden="true" tabindex="-1" @endif>
                        <img {{ sizedPicture(getStorageImages(path: $brand->image_full_url, type: 'brand'), sizes: '160px') }} alt="{{ $brand->name }}" width="160" height="80" loading="lazy" decoding="async">
                    </a>
                @endforeach
            </div>
        </div>
    @else
        <div class="{{ $brandStyle === 'story' ? 'ml-story' : 'ml-brandgrid' }} ml-reveal">
            @foreach ($brands as $brand)
                <a class="{{ $brandStyle === 'story' ? 'ml-storycard' : 'ml-brandcard' }}" href="{{ $brandUrl($brand) }}">
                    <span class="ml-brand"><img {{ sizedPicture(getStorageImages(path: $brand->image_full_url, type: 'brand'), sizes: '160px') }} alt="" width="160" height="80" loading="lazy" decoding="async"></span>
                    <b><bdi>{{ $brand->name }}</bdi></b>
                    @if ($brandStyle === 'story')<small>{{ translate('shop_the_brand') }}</small>@endif
                </a>
            @endforeach
        </div>
    @endif
@endif
