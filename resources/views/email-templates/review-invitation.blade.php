{{-- What was bought, and the page where a word about it is written. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$draft->title" :glimpse="$draft->text">
    <x-letter.opening scene="chat">{{ $draft->title }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ $draft->text }}</p>
        <x-letter.paper>
            @foreach ($draft->letter['names'] as $name)
                <p dir="auto" {{ LetterLook::of(part: 'goods') }}>{{ $name }}</p>
            @endforeach
        </x-letter.paper>
        <x-letter.press :href="$draft->link">{{ translate('write_a_review') }}</x-letter.press>
    </x-letter.body>
    <x-letter.closing>
        @include('email-templates.partials._way-out-of-offers', ['why' => translate('you_receive_this_once_for_an_order_because_you_agreed_to_offers_and_news')])
    </x-letter.closing>
</x-letter>
