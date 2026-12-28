{{-- One article of the list: printed with its picture and a ribbon as long as it is read, or a sheet that is still being written. --}}
@php
    $isWritten = !$blog->is_published;
    $draft = $blog->is_draft ? (array) $blog->draft_data : [];
    $told = $blog->translations->where('is_draft', $isWritten ? 1 : 0);
    $title = $told->firstWhere('key', 'title')?->value ?: ($isWritten ? ($draft['title'] ?? $blog->title) : $blog->title);
    $title = $title ?: translate('without_a_title');
@endphp
@if ($isWritten)
    @php $words = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) ($told->firstWhere('key', 'description')?->value ?: ($draft['description'] ?? $blog->description))))))); @endphp
    <article class="k-mag__sheet">
        <p class="k-mag__kind">{{ translate('draft') }}</p>
        <h3 dir="auto"><a class="k-mag__called" href="{{ $blog->is_draft == 1 ? route('admin.blog.draft-edit', $blog->id) : route('admin.blog.edit', ['id' => $blog->id]) }}">{{ $title }}</a></h3>
        <p class="k-mag__scribble" dir="auto">{{ Str::limit($words, 160) }}</p>
        <p class="k-mag__by">@if ($draft['writer'] ?? $blog->writer)<bdi>{{ $draft['writer'] ?? $blog->writer }}</bdi>@endif<span>{{ translate('last_written_on') }} {{ dateForItsReaders(date: $blog->updated_at, format: 'j M Y') }}</span></p>
        <div class="k-mag__does">
            <a class="k-btn k-btn--secondary k-btn--sm" href="{{ $blog->is_draft == 1 ? route('admin.blog.draft-edit', $blog->id) : route('admin.blog.edit', ['id' => $blog->id]) }}"><x-k.icon name="edit" :size="15" /> {{ translate('go_on_writing') }}</a>
            @include('blog::admin-views.blog.partials._what-to-do-with-it')
        </div>
        <span class="k-mag__folio" title="{{ translate('number_of_the_article') }}"><span class="k-num">{{ $blog->readable_id }}</span></span>
    </article>
@else
    <article @class(['k-mag__article', 'is-wide' => in_array($blog->id, $wide, true)])>
        <a class="k-mag__photo" href="{{ route('admin.blog.edit', ['id' => $blog->id]) }}" tabindex="-1" aria-hidden="true"><img src="{{ getStorageImages(path: $blog->thumbnail_full_url, type: 'wide-banner') }}" alt="" loading="lazy"></a>
        <span class="k-mag__ribbon" style="--k-read: {{ $counted['most'] > 0 ? round($blog->click_count / $counted['most'], 3) : 0 }}" data-k-tip="{{ $blog->click_count > 0 ? translate('was_read') . ' ' . countOf(of: 'time', count: $blog->click_count) : translate('not_read_yet') }}"><x-k.icon name="eye" :size="14" /><b class="k-num">{{ $blog->click_count }}</b><span class="visually-hidden">{{ translate('how_often_read') }}</span></span>
        <div class="k-mag__said">
            <p class="k-mag__topic"><span dir="auto">{{ $blog->category?->nameForItsReaders() ?? translate('without_a_category') }}</span><em>{{ translate('hidden') }}</em>@if ($blog->is_draft == 1)<a href="{{ route('admin.blog.draft-edit', $blog->id) }}">{{ translate('changes_are_waiting') }}</a>@endif</p>
            <h3 dir="auto"><a class="k-mag__called" href="{{ route('admin.blog.edit', ['id' => $blog->id]) }}">{{ $title }}</a></h3>
            @if (in_array($blog->id, $wide, true))
                <p class="k-mag__lines" dir="auto">{{ Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) ($told->firstWhere('key', 'description')?->value ?: $blog->description)))))), 260) }}</p>
            @endif
            <p class="k-mag__by">@if ($blog->writer)<bdi>{{ $blog->writer }}</bdi>@endif<time datetime="{{ $blog->publish_date }}">{{ dateForItsReaders(date: $blog->publish_date, format: 'j M Y') }}</time></p>
            <div class="k-mag__does">@include('blog::admin-views.blog.partials._what-to-do-with-it')</div>
        </div>
        <span class="k-mag__folio" title="{{ translate('number_of_the_article') }}"><span class="k-num">{{ $blog->readable_id }}</span></span>
    </article>
@endif
