{{-- Where the customer finds a way, and under it which account carries it first. One lender is here once, however many accounts carry it. --}}
@php($seesAccounts = \App\Services\Payments\Panel\PaymentPanelPermissionService::seesAccounts())
@php($line = 0)
<form action="{{ route('admin.payments.gateways.places.save') }}" method="post" class="k-pane k-sheet" data-k-save-bar>
    @csrf
    <input type="hidden" name="market" value="{{ $market->key }}">
    <x-k.part :title="translate('ways_and_companies_in_this_market')" :lead="translate('the_first_number_is_where_the_customer_finds_it_the_number_of_an_account_is_who_carries_it_first')">
        <ol class="k-line-up k-line-up--ways" data-k-line-up>
            @foreach ($ways as $way)
                @php($name = \App\Services\Payments\Panel\WordsOfPaying::wayAndProgramme(kind: $way->kind, programme: $way->programme))
                <li>
                    <span class="k-line-up__grip" data-k-grip aria-hidden="true"><i></i></span>
                    <label class="k-line-up__place"><span class="visually-hidden">{{ translate('place') }}: {{ $name }}</span><input type="hidden" name="ways[{{ $loop->index }}][of]" value="{{ $way->name() }}"><input class="form-control k-num" type="number" min="1" max="99" name="ways[{{ $loop->index }}][position]" value="{{ $way->position }}" data-k-place></label>
                    <div class="k-line-up__who">
                        <b>{{ $name }}</b>
                        @if ($way->isOfEveryMarket)<small>{{ translate('its_place_comes_from') }}: {{ translate('every_market') }}</small>@endif
                        @if ($way->position === null)<small>{{ translate('without_a_number_it_stands_where_its_gateway_stands') }}</small>@endif
                    </div>
                    <ul class="k-carriers">
                        @foreach ($way->carriers as $key => $carrier)
                            <li @class(['is-off' => !$carrier['pays']])>
                                <span>{{ $words->account(id: $carrier['account']) }} <bdi class="k-num">{{ $carrier['currency'] }}</bdi>@unless ($carrier['pays'])<small>{{ translate('it_is_off') }}</small>@endunless</span>
                                @if ($seesAccounts)
                                    <label><span>{{ translate('carries_it_at') }}</span><input type="hidden" name="carriers[{{ $line }}][of]" value="{{ $key }}"><input class="form-control k-num" type="number" min="1" max="999" name="carriers[{{ $line }}][priority]" value="{{ $carrier['priority'] }}" required></label>
                                    @php($line++)
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ol>
    </x-k.part>
    @include('admin-views.payments.gateways._keep')
</form>
