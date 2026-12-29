@use('App\Services\Seo\BeginningOfAText')
@use('App\Services\Seo\PictureOnASharedLink')
@use('App\Services\Seo\RulesForSearchEngines')
@if(isset($blogDetails) && isset($metaContentData))
    @php
        $__title = $metaContentData->title ?: $blogDetails->title;
        $__sentence = $metaContentData->description ? Str::limit($metaContentData->description, 160) : (BeginningOfAText::inPlainWords($blogDetails->description) ?: $blogDetails->title);
        $__picture = PictureOnASharedLink::firstOf($metaContentData->image_full_url, $blogDetails->thumbnail_full_url);
    @endphp
    <meta name="title" content="{{ $__title }}">
    <meta property="og:title" content="{{ $__title }}">
    <meta name="twitter:title" content="{{ $__title }}">

    <meta name="description" content="{{ $__sentence }}">
    <meta property="og:description" content="{{ $__sentence }}">
    <meta name="twitter:description" content="{{ $__sentence }}">

    <meta name="keywords" content="{{ implode(', ', explode(' ', trim($blogDetails->title))) }}">

    <meta name="author" content="{{ $blogDetails->writer }}">

    <meta property="og:image" content="{{ $__picture }}">
    <meta name="twitter:image" content="{{ $__picture }}">
    <meta name="twitter:card" content="summary_large_image">

    <meta property="og:url" content="{{ route('frontend.blog.details', [$blogDetails->slug]) }}">
    <meta name="twitter:url" content="{{ route('frontend.blog.details', [$blogDetails->slug]) }}">

    <meta name="robots" content="{{ RulesForSearchEngines::saidBy($metaContentData) }}">
    @foreach($blogDetails->translations->unique('locale') as $translation)
        <link rel="alternate" type="text/html" hreflang="{{ getLanguageCode(country_code: $translation->locale)  }}"
              href="{{ route('frontend.blog.details', ['slug' => $blogDetails->slug, 'locale' => $translation->locale]) }}" title="{{ $blogDetails->title }}"/>
    @endforeach

@endif
