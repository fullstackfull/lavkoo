@extends('layouts.admin.app')

@section('title', translate('these_settings_as_a_file'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('these_settings_as_a_file')" :subtitle="translate('out_of_this_shop_and_into_another_without_any_person_or_account')" :back="route('admin.profiles.settings.show')" :backLabel="translate('look_and_settings')" />
        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><p>{{ $errors->first() }}</p></div>@endif

        <div class="k-carry">
            <form method="post" action="{{ route('admin.profiles.settings-file.take-out') }}" class="k-pane k-carry__out">
                @csrf
                <h2 class="k-title">{{ translate('take_them_out') }}</h2>
                <p>{{ translate('the_file_holds_the_settings_of_the_shop_its_countries_and_its_types_and_what_they_are_called') }}</p>
                @if ($withAgreements)
                    <label class="k-carry__tick"><input type="checkbox" class="k-tick" name="agreements" value="1"> <span>{{ translate('what_everybody_or_a_type_earns_too') }}</span></label>
                @endif
                <button class="k-btn k-btn--secondary"><x-k.icon name="download" :size="16" /> {{ translate('take_the_file') }}</button>
            </form>

            <form method="post" action="{{ route('admin.profiles.settings-file.bring-in') }}" enctype="multipart/form-data" class="k-pane k-carry__in">
                @csrf
                <h2 class="k-title">{{ translate('bring_those_of_another_shop_in') }}</h2>
                <label for="settings-file">{{ translate('the_file_of_the_other_shop') }}</label>
                <input type="file" class="form-control" data-picture="profile_settings_file" id="settings-file" name="settings_file" accept="application/json,.json" required>
                <x-media-guide for="profile_settings_file" />
                <p>{{ translate('you_see_what_would_change_first_and_nothing_changes_before_you_agree') }}</p>
                <button class="k-btn k-btn--primary">{{ translate('show_what_would_change') }}</button>
            </form>
        </div>

        @if ($files->isNotEmpty())
            <x-k.pane :title="translate('files_brought_in')" class="k-people__room k-people__history k-carry__files">
                <ol>
                    @foreach ($files as $file)
                        <li>
                            <span class="k-num">{{ $file->id }}</span>
                            <div>
                                <b><bdi>{{ $file->called }}</bdi></b>
                                <small>
                                    <span>{{ dateForItsReaders($file->agreed_at ?? $file->created_at, 'j F Y g:i A') }}</span>
                                    @if ($file->after)<span>{{ translate('settings_it_changed') }}: <bdi class="k-num">{{ number_format(array_sum(array_map(count(...), $file->after))) }}</bdi></span>@endif
                                    @if ($file->taken_back_at)<span>{{ translate('taken_back_on') }} {{ dateForItsReaders($file->taken_back_at, 'j F Y g:i A') }}</span>@endif
                                </small>
                            </div>
                            @if ($file->isWaiting())<a class="k-btn k-btn--ghost" href="{{ route('admin.profiles.settings-file.show', $file->id) }}">{{ translate('show_what_would_change') }}</a>
                            @elseif ($file->isInForce())<form method="post" action="{{ route('admin.profiles.settings-file.take-back', $file->id) }}">@csrf<button class="k-btn k-btn--ghost"><x-k.icon name="history" :size="16" /> {{ translate('take_the_file_back') }}</button></form>
                            @else<span class="k-people__state">{{ translate('it_was_taken_back') }}</span>@endif
                        </li>
                    @endforeach
                </ol>
                {!! $files->links() !!}
            </x-k.pane>
        @endif
    </div>
@endsection
