{{-- The newest articles. `cards`: beside each other; `list`: lines to read down, for when the headline is the thing; `featured`: the newest one large, the others a list beside it. --}}
@php $postStyle = $s['style'] ?? 'cards'; @endphp
@include('theme-sections.partials.heading', ['head' => ['title' => translate('from_the_blog'), 'way' => ($s['view_all'] ?? true) ? $viewAllUrl : null]])
<div class="ml-posts {{ $postStyle === 'cards' ? 'ml-grid' : 'ml-posts--' . $postStyle }} {{ count($posts) < 3 ? 'is-few' : '' }}">
    @foreach ($posts as $post)
        @php
            $postUrl = \Illuminate\Support\Facades\Route::has('frontend.blog.details') && $post->slug ? route('frontend.blog.details', ['slug' => $post->slug]) : url('/');
        @endphp
        <a class="ml-post ml-reveal {{ $postStyle === 'featured' && $loop->first ? 'is-lead' : '' }}" data-delay="{{ $loop->index % 6 }}" href="{{ $postUrl }}">
            <span class="ml-post__thumb">@if (($post->thumbnail_full_url['status'] ?? null) == 200)<img {{ sizedPicture($post->thumbnail_full_url['path'], sizes: 'auto, (max-width: 767.98px) 100vw, 800px') }} alt="" width="800" height="500" loading="lazy" decoding="async">@endif</span>
            <span class="ml-post__body">
                <b>{{ Str::limit($post->title, 90) }}</b>
                @if ($post->publish_date)<small>{{ dateForItsReaders($post->publish_date, 'd M Y') }}</small>@endif
            </span>
        </a>
    @endforeach
</div>
