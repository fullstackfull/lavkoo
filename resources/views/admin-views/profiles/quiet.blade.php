@php use App\Services\Profiles\ProfileNames; $__names = app(ProfileNames::class); @endphp
@extends('layouts.admin.app')

@section('title', translate('pages_nobody_uses'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('pages_nobody_uses')" :subtitle="translate('days_without_a_change_an_opened_link_or_an_order') . ': ' . $days" :back="route('admin.profiles.index')" :backLabel="translate('people_and_shops')" />
        @unless ($areOpeningsCounted)<div class="k-word k-word--warning"><x-k.icon name="alert" :size="17" /><p>{{ translate('this_shop_does_not_count_how_often_a_link_is_opened_so_look_at_each_page_first') }}</p></div>@endunless
        <x-k.pane class="k-people__room">
            @if ($pages->isEmpty())
                <x-k.empty icon="check" :title="translate('every_page_is_used')" :text="translate('pages_stand_here_once_nothing_happened_on_them_for_so_long')" />
            @else
                <form method="post" action="{{ route('admin.profiles.quiet.hide') }}" class="k-quiet">
                    @csrf
                    <ul>
                        @foreach ($pages as $one)
                            <li>
                                <label><input type="checkbox" name="profiles[]" value="{{ $one['profile']->id }}"><b><bdi>{{ $one['profile']->displayName() }}</bdi></b><small>{{ $__names->of($one['profile']->type, 'one') }}</small></label>
                                <small>{{ translate('last_change') }}: {{ dateForItsReaders($one['last'], 'j F Y') }}</small>
                                <a class="k-btn k-btn--ghost" href="{{ route('admin.profiles.edit', $one['profile']) }}">{{ translate('open') }}</a>
                            </li>
                        @endforeach
                    </ul>
                    <p>{{ translate('a_hidden_page_loses_nothing_and_can_be_shown_again_at_any_time') }}</p>
                    <button class="k-btn k-btn--primary">{{ translate('hide_the_chosen_pages') }}</button>
                </form>
            @endif
        </x-k.pane>
    </div>
@endsection
