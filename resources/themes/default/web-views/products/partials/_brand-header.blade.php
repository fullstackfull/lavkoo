{{-- The head of a brand: its own plate, hung as a sign in the evening, and the departments its products really stand in (BrandPageService), so none of them leads to an empty list. --}}
@php
    $__brand = $brandPageHeader['brand'];
    $__banner = $brandPageHeader['banner'] ?? null;
    $__departments = $brandPageHeader['categories'] ?? collect();
    $__now = $brandPageHeader['activeCategoryId'] ?? null;
@endphp
<header @class(['lk-nameplate', 'has-photo' => $__banner]) data-lk-scheme="dark">
    @if ($__banner)
        <span class="lk-nameplate__photo"><img loading="eager" fetchpriority="high" width="1200" height="400" {{ sizedPicture(getStorageImages(path: $__banner->photo_full_url, type: 'banner'), sizes: '(max-width: 767.98px) 100vw, 1200px') }} alt=""></span>
    @endif
    <span class="lk-nameplate__plate"><img {{ sizedPicture(getStorageImages(path: $__brand->image_full_url, type: 'brand'), sizes: '220px') }} alt="" width="220" height="220"></span>
    <div class="lk-nameplate__said">
        <x-lk.trail :to="[translate('brands') => route('brands'), $__brand['name'] => null]" />
        <h1 class="lk-dept__name" dir="auto">{{ $__brand['name'] }}</h1>
        @if ($__departments->isNotEmpty())
            <nav class="lk-chips" aria-label="{{ translate('categories') }}">
                <x-lk.chip :href="route('brand-products', ['slug' => $__brand->wordInItsAddress()])" :on="!$__now">{{ translate('all') }}</x-lk.chip>
                @foreach ($__departments as $__department)
                    <x-lk.chip :href="route('brand-products', ['slug' => $__brand->wordInItsAddress(), 'category_ids' => [$__department['id']]])" :on="$__now === (int) $__department['id']" :count="$__department['products_count']"><bdi>{{ $__department['name'] }}</bdi></x-lk.chip>
                @endforeach
            </nav>
        @endif
    </div>
</header>
