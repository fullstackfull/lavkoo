@extends('layouts.admin.app')

@section('title', translate('second_factor'))

@section('content')
    <x-k.area name="team" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('second_factor')" :subtitle="$person->name" :back="route('admin.settings.phone-access.index')" :backLabel="translate('the_shop_from_the_phone')" />
        <x-k.word tone="warning">{{ translate('this_is_shown_once_and_cannot_be_shown_again') }}</x-k.word>

        <div class="k-newfactor">
            <x-k.pane :title="translate('scan_it_with_the_authenticator_app')">
                @if ($picture)<div class="k-newfactor__picture" role="img" aria-label="{{ translate('scan_it_with_the_authenticator_app') }}">{!! $picture !!}</div>@endif
                <p class="k-note">{{ translate('or_type_this_secret_into_the_app') }}</p>
                <code class="k-newfactor__secret" dir="ltr">{{ trim(chunk_split($factor->secret, 4, ' ')) }}</code>
            </x-k.pane>
            <x-k.pane :title="translate('recovery_codes')" :note="translate('each_works_once_when_the_phone_is_lost')">
                <ul class="k-newfactor__codes" dir="ltr">@foreach ($factor->recoveryCodes as $code)<li><code>{{ $code }}</code></li>@endforeach</ul>
            </x-k.pane>
            <x-k.pane :title="translate('the_six_digits_the_app_shows')" :note="translate('it_is_in_force_only_after_this')">
                <form method="post" action="{{ route('admin.settings.phone-access.confirm', $person->id) }}" class="k-phones__code">
                    @csrf
                    <span class="k-row">
                        <input name="code" class="form-control k-num" dir="ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required aria-label="{{ translate('the_six_digits_the_app_shows') }}">
                        <x-k.button type="submit" variant="primary">{{ translate('confirm') }}</x-k.button>
                    </span>
                </form>
            </x-k.pane>
        </div>
    </div>
@endsection
