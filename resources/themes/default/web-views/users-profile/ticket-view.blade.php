@extends('layouts.front-end.app')

@section('title', translate('support_ticket'))

@section('content')
    <x-lk.area name="letters" script />
    @php
        $state = $ticket->stateForItsCustomer();
        $isShut = $ticket->status === 'close';
        $photosOf = static fn ($letter): array => $letter['attachment'] != null ? (array) ($letter->attachment_full_url ?? []) : [];
        $deskFace = getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop');
        $letters = collect([['key' => 'ticket', 'isMine' => true, 'text' => $ticket['description'], 'files' => $photosOf($ticket), 'at' => $ticket->created_at]])
            ->concat($ticket->conversations->sortBy('id')->map(fn ($letter) => [
                'key' => $letter->id,
                'isMine' => !$letter['admin_id'],
                'face' => $deskFace,
                'text' => $letter['admin_id'] ? $letter['admin_message'] : $letter['customer_message'],
                'files' => $photosOf($letter),
                'at' => $letter->created_at,
            ]));
    @endphp
    <x-lk.room :title="$ticket->subject ?: translate('support_ticket')" :back="translate('support_requests')" :backTo="route('account-tickets')">
        @if (!$isShut)
            <x-slot:end><x-lk.button kind="line" small icon="check" data-by-post :href="route('support-ticket.close', [$ticket['id']])">{{ translate('it_is_solved_close_it') }}</x-lk.button></x-slot:end> @endif
        <p class="lk-case__line">
            <span @class(['lk-case__state', "is-{$state}"])>{{ translate(['close' => 'it_is_closed', 'answered' => 'we_have_answered', 'pending' => 'we_are_on_it', 'open' => 'it_waits_for_our_answer'][$state]) }}</span>
            <span>{{ translate(['Website problem' => 'website_problem', 'Partner request' => 'partner_request', 'Complaint' => 'complaint', 'Info inquiry' => 'info_inquiry'][$ticket->type] ?? $ticket->type) }}</span>
            @if ($ticket->priority)<span>{{ translate('priority') }}: {{ translate(strtolower($ticket->priority)) }}</span>@endif
        </p>
        <div class="lk-chat lk-pane is-case">
            <section class="lk-talks" aria-label="{{ translate('support_ticket') }}">
                <ol class="lk-talk" data-lk-talk>@include('web-views.partials._account-letters', ['letters' => $letters])</ol>
                <div class="lk-talks__line">
                    @if ($isShut)
                        <x-lk.notice kind="good">{{ translate('this_matter_is_closed_open_a_new_ticket_if_something_is_left') }}</x-lk.notice>
                    @else
                        <form action="{{ route('support-ticket.comment', [$ticket['id']]) }}" method="post" enctype="multipart/form-data" data-lk-waits>
                            @csrf
                            @include('web-views.partials._account-writing-line', ['name' => 'comment', 'kinds' => [
                                ['id' => 'f_p_v_up1', 'name' => 'image', 'picture' => 'ticket_reply', 'icon' => 'image', 'title' => translate('pictures'), 'largest' => min(getFileUploadMaxSize(), 5), 'accept' => getFileUploadFormats(skip: '.svg,.gif,.webp')],
                            ]])
                        </form>
                    @endif
                </div>
            </section>
        </div>
    </x-lk.room>
@endsection
