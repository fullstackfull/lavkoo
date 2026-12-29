{{-- A hook for each country. What hangs on it are the accounts its own company opened; an empty hook takes its payments through the platform's account. --}}
@php
    use App\Services\Payments\NameOfAGateway;
    use App\Services\Storefront\StorefrontChoice;

    $hanging = collect($accounts)->groupBy('market');
    $hooks = collect($countries)->merge($hanging->keys())->unique()->sortByDesc(static fn (string $country): bool => $hanging->has($country));
@endphp
<section class="k-pane k-night k-cabinet {{ $whyThereAreNone === null ? '' : 'is-locked' }}" aria-labelledby="k-cabinet-name">
    <header class="k-cabinet__head">
        <h2 class="k-cabinet__name" id="k-cabinet-name">{{ translate('whose_account_takes_the_money_of_each_country') }}</h2>
        <p>{{ $whyThereAreNone ?? translate('an_account_belongs_to_the_company_of_its_country_and_a_country_with_no_active_account_uses_the_platforms_own') }}</p>
    </header>
    <ul class="k-cabinet__hooks">
        @foreach ($hooks as $country)
            <li class="k-hook {{ $hanging->has($country) ? '' : 'is-empty' }}">
                <div class="k-hook__country">
                    <x-k.flag :market="$country" :size="32" />
                    <h3>{{ StorefrontChoice::nameOf(country: $country) }}</h3>
                </div>
                <div class="k-hook__tags">
                    @forelse ($hanging->get($country, []) as $account)
                        @php
                            $hasKeys = $account['secrets_held'] !== [];
                            [$tone, $word] = match (true) {
                                $account['replaced'] => ['is-old', translate('only_finishes_its_old_payments')],
                                !$account['active'] => ['is-off', $hasKeys ? translate('is_turned_off') : translate('no_key_is_saved')],
                                default => [$account['environment'] === 'live' ? 'is-on' : 'is-trial', translate('takes_payments_now')],
                            };
                        @endphp
                        <button type="button" class="k-key-tag {{ $tone }}" data-bs-toggle="offcanvas" data-bs-target="#gateway-account-file-{{ $account['id'] }}" aria-controls="gateway-account-file-{{ $account['id'] }}">
                            <span class="k-key-tag__name">{{ NameOfAGateway::shown(key: $account['gateway']) }}</span>
                            @if ($account['label'])<span class="k-key-tag__label" dir="auto">{{ $account['label'] }}</span>@endif
                            <span class="k-key-tag__state">{{ sideBySide([$word, $account['environment'] === 'live' ? translate('live') : translate('test')]) }}</span>
                        </button>
                    @empty
                        <p class="k-hook__none">{{ translate('uses_the_account_of_the_platform') }}</p>
                    @endforelse
                </div>
            </li>
        @endforeach
    </ul>
</section>
