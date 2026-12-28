@use('App\Services\Marketing\MarketingConsentChoice')
@use('App\Services\Storefront\LonePage')
{{--
    The page an unsubscribe link lands on. It stands alone, like the letters: it is opened by somebody who is not signed in, from a mail client, and must not depend on the shop's layout, session or navigation.
    Whoever left by mistake chooses again in their account, where the choice is asked, and only while the shop asks it.
--}}
@php(LonePage::speak())
<x-lk.lone :title="translate('you_have_been_unsubscribed')" scene="bell">
    <x-slot:head>
        {{-- The URL of this page IS a token, and the signature deliberately never expires, so it must not be handed to
             anything the visitor clicks through to and must not reach a web-server log of another host. --}}
        <meta name="referrer" content="no-referrer">
    </x-slot:head>
    <p>{{ translate('this_store_will_no_longer_send_you_offers_and_news_this_way') }}</p>
    <p>{{ translate('messages_about_your_orders_payments_and_account_security_are_not_affected') }}</p>
    <x-slot:do><x-lk.button kind="main" :href="route('home')">{{ translate('return_to_the_store') }}</x-lk.button></x-slot:do>
    @if (rescue(fn () => app(MarketingConsentChoice::class)->offered(), false, report: false))
        <x-slot:more><p class="lk-lone__else">{{ translate('left_by_mistake') }} <a href="{{ route('user-account') }}">{{ translate('choose_again_in_your_account') }}</a></p></x-slot:more>
    @endif
</x-lk.lone>
