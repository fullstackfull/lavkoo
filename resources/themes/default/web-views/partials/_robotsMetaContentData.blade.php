@if((!isset($productDetailsMeta) || !$productDetailsMeta) && !isset($blogData))
    @php
        $__title = $titleOfThePage ?: ($web_config['default_meta_content']?->meta_title ?: $web_config['meta_title']);
        $__says = static fn (string $tag): bool => !in_array($tag, $saidByThePage, true);
    @endphp
    <meta name="title" content="{{ $__title }}">
    @if($__says('og:title'))<meta property="og:title" content="{{ $__title }}">@endif
    @if($__says('twitter:title'))<meta name="twitter:title" content="{{ $__title }}">@endif

    <meta name="description" content="{{ $sentenceOfThePage }}">
    @if($__says('og:description'))<meta property="og:description" content="{{ $sentenceOfThePage }}">@endif
    @if($__says('twitter:description'))<meta name="twitter:description" content="{{ $sentenceOfThePage }}">@endif

    <meta property="og:type" content="website" />
    @if($__says('og:url'))<meta property="og:url" content="{{ $addressOfThePage ?? url()->current() }}">@endif
    @if($__says('twitter:url'))<meta name="twitter:url" content="{{ $addressOfThePage ?? url()->current() }}">@endif

    @if($__says('og:image'))
        @if(isset($robotsMetaContentData) && isset($robotsMetaContentData?->meta_image_full_url) && $robotsMetaContentData?->meta_image_full_url['path'])
            <meta property="og:image" content="{{ $robotsMetaContentData?->meta_image_full_url['path'] }}">
            <meta name="twitter:image" content="{{ $robotsMetaContentData?->meta_image_full_url['path'] }}">
            <meta name="twitter:card" content="summary_large_image">
        @elseif(isset($robotsMetaContentData) && isset($robotsMetaContentData?->image_full_url) && $robotsMetaContentData?->image_full_url['path'])
            <meta property="og:image" content="{{ $robotsMetaContentData?->image_full_url['path'] }}">
            <meta name="twitter:image" content="{{ $robotsMetaContentData?->image_full_url['path'] }}">
            <meta name="twitter:card" content="summary_large_image">
        @elseif($web_config['default_meta_content'])
            <meta property="og:image" content="{{ \App\Services\Seo\PictureOnASharedLink::firstOf($web_config['default_meta_content']->meta_image_full_url) }}"/>
            <meta name="twitter:image" content="{{ \App\Services\Seo\PictureOnASharedLink::firstOf($web_config['default_meta_content']->meta_image_full_url) }}"/>
            <meta name="twitter:card" content="summary_large_image"/>
        @elseif(!empty($pictureOfTheShop))
            <meta property="og:image" content="{{ $pictureOfTheShop }}"/>
            <meta name="twitter:image" content="{{ $pictureOfTheShop }}"/>
            <meta name="twitter:card" content="summary_large_image"/>
        @else
            <meta property="og:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
            <meta name="twitter:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
            <meta name="twitter:card" content="summary_large_image"/>
        @endif
    @elseif($__says('twitter:card'))
        <meta name="twitter:card" content="summary_large_image">
    @endif

    @if($isKeptOut)
        <meta name="robots" content="noindex, follow">
    @elseif(isset($robotsMetaContentData))
        <meta name="robots" content="{{ \App\Services\Seo\RulesForSearchEngines::saidBy($robotsMetaContentData) }}">
    @endif
@endif
{!! $addressesOfThePage !!}
