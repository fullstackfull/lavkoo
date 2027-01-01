{{-- What stands above the pages of one account. Expects $standing, $stands and $open; the card says the rest by itself, the others say here what holds the account. --}}
@php
    use App\Enums\Fulfillment\ProviderCode;
    use App\Services\Fulfillment\AccountOfThePage;
    use App\Services\Fulfillment\Centre\NeedsOfAnAccount;
    use App\Services\Fulfillment\Centre\PageOfAnAccount;
    use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
    use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
    use App\Services\Fulfillment\Providers\Mylerz\MylerzAccount;

    $at = [$standing->account->provider, $standing->account->id];
    $tabs = [
        'account' => ['the_account', PageOfAnAccount::address($standing)],
        'work' => ['what_it_does', route('admin.fulfillment-providers.who-ships.work', $at)],
        'roads' => ['where_it_ships', route('admin.fulfillment-providers.who-ships.roads', $at)],
    ] + (NeedsOfAnAccount::isAskedOf($standing->account->provider) ? ['needs' => ['what_it_needs_from_us', route('admin.fulfillment-providers.who-ships.needs', $at)]] : []) + match (true) {
        in_array($standing->account->provider, EntrustedCompanies::codes(), true) => ['kept' => ['what_it_keeps_for_us', route('admin.fulfillment-providers.who-ships.kept', $at)], 'booked' => ['booked_on_its_own_page', route('admin.fulfillment-providers.who-ships.booked', $at)]],
        $standing->account->provider === MylerzAccount::CODE => ['files' => ['its_files', route('admin.fulfillment-providers.who-ships.files', $at)]],
        $standing->account->provider === AramexAccount::CODE => ['courier' => ['its_courier', route('admin.fulfillment-providers.who-ships.courier', $at)]],
        $standing->account->provider === ProviderCode::M5azn->value => ['goods' => ['its_goods', $standing->stoodBefore
            ? route('admin.fulfillment-providers.m5azn.products', array_filter([AccountOfThePage::FIELD => $standing->config->country]))
            : route('admin.fulfillment-providers.who-ships.goods', $at)]],
        default => [],
    };
    $company = $standing->config->provider->label();
@endphp
<x-k.area name="dispatch" />
<x-k.page-header :title="$standing->name()" :subtitle="$standing->name() === $company ? null : $company" :back="route('admin.fulfillment-providers.who-ships.index')" :back-label="translate('who_ships_for_whom')" />
<x-k.tabs :items="array_map(static fn (string $tab, array $says): array => ['label' => translate($says[0]), 'href' => $says[1], 'active' => $tab === $open], array_keys($tabs), $tabs)" />
@if ($open !== 'account')
    @php $holds = $standing->whyItCannotBook(); @endphp
    @if ($holds !== [])
        <div class="k-held" role="status"><x-k.icon name="alert" :size="19" /><div>@foreach ($holds as $reason)<p><b>{{ $reason->text() }}</b> {{ $reason->repair() }}</p>@endforeach</div></div>
    @endif
    @if (($services ?? []) !== [])
        <x-k.way :label="translate('which_service')">
            <x-k.way-to :href="request()->url()" :open="$service === null">{{ translate('the_whole_account') }}</x-k.way-to>
            @foreach ($services as $one)<x-k.way-to :href="request()->url() . '?service=' . $one->code" :open="$service === $one->code">{{ translateIfKnown($one->labelKey) }}</x-k.way-to>@endforeach
        </x-k.way>
    @endif
@endif
