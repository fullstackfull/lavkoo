@extends('layouts.admin.app')

@section('title', translate('chatting_Page'))

@php
    use App\Services\Support\WhatWasSaid;
    use Illuminate\Support\Str;

    $isRiders = request('type') == 'delivery-man';
    $people = $allChattingUsers ?? collect();
    $unread = $countUnreadMessages ?? [];
@endphp

@section('content')
    <x-k.area name="talk" script />
    <div class="content container-fluid">
        <div class="k-parley is-chat {{ $people->isEmpty() ? 'is-alone' : '' }}" data-k-parley>
            <div class="k-parley__who">
                <header class="k-parley__find">
                    <h1>{{ translate('messages') }}</h1>
                    <nav class="k-segments k-parley__states" data-k-segments aria-label="{{ translate('messages') }}">
                        <a href="{{ route('admin.messages.index', ['type' => 'customer']) }}" @unless ($isRiders) aria-current="true" class="is-active" @endunless>{{ translate('customers') }}</a>
                        <a href="{{ route('admin.messages.index', ['type' => 'delivery-man']) }}" @if ($isRiders) aria-current="true" class="is-active" @endif>{{ translate('delivery_men') }}</a>
                    </nav>
                    @if ($people->isNotEmpty())
                        <form id="chat-search-form" role="search">
                            <x-k.icon name="search" :size="18" />
                            <input type="search" id="myInput" placeholder="{{ translate('search_in_the_conversations') }}" aria-label="{{ translate('search_in_the_conversations') }}">
                        </form>
                    @endif
                </header>
                @if ($people->isEmpty())
                    <x-k.empty scene="chat" :title="translate('nobody_wrote_a_message_yet')" :text="$isRiders ? translate('messages_of_delivery_men_appear_here') : translate('messages_of_customers_appear_here')" />
                @else
                    <div class="k-parley__people">
                        <ol class="k-parley__list" data-k-list data-k-people="{{ route('admin.messages.message') }}?{{ $isRiders ? 'delivery_man_id' : 'user_id' }}=" data-k-not-read="{{ translate('something_went_wrong') }}">
                            @foreach ($people as $chatting)
                                @php
                                    $person = $isRiders ? $chatting->deliveryMan : $chatting->customer;
                                    $name = trim("{$person['f_name']} {$person['l_name']}");
                                    $isHere = $person['id'] === $lastChatUser['id'];
                                    $isOurs = !$chatting['sent_by_customer'] && !$chatting['sent_by_delivery_man'];
                                    $many = $unread[$person['id']] ?? 0;
                                @endphp
                                <li class="k-parley__one {{ $isHere ? 'is-here' : '' }} {{ $many ? 'is-new' : '' }}">
                                    <button type="button" data-user-id="{{ $person['id'] }}" @if ($isHere) aria-current="true" @endif>
                                        <x-k.avatar class="k-face" :name="$name" :src="data_get($person->image_full_url, 'status') == 200 ? getStorageImages(path: $person->image_full_url, type: 'backend-profile') : null" />
                                        <span class="k-parley__name"><b><bdi>{{ $name }}</bdi></b>@if ($chatting['created_at'])<time datetime="{{ $chatting['created_at']->toIso8601String() }}" title="{{ dateForItsReaders($chatting['created_at'], 'j F Y, g:i A') }}">{{ dateForItsReaders($chatting['created_at'], $chatting['created_at']->isToday() ? 'g:i A' : ($chatting['created_at']->isCurrentYear() ? 'j M' : 'j M Y')) }}</time>@endif</span>
                                        <span class="k-parley__first"><i data-k-ours @unless ($isOurs) hidden @endunless><x-k.icon name="check" :size="14" :label="translate('our_answer')" /></i><span dir="auto">{{ Str::limit(WhatWasSaid::inOneLine(message: $chatting), 90) }}</span></span>
                                        @if ($many)<span class="k-parley__many"><span class="visually-hidden">{{ translate('messages_not_read') }}</span> {{ number_format($many) }}</span>@endif
                                        <span class="visually-hidden">{{ $person['country_code'] }}{{ $person['phone'] }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ol>
                        <p class="k-parley__nobody" data-k-nobody hidden>{{ translate('nobody_of_that_name_wrote') }}</p>
                    </div>
                @endif
            </div>
            @if (isset($lastChatUser))
                @php $file = $isRiders ? route('admin.delivery-man.earning-statement-overview', $lastChatUser->id) : route('admin.customer.view', $lastChatUser->id); @endphp
                <section class="k-parley__sheet" aria-label="{{ translate('what_was_said') }}">
                    <header class="k-parley__head">
                        <h2><a class="user-details-route" id="profile_name" href="{{ $file }}">{{ $lastChatUser['f_name'] . ' ' . $lastChatUser['l_name'] }}</a></h2>
                        <a class="k-btn k-btn--secondary user-details-route" href="{{ $file }}" target="_blank" rel="noopener">{{ translate('View_details') }}</a>
                    </header>
                    <div class="k-parley__said" id="chatting-messages-section" data-k-said tabindex="0">@include('admin-views.chatting.messages', ['lastChatUser' => $lastChatUser, 'chattingMessages' => $chattingMessages])</div>
                    <footer class="k-parley__foot">
                        <x-k.answer :action="route('admin.messages.message')" name="message" :placeholder="translate('write_a_message_to')" emoji
                                    :pictures="['guide' => 'chat_media', 'accept' => '.jpg, .jpeg, .jpe, .jif, .jfif, .jfi, .png, .gif, .webp, .tiff, .tif, .bmp, .svg, .mp4, .mkv, .avi, .mov, .wmv, .flv, .webm, .mpeg, .mpg, .m4v, .3gp, .ogv', 'label' => translate('add_pictures_or_films')]"
                                    :papers="['guide' => 'chat_file', 'accept' => getFileUploadFormats(type: 'file', skip: '.txt'), 'label' => translate('add_files')]">
                            <input type="hidden" id="current-user-hidden-id" value="{{ $lastChatUser->id }}" name="{{ $userType == 'customer' ? 'user_id' : 'delivery_man_id' }}">
                        </x-k.answer>
                    </footer>
                </section>
                <aside class="k-parley__known" data-k-known aria-label="{{ translate('what_is_known') }}">@include('admin-views.chatting.partials._known')</aside>
            @endif
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/picmo-emoji.js') }}"></script>
@endpush
