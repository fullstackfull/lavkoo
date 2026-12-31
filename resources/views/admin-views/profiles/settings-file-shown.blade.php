@php use App\Services\Profiles\Commission\CommissionWords; use App\Services\Profiles\ProfileNames; @endphp
@extends('layouts.admin.app')

@section('title', translate('what_would_change'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('what_would_change')" :subtitle="$file->called" :back="route('admin.profiles.settings-file.index')" :backLabel="translate('these_settings_as_a_file')" />

        <form method="post" action="{{ route('admin.profiles.settings-file.agree', $file->id) }}" class="k-carried" id="carry">
            @csrf
            <input type="hidden" name="seen" value="{{ $seal }}">

            @if ($places->isEmpty() && $switches->isEmpty() && $agreements->isEmpty())
                <x-k.empty icon="check" :title="translate('this_shop_says_the_same_already')" :text="translate('the_file_would_change_nothing_here')" />
            @endif

            @foreach ($places as $where => $changes)
                <x-k.pane :title="$where" class="k-people__room">@include('admin-views.profiles._changes-of-a-file', ['changes' => $changes])</x-k.pane>
            @endforeach

            @if ($switches->isNotEmpty())
                <x-k.pane :title="translate('what_is_on_and_what_is_off')" class="k-people__room">
                    <label class="k-carry__tick"><input type="checkbox" class="k-tick" name="switches" value="1"> <span>{{ translate('turn_these_on_and_off_too_else_they_stay_as_they_are') }}</span></label>
                    @include('admin-views.profiles._changes-of-a-file', ['changes' => $switches])
                </x-k.pane>
            @endif

            @if ($agreements->isNotEmpty())
                <x-k.pane :title="translate('what_people_earn')" class="k-people__room">
                    @if ($agreements->contains('why_not', null))<label class="k-carry__tick"><input type="checkbox" class="k-tick" name="agreements" value="1"> <span>{{ translate('ask_a_second_person_for_these_and_until_then_nobody_earns_by_them') }}</span></label>@endif
                    <ul class="k-carried__list">
                        @foreach ($agreements as $one)
                            <li>
                                <b>{{ $one['type'] ? app(ProfileNames::class)->of($one['type'], 'many') : translate('everybody') }}</b>
                                <span>@if ($one['instead_of'])<s><bdi>{{ CommissionWords::sentence($one['instead_of']) }}</bdi></s>@endif @if ($one['rule'])<bdi class="k-carried__to">{{ CommissionWords::sentence($one['rule']) }}</bdi>@endif</span>
                                @if ($one['why_not'])<small>{{ translate('left_out') }}: {{ $one['why_not'] }}</small>@endif
                            </li>
                        @endforeach
                    </ul>
                </x-k.pane>
            @elseif ($agreementsAreOff)
                <div class="k-word"><x-k.icon name="info" :size="17" /><p>{{ translate('the_file_says_what_people_earn_and_this_shop_has_that_off_so_it_is_left_out') }}</p></div>
            @endif

            @if ($file->content['left_out'] !== [])
                <details class="k-pane k-carried__out"><summary>{{ translate('what_this_shop_does_not_know_and_leaves_out') }} <bdi class="k-num">({{ count($file->content['left_out']) }})</bdi></summary>
                    <ul dir="ltr">@foreach ($file->content['left_out'] as $one)<li>{{ $one }}</li>@endforeach</ul>
                </details>
            @endif
        </form>
        <div class="k-carried__say">
            <form method="post" action="{{ route('admin.profiles.settings-file.throw-away', $file->id) }}">@csrf<button class="k-btn k-btn--ghost">{{ translate('throw_the_file_away') }}</button></form>
            @if ($places->isNotEmpty() || $switches->isNotEmpty() || $agreements->contains('why_not', null))<button form="carry" class="k-btn k-btn--primary">{{ translate('agree_and_change_them') }}</button>@endif
        </div>
    </div>
@endsection
