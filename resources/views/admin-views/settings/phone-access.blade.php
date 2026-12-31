@php
    use App\Services\Staff\AdminStepUp;

    $comma = session('direction') === 'rtl' ? '، ' : ', ';
    $severalMarkets = count($markets) > 1;
    $grant = $chosen['grant'] ?? null;
    $heldKeys = (array) old('keys', $grant ? $grant->capabilityList() : ['overview', 'markets', 'alerts', 'audit', 'sessions']);
    $heldMarkets = (array) old('countries', $grant ? ($grant->countryList() ?? array_keys($markets)) : ($severalMarkets ? [] : array_keys($markets)));
    $isAsked = $state['may_give'] && ($chosen !== null || $errors->any() || old('admin_id') !== null || $people->isEmpty());
@endphp
@extends('layouts.admin.app')

@section('title', translate('the_shop_from_the_phone'))

@section('content')
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('the_shop_from_the_phone')" :subtitle="translate('who_may_manage_the_shop_in_the_management_app_and_with_which_keys')"
                         :back="route('admin.settings.index')" :backLabel="translate('All_Settings')">
            @if ($state['may_give'])
                <x-slot:actions><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('give_access') }}</x-k.button></x-slot:actions>
            @endif
        </x-k.page-header>

        @if (!$state['ready'])
            <x-k.empty scene="door" :title="translate('the_database_update_has_not_run')" :text="translate('access_can_be_given_as_soon_as_the_update_has_run')" />
        @else
            @unless ($state['app_is_on'])
                <x-k.word>{{ translate('the_management_app_is_switched_off_on_the_server_so_nobody_can_sign_in_yet') }}. {{ translate('the_technician_switches_it_on_with') }} <code dir="ltr">GCC_PLATFORM_ADMIN_ENABLED</code></x-k.word>
            @endunless
            @unless ($state['may_give'])
                <x-k.word>{{ translate('giving_access_on_this_page_is_switched_off_and_withdrawing_it_always_works') }}. {{ translate('the_technician_switches_it_on_with') }} <code dir="ltr">GCC_PLATFORM_ADMIN_ACCESS_FROM_PANEL</code></x-k.word>
            @endunless
            @unless ($state['second_factor_is_asked'])
                <x-k.word tone="danger">{{ translate('the_server_does_not_ask_for_the_second_factor_which_is_only_for_a_test_server') }}</x-k.word>
            @endunless

            @if ($state['may_give'])
                <x-k.maker :open="$isAsked">
                    <form method="post" action="{{ route('admin.settings.phone-access.give') }}" class="k-pane k-sheet k-phonekeys" data-k-rights>
                        @csrf
                        <x-k.part :title="$chosen ? translate('change_the_access') : translate('give_access')" :lead="translate('it_replaces_the_access_this_person_has_now')">
                            <div class="k-fields k-part__fields">
                                <x-k.field :label="translate('employee')" for="phone-admin" required :error="$errors->first('admin_id')">
                                    <select id="phone-admin" name="admin_id" class="form-control" required>
                                        <option value="">{{ translate('choose_an_employee') }}</option>
                                        @foreach ($employees as $employee)
                                            <option value="{{ $employee->id }}" @selected((int) old('admin_id', $chosen['admin']->id ?? 0) === $employee->id)>{{ sideBySide([$employee->name, $employee->email]) }}</option>
                                        @endforeach
                                    </select>
                                </x-k.field>
                                <x-k.field :label="translate('the_last_day')" for="phone-until" :hint="translate('leave_it_empty_for_no_end')" :error="$errors->first('until')">
                                    <input id="phone-until" type="date" name="until" class="form-control" min="{{ now()->toDateString() }}" value="{{ old('until', $grant?->expires_at?->toDateString()) }}">
                                </x-k.field>
                            </div>
                            @if ($severalMarkets)
                                <fieldset class="k-phonekeys__markets">
                                    <legend>{{ translate('in_which_markets') }}</legend>
                                    @foreach ($markets as $code => $name)
                                        <label class="k-right" for="phone-market-{{ $code }}">
                                            <input type="checkbox" class="form-check-input" id="phone-market-{{ $code }}" name="countries[]" value="{{ $code }}" @checked(in_array($code, $heldMarkets, true))>
                                            <span>{{ $name }}</span>
                                        </label>
                                    @endforeach
                                </fieldset>
                                @error('countries')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                            @else
                                <input type="hidden" name="countries[]" value="{{ array_key_first($markets) }}">
                            @endif
                        </x-k.part>

                        <x-k.part :title="translate('which_keys')" :lead="translate('every_key_is_off_until_it_is_given_here_by_name')">
                            @error('keys')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                            <div class="k-byname">
                                @foreach ($rooms as $room)
                                    <fieldset class="k-byname__room" data-k-room="">
                                        <legend><x-k.icon :name="$room['icon']" :size="18" />{{ $room['name'] }}</legend>
                                        <div class="k-segments k-byname__ways" data-k-segments role="group" aria-label="{{ $room['name'] }}">
                                            <button type="button" data-k-grant="all">{{ translate('everything') }}</button>
                                            <button type="button" data-k-grant="">{{ translate('nothing') }}</button>
                                        </div>
                                        <div class="k-byname__rights">
                                            @foreach ($room['keys'] as $key => $one)
                                                <label class="k-right" for="phone-key-{{ $key }}">
                                                    <input type="checkbox" class="form-check-input module-permission" id="phone-key-{{ $key }}" name="keys[]" value="{{ $key }}" @checked(in_array($key, $heldKeys, true))>
                                                    <span>{{ $one['name'] }}@if ($one['is_an_act'])<small class="k-right__act">{{ translate('it_changes_something') }}</small>@endif</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endforeach
                            </div>
                        </x-k.part>

                        <x-k.part :title="translate('your_word_for_it')">
                            <div class="k-fields k-part__fields">
                                <x-k.field :label="translate('where_the_approval_of_the_owner_is_written')" for="phone-approval" :hint="translate('needed_as_soon_as_one_key_changes_something')" :error="$errors->first('approval')">
                                    <input id="phone-approval" name="approval" class="form-control" maxlength="255" value="{{ old('approval') }}">
                                </x-k.field>
                                <x-k.field :label="translate('your_own_password')" for="phone-password" required>
                                    <input id="phone-password" type="password" name="{{ AdminStepUp::PASSWORD_FIELD }}" class="form-control" required autocomplete="off" maxlength="100">
                                </x-k.field>
                            </div>
                        </x-k.part>
                        <x-k.save making><x-k.button type="submit" variant="primary">{{ translate('give_access') }}</x-k.button></x-k.save>
                    </form>
                </x-k.maker>
            @endif

            @if ($people->isEmpty())
                <x-k.empty icon="smartphone" :title="translate('nobody_manages_the_shop_from_a_phone')" />
            @else
                <ul class="k-phones">
                    @foreach ($people as $one)
                        @include('admin-views.settings.partials._phone-of', $one)
                    @endforeach
                </ul>
            @endif

            @if ($changes->isNotEmpty())
                <x-k.pane class="k-phones__trail" :title="translate('the_last_changes')">
                    <ol class="k-story">
                        @foreach ($changes as $line)
                            <x-k.moment :name="sideBySide([translate('phone_line_' . str_replace('.', '_', $line->action)), $people->first(static fn (array $one): bool => $one['admin']->id === $line->admin_id)['admin']->name ?? '#' . $line->admin_id])"
                                        :when="dateForItsReaders(date: $line->created_at, format: 'j F Y, H:i')"
                                        :state="$line->action === 'mfa.confirm_failed' ? 'bad' : null">
                                {{ ($line->context['source'] ?? null) === 'panel' ? translate('on_this_page') : translate('on_the_server') }}
                            </x-k.moment>
                        @endforeach
                    </ol>
                </x-k.pane>
            @endif
        @endif
    </div>
@endsection
