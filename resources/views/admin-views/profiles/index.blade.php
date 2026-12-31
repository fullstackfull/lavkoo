@php use App\Models\Profile\PublicProfile; use App\Services\Profiles\ProfileSettingWords; @endphp
@extends('layouts.admin.app')

@section('title', translate('people_and_shops'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('people_and_shops')" :subtitle="translate('public_pages_of_the_shops_and_of_the_people_who_recommend')">
            <x-slot:actions>
                @if ($shopsWithout > 0)
                    <form method="post" action="{{ route('admin.profiles.from-shops') }}">@csrf
                        <button class="k-btn k-btn--secondary"><x-k.icon name="building" :size="16" /> {{ translate('a_profile_for_every_shop') }} <span class="k-num">({{ $shopsWithout }})</span></button>
                    </form>
                @endif
                @if (app(\App\Services\Profiles\QuietProfiles::class)->isOn())<a class="k-btn k-btn--secondary" href="{{ route('admin.profiles.quiet.index') }}"><x-k.icon name="clock" :size="16" /> {{ translate('pages_nobody_uses') }}</a>@endif
                <x-k.button variant="primary" icon="plus" :href="route('admin.profiles.create')">{{ translate('new_profile') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.profiles._head', ['at' => 'people'])

        @unless ($isOn)
            <div class="k-word k-word--warning"><x-k.icon name="eye-off" :size="17" /><p>{{ translate('the_profiles_are_off_and_no_customer_sees_them') }} <a href="{{ route('admin.profiles.settings.show') }}">{{ translate('turn_them_on') }}</a></p></div>
        @endunless

        <x-k.data-view :title="translate('all_profiles')" :count="$profiles->total()" :searchPlaceholder="translate('search_by_name')">
            <x-slot:quick>
                <a @class(['k-quick', 'is-on' => requestString('type') === '']) href="{{ request()->fullUrlWithQuery(['type' => null, 'page' => null]) }}" @if (requestString('type') === '') aria-current="true" @endif>{{ translate('all') }}</a>
                @foreach ($types as $id => $type)
                    @if ($type['is_active'])<a class="k-quick" href="{{ request()->fullUrlWithQuery(['type' => $id, 'page' => null]) }}" @if (requestString('type') === (string) $id) aria-current="true" @endif>{{ $type['name'] }}</a>@endif
                @endforeach
            </x-slot:quick>
            @if ($profiles->isEmpty())
                <x-k.empty icon="user" :title="translate('nobody_is_here_yet')" :text="translate('make_a_profile_for_a_shop_or_a_person_and_choose_what_they_recommend')" />
            @else
                <ul class="k-people__list">
                    @foreach ($profiles as $profile)
                        @php $card = $cards[$profile->id]; @endphp
                        <li>
                            <span class="k-people__face">@if ($card['avatar'])<img src="{{ $card['avatar'] }}" alt="" loading="lazy">@else<i aria-hidden="true">{{ $card['initial'] }}</i>@endif</span>
                            <div>
                                <a href="{{ route('admin.profiles.edit', $profile) }}"><bdi>{{ $card['name'] ?: $profile->slug }}</bdi></a>
                                @if ($profile->is_verified)<x-k.icon name="shield-check" :size="16" :label="translate('verified_by_this_shop')" />@endif
                                <small>{{ $types[$profile->type_id]['name'] }}@unless ($types[$profile->type_id]['is_active']) ({{ translate('this_type_is_off') }})@endunless</small>
                            </div>
                            <span @class(['k-people__state', 'is-shown' => $profile->status === PublicProfile::ACTIVE])>{{ ProfileSettingWords::status($profile->status) }}</span>
                            <form method="post" action="{{ route('admin.profiles.look', $profile) }}" target="_blank">@csrf<button class="k-round" aria-label="{{ translate('look_at_the_page') }}: {{ $card['name'] }}" data-k-tip="{{ translate('look_at_the_page') }}"><x-k.icon name="eye" :size="17" /></button></form>
                            <a class="k-round" href="{{ route('admin.profiles.edit', $profile) }}" aria-label="{{ translate('edit') }}: {{ $card['name'] }}" data-k-tip="{{ translate('edit') }}"><x-k.icon name="edit" :size="17" /></a>
                        </li>
                    @endforeach
                </ul>
                <x-slot:pager>{!! $profiles->links() !!}</x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection
