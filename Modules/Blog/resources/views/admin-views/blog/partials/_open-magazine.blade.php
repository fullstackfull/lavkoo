{{-- The magazine lying open: its name, whether readers may see it, its contents as a filter, and the newest article on its two pages. It is shut while something is looked for, so that what was found stands in sight. --}}
@php
    use Modules\Blog\app\Services\WhatIsInTheMagazine;

    $reader = getDefaultLanguage();
    $itsTitle = ($titleData[$reader] ?? null) ?: ($titleData[$defaultLanguage] ?? null);
    $itsWords = ($subTitleData[$reader] ?? null) ?: ($subTitleData[$defaultLanguage] ?? null);
    $contents = [
        WhatIsInTheMagazine::SHOWN => translate('readers_see_them'),
        WhatIsInTheMagazine::DRAFTS => translate('still_being_written'),
        WhatIsInTheMagazine::HIDDEN => translate('taken_off_the_page'),
    ];
@endphp
<section @class(['k-pane k-night k-stage k-mag', 'is-shut' => $isShut])>
    <div class="k-mag__name">
        <h2 dir="auto">{{ $itsTitle ?: translate('your_blog_has_no_name_yet') }}</h2>
        @if ($itsWords)<p dir="auto">{{ $itsWords }}</p>@elseif (!$itsTitle)<p>{{ translate('give_it_one_and_a_line_that_says_what_it_is_about') }}</p>@endif
        <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-bs-toggle="offcanvas" data-bs-target="#offcanvas-name-of-the-magazine"><x-k.icon name="edit" :size="15" /> {{ translate('name_and_opening_words') }}</button>
    </div>

    <ul class="k-mag__contents" aria-label="{{ translate('what_is_in_it') }}">
        @foreach ($contents as $of => $says)
            <li><a href="{{ route('admin.blog.view', $state === $of ? [] : ['state' => $of]) }}" @if ($state === $of) aria-current="true" @endif><span>{{ $says }}</span><i aria-hidden="true"></i><b class="k-num">{{ $counted[$of] }}</b></a></li>
        @endforeach
        <li class="k-mag__sum"><span>{{ translate('read_all_together') }}</span><i aria-hidden="true"></i><b class="k-num">{{ number_format($counted['reads']) }}</b><small>{{ countedWord(of: 'time', count: $counted['reads']) }}</small></li>
    </ul>

    <form action="{{ route('admin.blog.status-update') }}" method="post" class="k-mag__switch blog-status-form no-reload-form" id="blog-custom-status-form" data-id="blog-custom-status-form">
        @csrf
        <label class="switcher" for="blog-update-status">
            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="blog-update-status"
                   {{ getWebConfig(name: 'blog_feature_active_status') == 1 ? 'checked' : '' }}
                   data-modal-type="input-change-form"
                   data-modal-form="#blog-custom-status-form"
                   data-on-title="{{ asked(translate('show_the_blog_in_the_shop')) }}"
                   data-off-title="{{ asked(translate('take_the_blog_out_of_the_shop')) }}"
                   data-on-message="<p>{{ translate('the_shop_shows_the_blog_and_its_articles_can_be_opened') }}</p>"
                   data-off-message="<p>{{ translate('the_blog_leaves_the_shop_and_the_app_and_its_articles_stay_here') }}</p>">
            <span class="switcher_control"></span>
        </label>
        <span class="k-mag__switched"><b>{{ translate('the_blog_in_the_shop') }}</b><span data-k-said-on>{{ translate('customers_can_open_it') }}</span><span data-k-said-off>{{ translate('customers_do_not_see_it') }}</span></span>
    </form>

    @unless ($isShut)
    <div class="k-mag__open">
        @if ($opening)
            @php $told = $opening->translations->where('is_draft', 0); $title = $told->firstWhere('key', 'title')?->value ?: $opening->title; $words = $told->firstWhere('key', 'description')?->value ?: $opening->description; @endphp
            <figure class="k-mag__page k-mag__page--picture"><img src="{{ getStorageImages(path: $opening->thumbnail_full_url, type: 'wide-banner') }}" alt=""><figcaption>{{ translate('the_newest_article') }}</figcaption></figure>
            <article class="k-mag__page k-mag__page--words">
                @if ($opening->category)<p class="k-mag__topic" dir="auto">{{ $opening->category->nameForItsReaders() }}</p>@endif
                <h3 dir="auto"><a class="k-mag__called" href="{{ route('admin.blog.edit', ['id' => $opening->id]) }}">{{ $title }}</a></h3>
                <p class="k-mag__lines" dir="auto">{{ Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $words))))), 420) }}</p>
                <p class="k-mag__by">@if ($opening->writer)<bdi>{{ $opening->writer }}</bdi>@endif<time datetime="{{ $opening->publish_date }}">{{ dateForItsReaders(date: $opening->publish_date, format: 'j M Y') }}</time><span>{{ $opening->click_count > 0 ? translate('was_read') . ' ' . countOf(of: 'time', count: $opening->click_count) : translate('not_read_yet') }}</span></p>
                <div class="k-mag__does">@include('blog::admin-views.blog.partials._what-to-do-with-it', ['blog' => $opening, 'title' => $title])</div>
            </article>
        @else
            <figure class="k-mag__page k-mag__page--picture is-blank"></figure>
            <div class="k-mag__page k-mag__page--words is-blank"><p>{{ translate('the_first_article_readers_can_see_will_open_here') }}</p></div>
        @endif
    </div>
    @endunless
</section>
