<x-letter :title="$title">
    <div class="lk-mail-body">
        <x-letter.opening icon="news">{{ $title }}</x-letter.opening>
        @foreach ($paragraphs as $paragraph)
            <p dir="auto">{!! nl2br(e($paragraph)) !!}</p>
        @endforeach
        <div class="lk-mail-action">
            <a href="{{ $shopUrl }}">{{ translate('shop_now') }}</a>
        </div>
    </div>
    <x-letter.closing :shop="$companyName">
        <p>{{ translate('you_receive_this_newsletter_because_you_signed_up_for_it') }}</p>
        <p><a href="{{ $unsubscribeUrl }}">{{ translate('stop_offers_and_news_by_email') }}</a></p>
    </x-letter.closing>
</x-letter>
