{{-- The head of a department: its name, large, and what stands under it as arches on one shelf. Its photograph, or the nearest ancestor's, fades into the page. Both come from CategoryPageService. --}}
@php
    $__department = $categoryPageHeader['category'] ?? null;
    $__banner = $categoryPageHeader['banner'] ?? null;
    $__parts = $categoryPageHeader['subCategories'] ?? collect();
@endphp
@if ($__department)
    @php
        $__above = $__department['parent_id'] ? \App\Models\Category::with('parent')->find($__department['parent_id']) : null;
        $__way = [translate('categories') => route('categories')];
        foreach (array_filter([$__above?->parent, $__above]) as $__one) {
            $__way[$__one['name']] = route('category-products', ['slug' => $__one->wordInItsAddress()]);
        }
        $__own = category_icon_url($__department);
    @endphp
    <header @class(['lk-dept', 'has-photo' => $__banner])>
        @if ($__banner)
            <span class="lk-dept__photo"><img loading="eager" fetchpriority="high" width="1200" height="400" {{ sizedPicture(getStorageImages(path: $__banner->photo_full_url, type: 'banner'), sizes: '(max-width: 767.98px) 100vw, 1200px') }} alt=""></span>
        @endif
        <div class="lk-dept__said">
            <x-lk.trail :to="$__way + [$__department['name'] => null]" />
            <h1 class="lk-dept__name" dir="auto">{{ $__department['name'] }}</h1>
            @if ($__banner?->said('title') || $__banner?->said('sub_title'))
                <p class="lk-dept__text" dir="auto">{{ implode(' ', array_filter([$__banner->said('title'), $__banner->said('sub_title')])) }}</p>
            @endif
        </div>
        @if (!$__banner && $__own)
            <x-lk.arch class="lk-dept__own" :src="$__own" :width="320" :height="400" early />
        @endif
        @if ($__parts->isNotEmpty())
            <nav class="lk-shelf" aria-label="{{ translate('sub_categories') }}">
                @foreach ($__parts as $__part)
                    @php($__icon = category_icon_url($__part))
                    <a class="lk-shelf__one" href="{{ route('category-products', ['slug' => $__part->wordInItsAddress()]) }}">
                        @if ($__icon)<x-lk.arch :src="$__icon" :width="200" :height="250" />@else<span class="lk-arch is-letter" aria-hidden="true">{{ mb_substr(trim((string) $__part['name']), 0, 1) }}</span>@endif
                        <span dir="auto">{{ $__part['name'] }}</span>
                    </a>
                @endforeach
            </nav>
        @endif
    </header>
@endif
