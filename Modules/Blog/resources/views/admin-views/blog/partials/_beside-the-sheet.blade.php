{{-- What a writer asks of his sheet without leaving it: is it out, when was it kept, how long is it, and which headings lead through it. --}}
<aside class="k-manu__beside">
    <section class="k-manu__slip {{ $desk['isShown'] ? 'is-out' : '' }}">
        <h2>{{ translate($desk['isShown'] ? 'readers_see_it' : ($desk['saved'] ? 'readers_do_not_see_it' : 'not_published_yet')) }}</h2>
        @if ($desk['isShown'] && $desk['isDraft'])<p>{{ translate('the_draft_beside_it_is_not_out_yet') }}</p>@endif
        @if ($desk['saved'])<p>{{ translate('last_written_on') }} <time datetime="{{ $desk['saved']->toIso8601String() }}">{{ dateForItsReaders(date: $desk['saved'], format: 'j M Y') }}</time></p>@endif
        <dl>
            <div><dt>{{ translate('words') }}</dt><dd class="k-num" data-k-tally="words">0</dd></div>
            <div><dt>{{ translate('minutes_to_read') }}</dt><dd class="k-num" data-k-tally="minutes">0</dd></div>
        </dl>
    </section>
    <nav class="k-manu__outline" aria-label="{{ translate('In_this_article') }}">
        <h2>{{ translate('In_this_article') }}</h2>
        <ol data-k-outline></ol>
        <p data-k-outline-none>{{ translate('every_large_heading_of_the_text_stands_here_and_beside_the_article_in_the_shop') }}</p>
    </nav>
</aside>
