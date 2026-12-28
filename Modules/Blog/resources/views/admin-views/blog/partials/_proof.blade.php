{{-- The article as the page of the shop prints it. It is read from the sheet at every key; nothing here is sent. $reads: how often it was read. --}}
<section class="k-asread" aria-label="{{ translate('the_article_in_the_shop') }}">
    <div class="k-asread__page">
        <nav class="k-asread__links" hidden><b>{{ translate('In_this_article') }}</b><ul data-k-proof-part="links"></ul></nav>
        <div class="k-asread__article">
            <span class="k-asread__topic" data-k-proof-part="topic" hidden></span>
            <h1 dir="auto" data-k-proof-part="title" data-k-none="{{ translate('the_title_of_the_article') }}"></h1>
            <p class="k-asread__by"><span data-k-proof-by hidden>{{ translate('By') }} <b dir="auto" data-k-proof-part="writer"></b></span><span>{{ $reads > 0 ? translate('was_read') . ' ' . countOf(of: 'time', count: $reads) : translate('not_read_yet') }}</span><span data-k-proof-part="day"></span></p>
            <img data-k-proof-part="cover" src="" alt="" hidden>
            <div class="k-asread__text" dir="auto" data-k-proof-part="text"></div>
        </div>
    </div>
</section>
