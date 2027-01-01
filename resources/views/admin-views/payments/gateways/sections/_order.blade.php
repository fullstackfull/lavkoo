{{-- Its place in each market among the others there. The whole order of a market is dragged on its own page. --}}
@if ($orders === [])
    @include('admin-views.payments.gateways.sections._no-markets')
@else
    <form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'order']) }}" method="post" class="k-pay-lines" data-k-save-bar>
        @csrf
        @foreach ($orders as $key => $places)
            @php($own = collect($places)->firstWhere('gateway', $gateway->key))
            <section class="k-pane k-pay-line-up">
                <header>
                    <x-k.flag :market="$key" :size="34" />
                    <h2>{{ $markets[$key]->name }}</h2>
                    <a href="{{ route('admin.payments.gateways.places', ['market' => $key]) }}">{{ translate('the_order_of_every_way') }}</a>
                </header>
                <ol>
                    @foreach ($places as $place)
                        <li @class(['is-it' => $place->gateway === $gateway->key, 'is-hidden' => !$place->isOn])><b class="k-num">{{ $place->position ?? '–' }}</b><bdi>{{ \App\Services\Payments\NameOfAGateway::shown(key: $place->gateway) }}</bdi>@if ($place->isDefault)<small>{{ translate('chosen_beforehand') }}</small>@endif</li>
                    @endforeach
                </ol>
                <x-k.field :label="translate('its_place_here')" for="place-{{ $key }}"><input class="form-control k-num" type="number" min="1" max="99" id="place-{{ $key }}" name="rows[{{ $key }}]" value="{{ $own->position }}"></x-k.field>
                @foreach ($own->narrower as $narrower)
                    <p class="k-pay-narrower"><x-k.icon name="alert" :size="15" /><span>{{ sideBySide(array_slice($words->choice($narrower['market'], $narrower['currency'], $narrower['channel']), 1)) }}: @if ($narrower['on'] === false){{ translate('hidden') }}@else<b class="k-num">{{ $narrower['position'] ?? '–' }}</b>@endif. {{ translate('this_rule_says_more_and_wins') }}</span></p>
                @endforeach
            </section>
        @endforeach
        <div class="k-pay-lines__keep">@include('admin-views.payments.gateways._keep')</div>
    </form>
@endif
