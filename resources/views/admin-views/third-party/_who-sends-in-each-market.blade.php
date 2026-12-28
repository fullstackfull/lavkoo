{{-- Whose account the messages of each market leave through. Nothing stands here while all markets share one. --}}
@php use App\Services\Storefront\StorefrontChoice; @endphp
@if (($sendersOfTheMarkets ?? []) !== [])
    <section class="k-senders" aria-labelledby="k-senders-name">
        <h2 id="k-senders-name" class="k-title">{{ translate('who_sends_in_each_market') }}</h2>
        <ul class="k-senders__markets">
            @foreach ($sendersOfTheMarkets as $sender)
                <li @class(['is-own' => $sender['own']])>
                    <x-k.flag :market="$sender['market']" :size="28" />
                    <b>{{ StorefrontChoice::nameOf(country: $sender['market']) }}</b>
                    <small>{{ $sender['own'] ? translate('an_account_of_its_own') : translate('the_shared_account') }}</small>
                </li>
            @endforeach
        </ul>
        <a class="k-link" href="{{ route('admin.notification-accounts.index') }}">{{ translate('notification_accounts_per_market') }}</a>
    </section>
@endif
