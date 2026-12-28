{{-- One issue of a shop: its heading called out, its words, the way in and the way to stop it. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$title" :glimpse="Str::limit($paragraphs[0] ?? '', 120)">
    <x-letter.opening scene="megaphone" ground="lamp">{{ $title }}</x-letter.opening>
    <x-letter.body>
        @foreach ($paragraphs as $paragraph)
            <p dir="auto" {{ LetterLook::of(part: 'text') }}>{!! nl2br(e($paragraph)) !!}</p>
        @endforeach
        <x-letter.press :href="$shopUrl">{{ translate('shop_now') }}</x-letter.press>
    </x-letter.body>
    <x-letter.closing :shop="$companyName">
        <p {{ LetterLook::of(part: 'foot-said') }}>{{ translate('you_receive_this_newsletter_because_you_signed_up_for_it') }}</p>
        <p {{ LetterLook::of(part: 'foot-said') }}><a href="{{ $unsubscribeUrl }}" {{ LetterLook::of(part: 'foot-stop') }}>{{ translate('stop_offers_and_news_by_email') }}</a></p>
    </x-letter.closing>
</x-letter>
