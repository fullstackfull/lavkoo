{{-- What stands above the three pages of one account. Expects $standing, $stands and $open; the card says the rest by itself, the other two say here what holds the account. --}}
@php
    use App\Http\Controllers\Admin\Fulfillment\WhoShips\AccountController;

    $at = [$standing->account->provider, $standing->account->id];
    $tabs = [
        'account' => ['the_account', $standing->stoodBefore ? AccountController::pageItAlwaysHad($standing) : route('admin.fulfillment-providers.who-ships.account', $at)],
        'work' => ['what_it_does', route('admin.fulfillment-providers.who-ships.work', $at)],
        'roads' => ['where_it_ships', route('admin.fulfillment-providers.who-ships.roads', $at)],
    ];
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
