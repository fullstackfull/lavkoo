@extends('layouts.front-end.app')

@section('title', translate('My_Support_Tickets'))

@section('content')
    <x-lk.area name="letters" script />
    @php($kinds = ['Website problem' => 'website_problem', 'Partner request' => 'partner_request', 'Complaint' => 'complaint', 'Info inquiry' => 'info_inquiry'])
    <x-lk.room :title="translate('support_requests')" :text="$supportTickets->count() > 0 ? translate('write_to_us_and_the_answer_stands_here') : null">
        @if ($supportTickets->count() > 0)
            <x-slot:end><x-lk.button kind="main" icon="plus" data-lk-open="open-ticket">{{ translate('add_new_ticket') }}</x-lk.button></x-slot:end>
            <ul class="lk-cases">
                @foreach ($supportTickets as $ticket)
                    <li class="lk-case lk-pane">
                        <span @class(['lk-case__state', "is-{$ticket->stateForItsCustomer()}"])>{{ translate(['close' => 'it_is_closed', 'answered' => 'we_have_answered', 'pending' => 'we_are_on_it', 'open' => 'it_waits_for_our_answer'][$ticket->stateForItsCustomer()]) }}</span>
                        <h2><a href="{{ route('support-ticket.index', $ticket['id']) }}"><bdi>{{ Str::limit($ticket['subject'], 80) }}</bdi></a></h2>
                        <p><span>{{ translate($kinds[$ticket['type']] ?? $ticket['type']) }}</span><span>{{ dateForItsReaders(date: $ticket['created_at'], format: 'd F Y') }}</span></p>
                        <x-lk.button kind="round" icon="trash" class="lk-case__away" :label="translate('delete')" data-lk-open="delete-ticket" :data-link="route('support-ticket.delete', ['id' => $ticket->id])" />
                    </li>
                @endforeach
            </ul>
            <x-lk.pager :pages="$supportTickets" class="mt-4" />
        @else
            <x-lk.empty scene="chat" :title="translate('is_something_not_as_it_should_be')" :text="translate('write_to_us_with_a_picture_if_it_helps_and_the_answer_stands_here')">
                <x-lk.button kind="main" data-lk-open="open-ticket">{{ translate('write_to_us') }}</x-lk.button>
            </x-lk.empty>
        @endif
    </x-lk.room>

    <x-lk.window id="open-ticket" kind="drawer" :title="translate('write_to_us')" :data-lk-now="$errors->any() ? '1' : null">
        <form action="{{ route('ticket-submit') }}" method="post" id="open-ticket-form" class="lk-tells" enctype="multipart/form-data" data-lk-waits>
            @csrf
            @if ($errors->any())<x-lk.notice kind="wrong">{{ $errors->first() }}</x-lk.notice>@endif
            <fieldset class="lk-tells__kinds">
                <legend>{{ translate('what_is_it_about') }}</legend>
                @foreach ($kinds as $kind => $word)
                    <x-lk.chip><x-slot:input><input type="radio" name="ticket_type" value="{{ $kind }}" @checked(old('ticket_type', 'Website problem') === $kind) required></x-slot:input>{{ translate($word) }}</x-lk.chip>
                @endforeach
            </fieldset>
            <x-lk.field :label="translate('said_in_a_few_words')" for="ticket-subject" needed><input type="text" id="ticket-subject" name="ticket_subject" value="{{ old('ticket_subject') }}" maxlength="150" required></x-lk.field>
            <x-lk.field :label="translate('describe_your_issue')" for="ticket-description"><textarea rows="5" id="ticket-description" name="ticket_description">{{ old('ticket_description') }}</textarea></x-lk.field>
            <fieldset class="lk-tells__kinds">
                <legend>{{ translate('how_much_does_it_hurry') }}</legend>
                @foreach (['Low' => 'low', 'Medium' => 'medium', 'High' => 'high', 'Urgent' => 'urgent'] as $priority => $word)
                    <x-lk.chip><x-slot:input><input type="radio" name="ticket_priority" value="{{ $priority }}" @checked(old('ticket_priority', 'Medium') === $priority) required></x-slot:input>{{ translate($word) }}</x-lk.chip>
                @endforeach
            </fieldset>
            <div class="lk-tells__pictures">
                <label class="lk-sends__kind"><x-lk.icon name="image" /><span>{{ translate('add_pictures_of_it') }}</span><input type="file" id="attachmentfiles" name="image[]" data-picture="ticket_photo" data-largest="{{ min(getFileUploadMaxSize(), 6000 / 1024) }}" data-max-size="{{ min(getFileUploadMaxSize(), 6000 / 1024) }}" accept="{{ getFileUploadFormats(skip: '.svg,.webp') }}" multiple></label>
                <ul class="lk-picks" data-lk-picks data-too-large="{{ translate('File_size_is_too_large') }}" data-word-remove="{{ translate('remove') }}"></ul>
                <x-media-guide for="ticket_photo" />
            </div>
        </form>
        <x-slot:foot><x-lk.button kind="main" wide type="submit" form="open-ticket-form">{{ translate('send') }}</x-lk.button></x-slot:foot>
    </x-lk.window>

    <x-lk.window id="delete-ticket" :title="asked(translate('Delete_this_ticket'))" :text="translate('This_ticket_will_be_removed_from_this_list')">
        <x-slot:foot>
            <x-lk.button kind="back" id="delete-ticket-link" href="#" data-by-post>{{ translate('delete') }}</x-lk.button>
            <x-lk.button kind="line" data-lk-shut>{{ translate('Cancel') }}</x-lk.button>
        </x-slot:foot>
    </x-lk.window>
@endsection
