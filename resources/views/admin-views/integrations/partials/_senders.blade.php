{{-- What the messages leave through and whether it can send. Pass $senders (App\Services\Notification\WhatsAppSenders), and $canDo where the page does something else than send. --}}
@php
    $can = array_filter($senders, static fn (array $sender): bool => $sender['why'] === null);
    $reasons = array_unique(array_filter(array_column($senders, 'why')));
@endphp
<section class="k-sends {{ $can ? 'is-lit' : '' }}">
    <span class="k-sends__mark" aria-hidden="true"><x-k.icon name="message" :size="24" /></span>
    <div class="k-sends__said">
        <h2>{{ translate('WhatsApp') }}: {{ $can ? translate('linked') : translate('not_linked') }}</h2>
        <p>
            @if ($can)
                {{ count($can) === count($senders) ? ($canDo ?? translate('messages_can_leave')) : translate('messages_can_leave_only_in_the_lit_markets') }}
            @else
                {{ implode(' ', $reasons) }}. {{ translate('no_message_leaves_until_it_is_linked') }}
            @endif
        </p>
    </div>
    @if (count($senders) > 1)
        <ul class="k-sends__markets">
            @foreach ($senders as $sender)
                <li @class(['is-lit' => $sender['why'] === null])><x-k.flag :market="$sender['market']" :size="22" /><span class="visually-hidden">{{ App\Services\Storefront\StorefrontChoice::nameOf(country: $sender['market']) }}: {{ $sender['why'] ?? translate('linked') }}</span></li>
            @endforeach
        </ul>
    @endif
    <x-k.button variant="secondary" size="sm" :href="route('admin.notification-accounts.index')">{{ App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled() ? translate('accounts_of_the_markets') : translate('messages_that_were_never_delivered') }}</x-k.button>
</section>
