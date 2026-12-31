{{-- One article in a list. `$as` is how it stands: lead (the first story), tall, wide, row (picture beside the words) or rank (a place in the order of the most read, in `$place`). --}}
@php($as ??= 'tall')
@php($firstWords = Str::limit(\Modules\Blog\app\Services\Frontend\FrontendBlogService::plainText($blogItem?->description), 190))
@php($way = route($blogDetailsRoute, ['slug' => $blogItem?->slug, ...$blogKeeps]))
<article class="lk-tale is-{{ $as }}">
    @if ($as === 'rank')<b class="lk-tale__place" aria-hidden="true">{{ $place }}</b>@endif
    <div class="lk-tale__picture">
        @if (($blogItem?->thumbnail_full_url['status'] ?? 404) == 200)
            <img {{ sizedPicture(getStorageImages(path: $blogItem?->thumbnail_full_url, type: 'wide-banner'), sizes: '(max-width: 767.98px) 100vw, 800px') }} alt="" width="800" height="500" @if ($as === 'lead') fetchpriority="high" @else loading="lazy" @endif decoding="async">
        @else
            <x-lk.drawn :seed="(int) $blogItem?->id" />
        @endif
    </div>
    <div class="lk-tale__said">
        @if ($blogItem?->category?->name)
            <a class="lk-tale__of" href="{{ route($blogListRoute, ['category' => $blogItem->category->name, ...$blogKeeps]) }}">{{ $blogItem->category->name }}</a>
        @endif
        <h2><a href="{{ $way }}"><bdi dir="{{ directionOfWords(words: $blogItem?->title) }}">{{ $blogItem?->title }}</bdi></a></h2>
        @if ($as === 'lead')<p class="lk-tale__first"><bdi dir="{{ directionOfWords(words: $firstWords) }}">{{ $firstWords }}</bdi></p>@endif
        <p class="lk-tale__by">
            @if ($blogItem?->writer)<a href="{{ route($blogListRoute, ['writer' => $blogItem->writer, ...$blogKeeps]) }}">{{ $blogItem->writer }}</a>@endif
            <time datetime="{{ $blogItem->publish_date->toDateString() }}">{{ $blogItem->publish_date->diffForHumans() }}</time>
            @if ($as === 'rank')
                <span>{{ translate('times_it_was_read') }} <b>{{ $blogItem->click_count }}</b></span>
            @else
                <span>{{ translate('it_is_read_in') }} {{ countOf(of: 'minute', count: \Modules\Blog\app\Services\Frontend\FrontendBlogService::minutesToRead($blogItem?->description)) }}</span>
            @endif
        </p>
    </div>
</article>
