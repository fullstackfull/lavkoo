@if(isset($blogDetails) && isset($metaContentData))
    @if($metaContentData?->title)
        <meta name="title" content="{{ $metaContentData?->title }}">
        <meta property="og:title" content="{{ $metaContentData?->title }}">
        <meta name="twitter:title" content="{{ $metaContentData?->title }}">
    @else
        <meta name="title" content="{{ $blogDetails?->name }}">
        <meta property="og:title" content="{{ $blogDetails?->name }}">
        <meta name="twitter:title" content="{{ $blogDetails?->name }}">
    @endif

    @if($metaContentData?->description)
        <meta name="description" content="{{ Str::limit($metaContentData?->description, 160) }}">
        <meta property="og:description" content="{{ Str::limit($metaContentData?->description, 160) }}">
        <meta name="twitter:description" content="{{ Str::limit($metaContentData?->description, 160) }}">
    @else
        <meta name="description" content="@foreach(explode(' ',$blogDetails['name']) as $keyword) {{$keyword.' , '}} @endforeach">
        <meta property="og:description" content="@foreach(explode(' ',$blogDetails['name']) as $keyword) {{$keyword.' , '}} @endforeach">
        <meta name="twitter:description" content="@foreach(explode(' ',$blogDetails['name']) as $keyword) {{$keyword.' , '}} @endforeach">
    @endif

    <meta name="keywords" content="@foreach(explode(' ',$blogDetails['name']) as $keyword) {{$keyword.' , '}} @endforeach">

    <meta name="author" content="{{ $blogDetails->writer }}">

    <meta property="og:image" content="{{ $metaContentData?->image_full_url['path'] }}">
    <meta name="twitter:image" content="{{ $metaContentData?->image_full_url['path'] }}">

    <meta property="og:url" content="{{ route('frontend.blog.details', [$blogDetails->slug]) }}">
    <meta name="twitter:url" content="{{ route('frontend.blog.details', [$blogDetails->slug]) }}">

    <meta name="robots" content="{{ \App\Services\Seo\RulesForSearchEngines::saidBy($metaContentData) }}">
    @foreach($blogDetails->translations->unique('locale') as $translation)
        <link rel="alternate" type="text/html" hreflang="{{ getLanguageCode(country_code: $translation->locale)  }}"
              href="{{ route('frontend.blog.details', ['slug' => $blogDetails->slug, 'locale' => $translation->locale]) }}" title="{{ $blogDetails->title }}"/>
    @endforeach

@endif


