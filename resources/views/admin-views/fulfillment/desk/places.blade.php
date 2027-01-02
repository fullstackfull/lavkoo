@php
    use App\Enums\Fulfillment\OwnerOfTheCount;
    use App\Enums\Fulfillment\PatternOfAPlace;
    use App\Models\CarrierDesk;
@endphp
@extends('layouts.admin.app')

@section('title', sideBySide([$here->carrier->label(), translate('its_places')]))

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="depot" />
    <div class="content container-fluid k-depot">
        @include('admin-views.fulfillment.desk._head', ['open' => 'places'])

        <x-k.pane :title="translate('places_goods_leave_from')" :note="translate('what_each_place_is_and_whose_count_is_the_true_one')">
            <x-slot:beside><x-k.button variant="primary" size="sm" icon="plus" data-k-make>{{ translate('write_a_place_down') }}</x-k.button></x-slot:beside>
            <x-k.maker :open="$errors->any() || $places->isEmpty()">
                <form method="POST" action="{{ $here->url('places.save') }}" class="k-sheet">
                    @csrf
                    <div class="k-fields">
                        <x-k.field :label="translate('code_the_carrier_knows_it_by')" for="k-place-code" :error="$errors->first('place_code')" required>
                            <input class="form-control" id="k-place-code" name="place_code" maxlength="100" dir="ltr" value="{{ old('place_code') }}" required @if ($knownPlaces !== []) list="k-known-places" @endif>
                            @if ($knownPlaces !== [])<datalist id="k-known-places">@foreach ($knownPlaces as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</datalist>@endif
                        </x-k.field>
                        <x-k.field :label="translate('name')" for="k-place-name" :error="$errors->first('name')" required>
                            <input class="form-control" id="k-place-name" name="name" maxlength="160" value="{{ old('name') }}" required>
                        </x-k.field>
                        <x-k.field :label="translate('what_this_place_is')" for="k-place-pattern" :error="$errors->first('pattern')" required>
                            <select class="form-select" id="k-place-pattern" name="pattern" required>
                                @foreach (PatternOfAPlace::cases() as $pattern)
                                    <option value="{{ $pattern->value }}" @selected(old('pattern') === $pattern->value)>{{ translate($pattern->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('whose_count_is_the_true_one')" for="k-place-owner" :hint="translate('only_where_the_carrier_holds_goods')">
                            <select class="form-select" id="k-place-owner" name="owner">
                                <option value="">{{ translate('as_the_account_says') }}</option>
                                @foreach (OwnerOfTheCount::cases() as $owner)
                                    <option value="{{ $owner->value }}" @selected(old('owner') === $owner->value)>{{ translate($owner->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        @if ($warehouses->isNotEmpty())
                            <x-k.field :label="translate('our_warehouse')" for="k-place-warehouse">
                                <select class="form-select" id="k-place-warehouse" name="warehouse_id">
                                    <option value="">—</option>
                                    @foreach ($warehouses as $warehouse)
                                        <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                        @endif
                        <details class="is-whole" @if ($errors->hasAny(['contract_with', 'contract_number', 'contract_from', 'contract_until'])) open @endif>
                            <summary>{{ translate('contract_with_the_warehouse') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                            <p class="k-note">{{ translate('a_contract_is_made_outside_of_here_and_only_written_down') }}</p>
                            <div class="k-fields">
                                @foreach (['contract_with' => 'the_other_company', 'contract_number' => 'contract_number'] as $field => $word)
                                    <x-k.field :label="translate($word)" for="k-place-{{ $field }}" :error="$errors->first($field)"><input class="form-control" id="k-place-{{ $field }}" name="{{ $field }}" maxlength="100" value="{{ old($field) }}"></x-k.field>
                                @endforeach
                                @foreach (['contract_from' => 'from_day', 'contract_until' => 'until_day'] as $field => $word)
                                    <x-k.field :label="translate($word)" for="k-place-{{ $field }}" :error="$errors->first($field)"><input class="form-control" type="date" id="k-place-{{ $field }}" name="{{ $field }}" value="{{ old($field) }}"></x-k.field>
                                @endforeach
                            </div>
                        </details>
                        <label class="form-check is-whole"><input class="form-check-input" type="checkbox" name="is_active" value="1" checked> {{ translate('in_use') }}</label>
                    </div>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                </form>
            </x-k.maker>

            @if ($places->isEmpty())
                <x-k.empty scene="rings" :title="translate('no_place_is_written_down_yet')" :text="translate('write_the_codes_the_carrier_gave_your_places')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('place') }}</th><th>{{ translate('what_this_place_is') }}</th><th>{{ translate('whose_count_is_the_true_one') }}</th><th>{{ translate('contract') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($places as $place)
                                <tr>
                                    <td class="k-cell--grows"><b><bdi>{{ $place->name }}</bdi></b> <bdi class="k-note k-num" dir="ltr">{{ $place->place_code }}</bdi>@if (!$place->is_active) <x-k.badge>{{ translate('not_in_use') }}</x-k.badge>@endif</td>
                                    <td>{{ translate($place->pattern->labelKey()) }}</td>
                                    <td>{{ translate($place->pattern->mayHoldTheGoods() ? ($place->owner ?? $desk->owner)->labelKey() : 'the_carrier_holds_nothing_here') }}</td>
                                    <td>
                                        @if (!$place->pattern->needsAContract())
                                            —
                                        @elseif ($place->contract_proved_at)
                                            <x-k.badge tone="success">{{ translate('contract_is_proved') }}</x-k.badge> <bdi class="k-note">{{ $place->contract_proof }}</bdi>
                                        @else
                                            <x-k.badge tone="warning">{{ translate('contract_is_only_written_down') }}</x-k.badge>
                                        @endif
                                    </td>
                                    <td class="k-table__num">
                                        @if ($place->pattern->needsAContract() && !$place->contract_proved_at)
                                            <button class="k-btn k-btn--secondary k-btn--sm" type="button" data-bs-toggle="modal" data-bs-target="#k-prove-{{ $place->id }}">{{ translate('write_its_proof') }}</button>
                                        @endif
                                        @if ($place->pattern->mayHoldTheGoods())
                                            <button class="k-btn k-btn--ghost k-btn--sm" type="button" data-bs-toggle="modal" data-bs-target="#k-owner-{{ $place->id }}">{{ translate('one_product_is_different') }}</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-k.pane>

        <x-k.pane :title="translate('what_this_account_is_used_for')" :note="translate('everything_is_off_until_it_is_switched_on')">
            <form method="POST" action="{{ $here->url('switches') }}" class="k-sheet">
                @csrf
                <x-k.facts :items="[[translate('warehouse_system_of_this_account'), translate(match ($desk->has_a_warehouse_system) { true => 'the_carrier_says_it_has_one', false => 'the_carrier_says_it_has_none', null => 'not_asked_yet_read_a_stock' })]]" />
                <div class="k-depot__switches">
                    @foreach ($switches as $switch)
                        <label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="{{ $switch }}" value="1" @checked($desk->$switch)> {{ translate('desk_' . $switch) }}</label>
                    @endforeach
                </div>
                <div class="k-fields">
                    <x-k.field :label="translate('whose_count_is_the_true_one')" for="k-desk-owner">
                        <select class="form-select" id="k-desk-owner" name="owner">
                            @foreach (OwnerOfTheCount::cases() as $owner)
                                <option value="{{ $owner->value }}" @selected($desk->owner === $owner)>{{ translate($owner->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('currency_of_the_account')" for="k-desk-currency" :error="$errors->first('money_currency')" :hint="translate('without_it_a_charge_is_shown_and_not_booked')">
                        <input class="form-control" id="k-desk-currency" name="money_currency" maxlength="3" dir="ltr" value="{{ old('money_currency', $desk->money_currency) }}">
                    </x-k.field>
                </div>
                <div class="k-fields">
                    @foreach (CarrierDesk::DECISIONS as $question => $answers)
                        <x-k.field :label="translate($question)" for="k-desk-{{ $question }}" :error="$errors->first($question)" :hint="translate($question . '_hint')">
                            <select class="form-select" id="k-desk-{{ $question }}" name="{{ $question }}">
                                <option value="">{{ translate('not_decided_yet') }}</option>
                                @foreach ($answers as $answer)
                                    <option value="{{ $answer }}" @selected(old($question, $desk->$question) === $answer)>{{ translate($question . '_' . $answer) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                    @endforeach
                    @if ($waysToShareStorage !== [])
                        <x-k.field :label="translate('storage_shared_by')" for="k-desk-storage" :error="$errors->first('storage_shared_by')" :hint="translate('storage_shared_by_hint')">
                            <select class="form-select" id="k-desk-storage" name="storage_shared_by">
                                <option value="">{{ translate('not_decided_yet') }}</option>
                                @foreach ($waysToShareStorage as $way)
                                    <option value="{{ $way->value }}" @selected(old('storage_shared_by', $desk->storage_shared_by?->value) === $way->value)>{{ translate($way->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                    @endif
                </div>
                @if ($desk->takes_statements)
                    <input type="hidden" name="tells_where_fees_are_paid" value="1">
                    <fieldset class="k-depot__switches">
                        <legend class="k-note">{{ translate('fees_a_package_covers_already') }}</legend>
                        @foreach (CarrierDesk::FEES as $fee)
                            <label class="form-check"><input class="form-check-input" type="checkbox" name="fees_in_package[]" value="{{ $fee }}" @checked(in_array($fee, $desk->fees_in_package ?? [], true))> {{ translate('statement_fee_' . $fee) }}</label>
                        @endforeach
                    </fieldset>
                    <div class="k-fields">
                        <x-k.field :label="translate('fees_are_paid_through')" for="k-desk-through" :error="$errors->first('paid_through')" :hint="translate('a_fee_paid_through_a_platform_is_a_cost_there_and_not_here')">
                            <select class="form-select" id="k-desk-through" name="paid_through">
                                <option value="">{{ translate('straight_to_this_company') }}</option>
                                @foreach ((array) config('fulfillment.providers') as $code => $other)
                                    @if ($code !== $here->provider())<option value="{{ $code }}" @selected($desk->paid_through === $code)>{{ $other['label'] ?? $code }}</option>@endif
                                @endforeach
                            </select>
                        </x-k.field>
                    </div>
                @endif
                <x-k.step-up id="k-desk-switches" action="credential_change" />
                <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
            </form>
        </x-k.pane>

        @foreach ($places as $place)
            @if ($place->pattern->needsAContract() && !$place->contract_proved_at)
                <x-k.dialog id="k-prove-{{ $place->id }}" size="narrow" :title="translate('write_its_proof')" :of="$place->name" :lead="translate('goods_are_sent_there_only_after_this')">
                    <form method="POST" action="{{ $here->url('places.prove', ['place' => $place->id]) }}">
                        @csrf
                        <div class="modal-body">
                            <x-k.field :label="translate('where_the_signed_contract_is_kept')" for="k-proof-{{ $place->id }}" required><textarea class="form-control" id="k-proof-{{ $place->id }}" name="proof" rows="2" maxlength="500" required></textarea></x-k.field>
                        </div>
                        <div class="modal-footer"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                    </form>
                </x-k.dialog>
            @endif
            @if ($place->pattern->mayHoldTheGoods())
                <x-k.dialog id="k-owner-{{ $place->id }}" size="narrow" :title="translate('whose_count_is_the_true_one')" :of="$place->name">
                    <form method="POST" action="{{ $here->url('places.owner', ['place' => $place->id]) }}">
                        @csrf
                        <div class="modal-body k-fields">
                            <x-k.field class="is-whole" :label="translate('sku_in_our_shop')" for="k-owner-thing-{{ $place->id }}" required><input class="form-control" id="k-owner-thing-{{ $place->id }}" name="thing" dir="ltr" maxlength="190" required></x-k.field>
                            <x-k.field class="is-whole" :label="translate('whose_count_is_the_true_one')" for="k-owner-of-{{ $place->id }}">
                                <select class="form-select" id="k-owner-of-{{ $place->id }}" name="owner">@foreach (OwnerOfTheCount::cases() as $owner)<option value="{{ $owner->value }}">{{ translate($owner->labelKey()) }}</option>@endforeach</select>
                            </x-k.field>
                        </div>
                        <div class="modal-footer"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                    </form>
                </x-k.dialog>
            @endif
        @endforeach

        @if ($clearances !== null)
            <x-k.pane :title="translate('goods_this_company_takes')" :note="translate('perfume_sprays_and_liquids_wait_until_it_is_written_here')">
                @if ($clearances->isNotEmpty())
                    <div class="k-table-wrap">
                        <table class="k-table k-table--folds">
                            <thead><tr><th>{{ translate('goods') }}</th><th>{{ translate('service') }}</th><th>{{ translate('road') }}</th><th>{{ translate('valid_until') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($clearances as $clearance)
                                    <tr>
                                        <td class="k-cell--grows"><b>{{ translate('goods_kind_' . $clearance->kind) }}</b><p class="k-note"><bdi>{{ $clearance->proof }}</bdi></p></td>
                                        <td><bdi>{{ $clearance->service === '' ? translate('all') : $clearance->service }}</bdi></td>
                                        <td><bdi dir="ltr">{{ $clearance->road === '' ? translate('all') : str_replace(':', ' → ', $clearance->road) }}</bdi></td>
                                        <td>{{ $clearance->valid_until ? dateForItsReaders($clearance->valid_until, 'j M Y') : '—' }}</td>
                                        <td class="k-table__num"><form method="POST" action="{{ $here->url('clearances.withdraw', ['clearance' => $clearance->id]) }}">@csrf<button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate('take_it_back') }}</button></form></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <form method="POST" action="{{ $here->url('clearances') }}" class="k-sheet">
                    @csrf
                    <div class="k-fields">
                        <x-k.field :label="translate('goods')" for="k-clear-kind" :error="$errors->first('kind')" required>
                            <select class="form-select" id="k-clear-kind" name="kind">@foreach (\App\Models\OtoGoodsKind::KINDS as $kind)<option value="{{ $kind }}">{{ translate('goods_kind_' . $kind) }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('service')" for="k-clear-service" :error="$errors->first('service')" :hint="translate('empty_for_all')"><input class="form-control" id="k-clear-service" name="service" maxlength="80" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('from')" for="k-clear-from" :error="$errors->first('from')" :hint="translate('two_letters_of_the_country')"><input class="form-control" id="k-clear-from" name="from" maxlength="2" pattern="[A-Z]{2}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('to')" for="k-clear-to" :error="$errors->first('to')" :hint="translate('two_letters_of_the_country')"><input class="form-control" id="k-clear-to" name="to" maxlength="2" pattern="[A-Z]{2}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('valid_until')" for="k-clear-until" :error="$errors->first('valid_until')"><input class="form-control" type="date" id="k-clear-until" name="valid_until" min="{{ today()->format('Y-m-d') }}"></x-k.field>
                        <x-k.field class="is-whole" :label="translate('where_the_company_says_so')" for="k-clear-proof" :error="$errors->first('proof')" required><input class="form-control" id="k-clear-proof" name="proof" maxlength="500" required></x-k.field>
                    </div>
                    <x-k.step-up id="k-clear-sure" action="credential_change" :words="false" />
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                </form>
            </x-k.pane>
        @endif
    </div>
@endsection
