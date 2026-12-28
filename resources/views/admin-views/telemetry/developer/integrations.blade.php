@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- Two streets: what others send into the shop, and whom the shop calls. --}}
@php($gateways = $data['outbound']['payment_gateways'] ?? [])
<div class="k-manual__pair k-manual__pair--wide">
    <section class="k-pane k-page">
        <h2>{{ translate('others_send_here') }} <span class="k-num">{{ count($data['inbound'] ?? []) }}</span></h2>
        <p>{{ translate('if_the_address_of_the_shop_changes_these_have_to_be_changed_at_the_other_side_as_well') }}</p>
        @forelse (collect($data['inbound'] ?? [])->sortBy('guarded')->groupBy(static fn (array $endpoint): int => (int) $endpoint['guarded']) as $isGuarded => $endpoints)
            <h3 class="k-inbound__door {{ $isGuarded ? '' : 'is-open' }}"><x-k.icon :name="$isGuarded ? 'lock' : 'globe'" :size="16" />{{ $isGuarded ? translate('only_with_a_key') : translate('no_key_is_asked_at_the_door') }}: <b class="k-num">{{ count($endpoints) }}</b></h3>
            @foreach ($endpoints as $endpoint)
                <article class="k-inbound">
                    <span dir="ltr">@foreach (count($endpoint['methods']) > 3 ? ['ANY'] : $endpoint['methods'] as $method)@include('admin-views.telemetry.developer._verb', ['method' => $method])@endforeach</span>
                    @include('admin-views.telemetry.developer._address', ['path' => '/' . $endpoint['uri']])
                </article>
            @endforeach
        @empty
            <x-k.empty scene="door" :title="translate('nobody_sends_anything_into_this_shop')" />
        @endforelse
        <p class="k-note">{{ translate('whether_the_sender_is_checked_further_inside_cannot_be_read_from_here') }}</p>
    </section>
    <section class="k-pane k-page">
        <h2>{{ translate('the_shop_calls_them') }}</h2>
        @forelse (collect($gateways)->sortByDesc('active') as $gateway)
            <article class="k-gateway {{ $gateway['active'] ? '' : 'is-off' }}">
                <b dir="ltr">{{ \Illuminate\Support\Str::headline($gateway['gateway']) }}</b>
                <span class="k-apart"><span>{{ $gateway['active'] ? translate('switched_on') : translate('switched_off') }}</span>@if ($gateway['mode'])<span>{{ $gateway['mode'] === 'live' ? translate('real_money') : translate('only_a_test') }}</span>@endif</span>
                <small class="{{ $gateway['ready'] ? 'is-good' : ($gateway['active'] ? 'is-bad' : '') }}">{{ Words::ofGateway(verdict: $gateway['verdict']) }}</small>
            </article>
        @empty
            <x-k.empty scene="receipt" :title="translate('no_way_of_paying_is_set_up')" />
        @endforelse
    </section>
</div>
