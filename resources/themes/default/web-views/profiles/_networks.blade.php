{{-- Where somebody is found outside of the shop. Expects $card. Each address was made of the network's own host, and nothing of the shop is told to it. --}}
@if ($card['networks'])
    <ul class="lk-networks {{ $class ?? '' }}" aria-label="{{ translate('accounts_on_social_networks') }}">
        @foreach ($card['networks'] as $network => $address)
            <li><a href="{{ $address }}" target="_blank" rel="noopener noreferrer nofollow" aria-label="{{ \App\Services\Profiles\SocialNetworks::called($network) }} ({{ translate('opens_in_a_new_window') }})" title="{{ \App\Services\Profiles\SocialNetworks::called($network) }}"><x-lk.icon :name="$network" size="20" /></a></li>
        @endforeach
    </ul>
@endif
