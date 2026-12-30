@use('App\Services\Seo\BeginningOfAText')
@use('App\Services\Seo\PictureOnASharedLink')
@use('App\Services\Seo\RulesForSearchEngines')
@if(isset($productDetails) && isset($metaContentData))
    @php
        $__title = $titleInASearch ?? $metaContentData->title ?: $productDetails->name;
        $__sentence = $metaContentData->description ? Str::limit($metaContentData->description, 160) : (BeginningOfAText::inPlainWords($productDetails->details) ?: $productDetails->name);
        $__picture = PictureOnASharedLink::firstOf($metaContentData->image_full_url, $productDetails->thumbnail_full_url);
    @endphp
    <meta name="title" content="{{ $__title }}">
    <meta property="og:title" content="{{ $__title }}">
    <meta name="twitter:title" content="{{ $__title }}">

    <meta name="description" content="{{ $__sentence }}">
    <meta property="og:description" content="{{ $__sentence }}">
    <meta name="twitter:description" content="{{ $__sentence }}">

    <meta name="keywords" content="{{ implode(', ', explode(' ', trim($productDetails['name']))) }}">

    @if($productDetails->added_by == 'seller')
        <meta name="author" content="{{ $productDetails->seller?->shop?->name ?? $productDetails->seller?->f_name }}">
    @elseif($productDetails->added_by == 'admin')
        <meta name="author" content="{{$web_config['company_name']}}">
    @endif

    <meta property="og:image" content="{{ $__picture }}">
    <meta name="twitter:image" content="{{ $__picture }}">
    <meta name="twitter:card" content="summary_large_image">

    <meta property="og:url" content="{{ route('product', [$productDetails->slug]) }}">
    <meta name="twitter:url" content="{{ route('product', [$productDetails->slug]) }}">

    <meta name="robots" content="{{ RulesForSearchEngines::saidBy($metaContentData) }}">
@endif
