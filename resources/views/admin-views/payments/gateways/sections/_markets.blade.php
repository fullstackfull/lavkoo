{{-- Which markets an account serves, what is chosen beside what could be chosen, and why a market could not. --}}
@if ($accounts === [])
    <x-k.empty scene="rings_apart" :title="translate('no_merchant_account_yet')" :text="translate('an_account_comes_before_its_markets')"><x-slot:action><x-k.button :href="route('admin.payments.gateways.show', ['gateway' => $gateway->key, 'section' => 'accounts'])">{{ translate('gateway_section_accounts') }}</x-k.button></x-slot:action></x-k.empty>
@else
    <form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'markets']) }}" method="post" class="k-pane k-sheet" data-k-save-bar>
        @csrf
        @foreach ($accounts as $id => $account)
            <x-k.part :title="$account->label" :lead="sideBySide([$account->companyName, $account->externalMerchant])">
                @if ($account->isGoverned)
                    <input type="hidden" name="rows[{{ $id }}][]" value="">
                    <ul class="k-reaches">
                        @foreach ($markets as $key => $market)
                            @php($state = $chosen[$id][$key])
                            <li @class(['is-refused' => $state['refusal'] !== null])>
                                <label class="k-reach-to">
                                    <input class="form-check-input" type="checkbox" name="rows[{{ $id }}][]" value="{{ $key }}" @checked($state['isChosen']) @disabled($state['refusal'] !== null && !$state['isChosen'])>
                                    <x-k.flag :market="$key" :size="38" />
                                    <b>{{ $market->name }}</b>
                                    <span>{{ sideBySide([$market->currency, $market->companyName]) }}</span>
                                    <em>
                                        @if ($state['refusal'])<i class="is-bad">{{ \App\Services\Payments\Panel\WordsOfPaying::named($state['refusal']->words) }}</i>
                                        @elseif ($state['isChosen'] && !$state['isOn']){{ translate('stopped_here') }}
                                        @elseif ($state['isChosen']){{ translate('serves_it') }}
                                        @else{{ translate('could_serve_it') }}@endif
                                    </em>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                    @if (collect($chosen[$id])->every(static fn (array $state): bool => $state['refusal'] !== null))<p class="k-pay-row__wrong">{{ translate('no_shop_fits_this_account_and_nothing_was_made') }}</p>@endif
                @else
                    <p class="k-pay-quiet">{{ translate('this_account_runs_the_old_way_and_is_changed_on_its_old_page') }}</p>
                @endif
            </x-k.part>
        @endforeach
        <p class="k-pay-quiet">{{ translate('taking_a_market_away_takes_its_limits_away_too') }}</p>
        @include('admin-views.payments.gateways._keep')
    </form>
    @include('admin-views.payments.gateways.sections._papers')
@endif
