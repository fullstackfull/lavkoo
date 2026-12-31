@php use App\Models\Profile\ProfileMember; use App\Services\Profiles\Members\MemberAccounts; use App\Services\Profiles\Members\MemberPrincipal; use App\Services\Profiles\ProfileSettingWords; @endphp
@extends('layouts.admin.app')

@section('title', translate('their_own_changes'))

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('their_own_changes')" :subtitle="translate('people_who_look_after_their_own_page_and_what_they_want_to_change_there')" />
        @include('admin-views.profiles._head', ['at' => 'members'])

        @unless ($isOpen)<div class="k-word k-word--warning"><x-k.icon name="lock" :size="17" /><p>{{ translate('nobody_can_sign_in_to_their_page_now') }} <a href="{{ route('admin.profiles.settings.show') }}">{{ translate('look_and_settings') }}</a></p></div>@endunless
        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if ($link = session('link_of_the_member'))
            <section class="k-pane k-people__room k-people__link" aria-label="{{ translate('the_link_for_this_person') }}">
                <h2 class="k-title">{{ translate('the_link_for_this_person') }}</h2>
                <p>{{ translate('give_it_to_them_yourself_it_is_shown_only_now_and_opens_for') }} {{ MemberAccounts::DAYS_OF_AN_INVITATION }} {{ translate('days') }}</p>
                <div><input class="form-control" type="text" readonly dir="ltr" value="{{ $link }}" aria-label="{{ translate('the_link_for_this_person') }}"><button type="button" class="k-btn k-btn--primary" data-k-copy="{{ $link }}" data-k-copied="{{ translate('copied_successfully') }}"><x-k.icon name="copy" :size="16" /> {{ translate('copy') }}</button></div>
            </section>
        @endif

        @includeWhen($asking !== null, 'admin-views.profiles._who-asks')

        <x-k.pane class="k-people__room" :title="translate('they_wait_for_your_word')" :note="$waiting->isEmpty() ? null : (string) $waiting->count()">
            @if ($waiting->isEmpty())
                <x-k.empty icon="check-circle" :title="translate('nothing_waits_now')" :text="translate('when_somebody_sends_a_change_it_stands_here')" />
            @else
                <ul class="k-people__list">
                    @foreach ($waiting as $change)
                        <li>
                            <x-k.avatar :name="$change->profile->displayName()" />
                            <div><a href="{{ route('admin.profiles.members.compare', $change) }}"><bdi>{{ $change->profile->displayName() ?: $change->profile->slug }}</bdi></a><small>{{ sideBySide(array_map(ProfileSettingWords::ability(...), array_intersect(MemberPrincipal::ABILITIES, array_keys($change->content)))) }}</small></div>
                            <span class="k-people__state">{{ dateForItsReaders($change->sent_at, 'j F g:i A') }}</span>
                            <a class="k-btn k-btn--primary" href="{{ route('admin.profiles.members.compare', $change) }}">{{ translate('compare') }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-k.pane>

        <x-k.pane class="k-people__room" :title="translate('who_looks_after_which_page')" :note="$members->total() ? (string) $members->total() : null">
            @if ($members->isEmpty())
                <x-k.empty icon="user-plus" :title="translate('nobody_was_invited_yet')" :text="translate('invite_a_person_whose_page_you_made_already')" />
            @endif
            @foreach ($members as $member)
                @php $__isStopped = $member->state === ProfileMember::STOPPED; @endphp
                <details class="k-people__member">
                    <summary>
                        <x-k.avatar :name="$member->profile->displayName()" />
                        <span><b><bdi>{{ $member->profile->displayName() ?: $member->profile->slug }}</bdi></b><small><bdi dir="ltr">{{ $member->account?->email }}</bdi></small></span>
                        <span @class(['k-people__state', 'is-shown' => $member->state === ProfileMember::ACTIVE])>{{ ProfileSettingWords::memberState($member->state) }}</span>
                        <x-k.icon name="chevron-down" :size="17" />
                    </summary>
                    <form method="post" action="{{ route('admin.profiles.members.allow', $member) }}">
                        @csrf
                        <b>{{ translate('what_they_may_change') }}</b>
                        @include('admin-views.profiles._abilities', ['chosen' => $member->abilities])
                        <div class="k-people__do">
                            <a class="k-btn k-btn--ghost" href="{{ route('admin.profiles.edit', $member->profile_id) }}">{{ translate('open_the_page') }}</a>
                            @if ($__isStopped)
                                <button class="k-btn k-btn--secondary" formaction="{{ route('admin.profiles.members.let-in', $member) }}">{{ translate('let_them_in_again') }}</button>
                            @else
                                <button class="k-btn k-btn--ghost" formaction="{{ route('admin.profiles.members.stop', $member) }}" data-k-sure="{{ translate('this_person_cannot_sign_in_any_more_question') }}">{{ translate('do_not_let_them_in') }}</button>
                                <button class="k-btn k-btn--secondary" formaction="{{ route('admin.profiles.members.link', $member) }}"><x-k.icon name="link" :size="16" /> {{ translate('a_new_link') }}</button>
                            @endif
                            <button class="k-btn k-btn--primary">{{ translate('save') }}</button>
                        </div>
                    </form>
                </details>
            @endforeach
            {!! $members->links() !!}
        </x-k.pane>

        <details class="k-people__new" @if ($errors->any()) open @endif>
            <summary><x-k.icon name="user-plus" :size="17" /> {{ translate('invite_a_person') }}</summary>
            @if ($pages->isEmpty())
                <x-k.pane class="k-people__room"><x-k.empty icon="user" :title="translate('make_the_page_of_this_person_first')"><x-slot:action><x-k.button variant="primary" icon="plus" :href="route('admin.profiles.create')">{{ translate('new_profile') }}</x-k.button></x-slot:action></x-k.empty></x-k.pane>
            @else
                <form method="post" action="{{ route('admin.profiles.members.invite') }}" class="k-pane k-sheet">
                    @csrf
                    <x-k.part :title="translate('invite_a_person')" :lead="translate('nothing_is_sent_you_get_a_link_and_give_it_to_them')">
                        <x-k.line :label="translate('their_page')" for="profile_id" kind="middle">@include('admin-views.profiles._pages', ['id' => 'profile_id'])</x-k.line>
                        @foreach (['f_name' => [translate('first_name'), 'text', 30], 'l_name' => [translate('last_name'), 'text', 30], 'email' => [translate('email'), 'email', 80]] as $name => [$label, $type, $most])
                            <x-k.line :label="$label" :for="$name" kind="middle"><input class="form-control" type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" maxlength="{{ $most }}" value="{{ old($name) }}" autocomplete="off" dir="{{ $type === 'email' ? 'ltr' : 'auto' }}" required></x-k.line>
                        @endforeach
                        <x-k.line :label="translate('what_they_may_change')" kind="whole">@include('admin-views.profiles._abilities', ['chosen' => old('abilities', MemberPrincipal::ABILITIES)])</x-k.line>
                    </x-k.part>
                    <div class="k-people__do"><button class="k-btn k-btn--primary">{{ translate('make_the_link') }}</button></div>
                </form>
            @endif
        </details>

        @if ($isTaking && $pages->isNotEmpty() && $applicants->isNotEmpty())
            <details class="k-people__new">
                <summary><x-k.icon name="users" :size="17" /> {{ translate('take_somebody_from_the_applications') }}</summary>
                <form method="post" action="{{ route('admin.profiles.members.applications') }}" class="k-pane k-sheet">
                    @csrf
                    <x-k.part :title="translate('take_somebody_from_the_applications')" :lead="translate('they_look_after_a_page_and_do_not_sell_and_this_cannot_be_turned_back')">
                        <x-k.line :label="translate('who_applied')" for="seller_id" kind="middle">
                            <select class="form-select" id="seller_id" name="seller_id" required>
                                @foreach ($applicants as $applicant)<option value="{{ $applicant->id }}">{{ sideBySide([trim($applicant->f_name . ' ' . $applicant->l_name), $applicant->shop?->name]) }}</option>@endforeach
                            </select>
                        </x-k.line>
                        <x-k.line :label="translate('their_page')" for="page-of-the-applicant" kind="middle">@include('admin-views.profiles._pages', ['id' => 'page-of-the-applicant'])</x-k.line>
                        <x-k.line :label="translate('what_they_may_change')" kind="whole">@include('admin-views.profiles._abilities', ['chosen' => MemberPrincipal::ABILITIES])</x-k.line>
                    </x-k.part>
                    <div class="k-people__do"><button class="k-btn k-btn--primary" data-k-sure="{{ translate('they_will_not_be_a_seller_question') }}">{{ translate('let_them_look_after_the_page') }}</button></div>
                </form>
            </details>
        @endif
    </div>
@endsection
