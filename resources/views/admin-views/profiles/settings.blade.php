@php use App\Services\Profiles\ProfileSettingWords; @endphp
@extends('layouts.admin.app')

@section('title', translate('look_and_settings'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        @if ($step === 'store')
            <x-k.page-header :title="translate('look_and_settings')" :subtitle="translate('what_holds_for_every_profile_of_the_shop')">
                @if ($maySwitch && app(\App\Services\Profiles\Carry\BringSettingsIn::class)->isOn())
                    <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('admin.profiles.settings-file.index') }}"><x-k.icon name="file" :size="16" /> {{ translate('these_settings_as_a_file') }}</a></x-slot:actions>
                @endif
            </x-k.page-header>
            @include('admin-views.profiles._head', ['at' => 'settings'])
        @else
            <x-k.page-header :title="$called" :subtitle="$step === 'type' ? translate('what_holds_for_everybody_of_this_type') : translate('what_holds_for_this_profile_alone')"
                             :back="$step === 'type' ? route('admin.profiles.types.index') : route('admin.profiles.edit', $id)" :backLabel="$step === 'type' ? translate('types_and_their_names') : $called" />
        @endif

        @php $__address = $step === 'store' ? [] : ['step' => $step, 'id' => $id]; @endphp
        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><p>{{ $errors->first() }}</p></div>@endif
        @if ($sheet->draft !== null)
            <div class="k-word k-word--warning"><x-k.icon name="clock" :size="17" />
                <p>{{ $sheet->publish_at ? translate('this_draft_will_be_in_force_at') . ': ' . dateForItsReaders($sheet->publish_at, 'j F Y g:i A') : translate('you_see_a_draft_which_customers_do_not_see') }}</p>
                <form method="post" action="{{ route('admin.profiles.settings.drop-draft', $__address) }}">@csrf<button class="k-btn k-btn--ghost">{{ translate('throw_the_draft_away') }}</button></form>
            </div>
        @endif

        <form method="post" action="{{ route('admin.profiles.settings.save', $__address) }}" class="k-pane k-sheet" id="settings-of-the-profiles">
            @csrf
            <input type="hidden" name="seen" value="{{ $sheet->revision ?? 0 }}">
            @foreach ($groups as $group => $keys)
                @php $__isLocked = !$maySwitch && in_array($group, \App\Services\Profiles\ProfileSettingRegistry::SWITCHES, true); @endphp
                <x-k.part :title="ProfileSettingWords::group($group)" :lead="$__isLocked ? translate('only_the_main_administrator_changes_these') : ($group === 'door' ? translate('nothing_they_change_is_seen_before_you_approve_it') : null)">
                    @if ($__isLocked)<fieldset disabled>@endif
                    @foreach ($keys as $key => $rule)
                        @include('admin-views.profiles._setting', ['above' => $above($key), 'value' => old('settings', $values)[$key] ?? null])
                    @endforeach
                    @if ($__isLocked)</fieldset>@endif
                </x-k.part>
            @endforeach
            <x-k.part :title="translate('put_it_in_force_later')">
                <x-k.line :label="translate('day_and_hour')" for="publish_at" kind="middle" :hint="translate('choose_a_time_and_press_keep_as_a_draft')"><input class="form-control" type="datetime-local" id="publish_at" name="publish_at" value="{{ $sheet->publish_at?->format('Y-m-d\TH:i') }}"></x-k.line>
            </x-k.part>
            <x-k.save>
                <button type="submit" name="do" value="look" formtarget="_blank" class="btn btn-secondary px-4">{{ translate('look_before_publishing') }}</button>
                <button type="submit" name="do" value="draft" class="btn btn-secondary px-4">{{ translate('keep_as_a_draft') }}</button>
                <button type="submit" name="do" value="publish" class="btn btn-primary px-4">{{ translate('publish') }}</button>
            </x-k.save>
        </form>

        @if ($history->isNotEmpty())
            <x-k.pane :title="translate('earlier_settings')" class="k-people__room k-people__history">
                <ol>
                    @foreach ($history as $revision)
                        <li>
                            <span class="k-num">{{ $revision->revision }}</span>
                            <div>
                                <b>{{ dateForItsReaders($revision->created_at, 'j F Y g:i A') }}</b>
                                <small>@foreach ($revision->values as $key => $said)<span>{{ ProfileSettingWords::name($key) }}: {{ ProfileSettingWords::answer($key, $said) }}</span>@endforeach</small>
                            </div>
                            @if ($revision->revision === $sheet->revision)<span class="k-people__state is-shown">{{ translate('in_force_now') }}</span>
                            @else<form method="post" action="{{ route('admin.profiles.settings.go-back', $revision->id) }}">@csrf<button class="k-btn k-btn--ghost"><x-k.icon name="history" :size="16" /> {{ translate('go_back_to_these') }}</button></form>@endif
                        </li>
                    @endforeach
                </ol>
            </x-k.pane>
        @endif
    </div>
@endsection
