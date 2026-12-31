{{-- What costs less, beside the lowest price it really had in the last 30 days. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$draft->title" :glimpse="$draft->text">
    <x-letter.opening scene="ticket">{{ $draft->title }}</x-letter.opening>
    <x-letter.body>
        <x-letter.paper>
            @include('email-templates.partials._product-in-a-letter')
        </x-letter.paper>
        <x-letter.press :href="$draft->link">{{ translate('view_product') }}</x-letter.press>
        @if ($draft->letter['more'] > 0)
            <p align="center" {{ LetterLook::of(part: 'quiet') }}>{{ strtr(translate(':count_more_of_your_wishes_cost_less_now'), [':count' => $draft->letter['more']]) }}</p>
        @endif
    </x-letter.body>
    <x-letter.closing>
        @include('email-templates.partials._way-out-of-offers', ['why' => translate('you_receive_this_because_it_is_on_your_wish_list_and_you_agreed_to_offers')])
    </x-letter.closing>
</x-letter>
