@use('App\Services\Audience\Audiences')
@use('App\Services\Storefront\StorefrontChoice')
@extends('layouts.admin.app')

@section('title', translate('groups_and_newsletter'))

@section('content')
    <x-k.area name="messages" script />
    <div class="content container-fluid k-messages">
        <x-k.page-header :title="translate('groups_and_newsletter')" :subtitle="translate('write_once_choose_who_reads_it_try_it_on_yourself_and_then_let_it_leave')">
            <x-slot:actions><x-k.button :href="route('admin.commerce.segments.index')">{{ translate('the_groups_of_customers') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        <x-k.bench>
            <form action="{{ route('admin.customer-messages.groups.store') }}" method="post" class="k-pane k-sheet" data-k-needs>
                @csrf
                <x-k.part :title="translate('what_does_it_say')">
                    <div class="k-part__fields">
                        <x-k.field :label="translate('commerce_word_title')" for="group-title" required :hint="translate('a_phone_shows_about_forty_letters_of_a_title')">
                            <input type="text" name="title" id="group-title" class="form-control" dir="auto" maxlength="150" value="{{ old('title') }}" required>
                        </x-k.field>
                        <x-k.field :label="translate('the_words')" for="group-text" required>
                            <textarea name="description" id="group-text" class="form-control" dir="auto" rows="5" maxlength="5000" required>{{ old('description') }}</textarea>
                        </x-k.field>
                        <x-k.field :label="translate('the_page_it_opens')" for="group-link" :hint="translate('empty_means_the_front_page_of_the_shop')">
                            <input type="url" name="link" id="group-link" class="form-control" dir="ltr" maxlength="500" placeholder="https://" value="{{ old('link') }}">
                            @error('link')<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
                        </x-k.field>
                    </div>
                </x-k.part>
                <x-k.part :title="translate('who_reads_it')" :lead="translate('only_those_of_them_who_agreed_to_offers_get_it')">
                    <div class="k-part__fields">
                        @if ($markets !== [])
                            <x-k.field :label="translate('the_shop_that_speaks')" for="group-market" required>
                                <select name="market" id="group-market" class="form-control" required>
                                    @foreach ($markets as $market)
                                        <option value="{{ $market }}" @selected(old('market') === $market)>{{ StorefrontChoice::nameOf($market) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                        @endif
                        <x-k.field :label="translate('the_group')" for="group-audience" required>
                            <select name="audience" id="group-audience" class="form-control" required>
                                @foreach ($audiences as $word => $name)
                                    <option value="{{ $word }}" @selected(old('audience') === $word)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('how_it_reaches_them')" :hint="translate('each_person_gets_it_once_by_the_first_of_these_that_reaches_them_the_newsletter_always_goes_by_email')">
                            <div class="k-answers" role="group" aria-label="{{ translate('how_it_reaches_them') }}">
                                @foreach ($channels as $channel)
                                    <label class="k-answer"><input type="checkbox" name="channels[]" value="{{ $channel }}" @checked(in_array($channel, (array) old('channels', $channels), true))><span>{{ translate($channel === 'push' ? 'push_notification' : $channel) }}</span></label>
                                @endforeach
                            </div>
                            @error('channels')<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
                        </x-k.field>
                    </div>
                </x-k.part>
                <x-k.save :making="true">
                    <x-k.button type="submit" variant="primary">{{ translate('keep_it_and_see_who_gets_it') }}</x-k.button>
                </x-k.save>
            </form>
            <x-slot:side>
                @component('admin-views.notification.partials._phone', ['note' => $missing ?? translate('nothing_leaves_before_you_say_so_on_the_next_page'), 'title' => old('title'), 'text' => old('description')])
                    <p class="k-lockscreen__to"><span>{{ translate('it_goes_to') }}</span> <b data-k-mirror="audience">{{ $audiences[Audiences::CUSTOMERS] }}</b></p>
                @endcomponent
            </x-slot:side>
        </x-k.bench>

        <x-k.data-view :title="translate('what_was_written')" :count="$written->total()" :searchable="false">
            @if ($written->isEmpty())
                <x-k.empty scene="megaphone" :title="translate('nothing_written_yet')" :text="translate('the_first_message_will_stand_here')" />
            @else
                <ol class="k-groups">
                    @foreach ($written as $message)
                        @php
                            $result = $results[$message->id] ?? null;
                        @endphp
                        <li>
                            <a class="k-ringing" href="{{ route('admin.customer-messages.groups.show', ['message' => $message->id]) }}">
                                <span class="k-ringing__said">
                                    <b class="k-ringing__title" dir="auto">{{ $message->title }}</b>
                                    <span class="k-ringing__text" dir="auto">{{ $message->text }}</span>
                                </span>
                            </a>
                            <x-k.facts :items="[
                                [translate('the_group'), $audiences[$message->audience] ?? translate('a_group_that_no_longer_exists')],
                                [translate('sent'), $result === null ? null : number_format($result['sent'])],
                                [translate('opened'), $result === null ? null : number_format($result['opened'])],
                            ]" />
                            @include('admin-views.customer-messages.groups._state', ['message' => $message])
                        </li>
                    @endforeach
                </ol>
                <x-slot:pager>{!! $written->links() !!}</x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection
