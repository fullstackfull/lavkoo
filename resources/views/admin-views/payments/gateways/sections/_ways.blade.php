{{-- What an account carries inside itself: a way, a bank, a company that lends, a plan. Each has its own three switches. --}}
@if ($assignments === [])
    @include('admin-views.payments.gateways.sections._no-markets')
@else
    @php($line = 0)
    @php($mayTie = \App\Services\Payments\Panel\PaymentPanelPermissionService::can(permission: \App\Services\Payments\Panel\PaymentPanelPermissionService::APPROVE_LINKS))
    <form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'ways']) }}" method="post" class="k-pane k-sheet" data-k-save-bar>
        @csrf
        <x-k.part :title="translate('gateway_section_ways')" :lead="translate('stopping_new_payments_goes_on_following_what_was_begun')">
            <div class="k-pay-rows">
                @foreach ($assignments as $key => $tie)
                    <fieldset class="k-pay-row k-pay-row--chips">
                        @include('admin-views.payments.gateways.sections._tie')
                        @if ($ways[$key] === [])
                            <p class="k-pay-quiet">{{ translate('this_account_is_not_divided_it_opens_the_ways_of_the_tab_before_this_one') }}</p>
                        @endif
                        @foreach ($ways[$key] as $of => $way)
                            @php($name = \App\Services\Payments\Panel\WordsOfPaying::wayAndProgramme(kind: $way['kind'], programme: $way['programme'], plan: $way['plan']))
                            <div @class(['k-wayline', 'is-inside' => $way['programme'] !== '', 'is-deeper' => $way['plan'] !== '']) role="group" aria-label="{{ $name }}">
                                <input type="hidden" name="rows[{{ $line }}][of]" value="{{ $of }}">
                                <div class="k-wayline__who">
                                    <b><bdi>{{ match (true) { $way['plan'] !== '' => translate('plan') . ' ' . $way['plan'], $way['programme'] !== '' => \App\Services\Payments\Panel\WordsOfPaying::programme($way['programme']), default => \App\Services\Payments\Panel\WordsOfPaying::way($way['kind']) } }}</bdi></b>
                                    @if ($way['programme'] !== '')<small>{{ \App\Services\Payments\Panel\WordsOfPaying::way($way['kind']) }}</small>@endif
                                </div>
                                <div class="k-pay-chips">
                                    @foreach (['pays', 'shows', 'refunds'] as $switch)
                                        <input type="hidden" name="rows[{{ $line }}][{{ $switch }}]" value="0">
                                        <label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="rows[{{ $line }}][{{ $switch }}]" value="1" @checked($way[$switch])><span>{{ \App\Services\Payments\Panel\WordsOfPaying::field($switch) }}</span></label>
                                    @endforeach
                                </div>
                                @if ($mayTie)
                                    <details class="k-account__keys" @if ($way['min'] !== null || $way['max'] !== null || $way['integration'] !== null || $way['hold_hours'] !== null || $errors->has("rows.$line.*")) open @endif>
                                        <summary>{{ translate('limits_and_number_at_the_provider') }}</summary>
                                        <div class="k-pay-fields">
                                            <x-k.field :label="translate('least')" for="way-least-{{ $line }}"><input class="form-control k-num" id="way-least-{{ $line }}" name="rows[{{ $line }}][min]" inputmode="decimal" dir="ltr" value="{{ old("rows.$line.min", $way['min']) }}"></x-k.field>
                                            <x-k.field :label="translate('most')" for="way-most-{{ $line }}"><input class="form-control k-num" id="way-most-{{ $line }}" name="rows[{{ $line }}][max]" inputmode="decimal" dir="ltr" value="{{ old("rows.$line.max", $way['max']) }}"></x-k.field>
                                            <x-k.field :label="translate('settings_field_integration')" for="way-number-{{ $line }}" :hint="translate('only_where_the_provider_gave_this_way_a_number_of_its_own')"><input class="form-control" id="way-number-{{ $line }}" name="rows[{{ $line }}][integration]" maxlength="64" dir="ltr" autocomplete="off" value="{{ old("rows.$line.integration", $way['integration']) }}"></x-k.field>
                                            @if (\App\Enums\Payments\PaymentMethodKind::from($way['kind'])->mayBePaidLater())
                                                <x-k.field :label="\App\Services\Payments\Panel\WordsOfPaying::field('hold_hours')" for="way-hold-{{ $line }}" :hint="translate('goods_kept_for_a_payment_code_cannot_be_sold_to_anybody_else_meanwhile')" :error="$errors->first('rows.' . $line . '.hold_hours')"><input class="form-control k-num" id="way-hold-{{ $line }}" name="rows[{{ $line }}][hold_hours]" type="number" min="1" max="720" dir="ltr" value="{{ old("rows.$line.hold_hours", $way['hold_hours']) }}"></x-k.field>
                                            @endif
                                            <label class="k-line-up__first"><input class="form-check-input" type="checkbox" name="rows[{{ $line }}][gone]" value="1"><span>{{ translate('take_this_line_away') }}</span></label>
                                        </div>
                                    </details>
                                @endif
                                @isset($refusals[$of])<p class="k-pay-row__wrong">{{ \App\Services\Payments\Panel\WordsOfPaying::named($refusals[$of]->words) }}</p>@endisset
                            </div>
                            @php($line++)
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
        </x-k.part>
        @includeWhen($line > 0, 'admin-views.payments.gateways._keep')
    </form>

    @if ($mayTie)
        <form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'another-way']) }}" method="post" class="k-pane k-pay-more k-pay-more--told">
            @csrf
            <h2>{{ translate('one_more_bank_company_or_plan') }}</h2>
            <x-k.field :label="translate('merchant_account')" for="way-of"><select class="form-select" id="way-of" name="rows[of]">@foreach ($assignments as $key => $tie)<option value="{{ $key }}" @selected(old('rows.of') === $key)>{{ sideBySide([$accounts[$tie['account']]->label, $markets[$tie['market']]->name, $tie['currency']]) }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('way_to_pay')" for="way-kind"><select class="form-select" id="way-kind" name="rows[kind]">@foreach ($gateway->methods as $method)<option value="{{ $method->value }}" @selected(old('rows.kind') === $method->value)>{{ \App\Services\Payments\Panel\WordsOfPaying::way($method->value) }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('bank_or_company')" for="way-programme" :hint="translate('in_small_letters_such_as_valu_a_bank_by_the_code_of_the_provider')" :error="$errors->first('rows.programme')"><input class="form-control" id="way-programme" name="rows[programme]" list="way-programmes" maxlength="64" dir="ltr" autocomplete="off" value="{{ old('rows.programme') }}"></x-k.field>
            <datalist id="way-programmes">@foreach (\App\Services\Payments\Panel\WordsOfPaying::PROGRAMMES as $programme)<option value="{{ $programme }}">{{ \App\Services\Payments\Panel\WordsOfPaying::programme($programme) }}</option>@endforeach</datalist>
            <x-k.field :label="translate('plan')" for="way-plan" :hint="translate('only_to_leave_one_plan_out')"><input class="form-control" id="way-plan" name="rows[plan]" maxlength="191" dir="ltr" autocomplete="off" value="{{ old('rows.plan') }}"></x-k.field>
            <x-k.button type="submit">{{ translate('add_to_the_draft_switched_off') }}</x-k.button>
            <p class="k-pay-quiet">{{ translate('from_the_first_line_on_this_account_opens_only_what_has_a_line_and_is_on') }}</p>
        </form>
    @endif
@endif
