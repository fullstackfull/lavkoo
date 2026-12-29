@extends('layouts.front-end.app')

@php $isWithShops = Request::is('chat/vendor'); @endphp
@section('title', translate('inbox') . ': ' . ($isWithShops ? translate('with_the_shops') : translate('with_the_couriers')))

@section('content')
    <x-lk.area name="letters" script />
    @php
        $people = $allChattingUsers ?? collect();
        $isTalking = isset($chattingMessages) && count($chattingMessages) > 0;
    @endphp
    <x-lk.room :title="translate('inbox')">
        <x-slot:end>
        <x-lk.tabs class="lk-people__kinds" :label="translate('inbox')">
            <a @class(['active' => $isWithShops]) href="{{ route('chat', ['type' => 'vendor']) }}" @if ($isWithShops) aria-current="page" @endif>{{ translate('with_the_shops') }}</a>
            <a @class(['active' => !$isWithShops]) href="{{ route('chat', ['type' => 'delivery-man']) }}" @if (!$isWithShops) aria-current="page" @endif>{{ translate('with_the_couriers') }}</a>
        </x-lk.tabs>
        </x-slot:end>
        @if (!$isTalking)
            <x-lk.empty scene="chat" :title="translate('no_conversation_yet')" :text="translate($isWithShops ? 'open_the_page_of_a_shop_or_a_product_and_ask_it_stands_here_with_the_answer' : 'when_a_courier_carries_your_order_you_can_write_to_him_from_the_order')">
                <x-lk.button kind="main" :href="$isWithShops ? route('vendors') : route('account-oder')">{{ translate($isWithShops ? 'all_shops' : 'my_orders') }}</x-lk.button>
            </x-lk.empty>
        @else
            <div class="lk-chat lk-pane has-people">
                <div class="lk-people">
                    @if (count($people) > 5)
                        <div class="lk-people__seek"><x-lk.icon name="search" /><input id="myInput" type="search" placeholder="{{ translate('search') }}" aria-label="{{ translate('search') }}"></div>
                    @endif
                    <ul>
                        @foreach ($people as $chatting)
                            @php
                                $userId = $chatting->admin_id !== null ? 0 : ($chatting->seller_id ?? $chatting->delivery_man_id);
                                [$userName, $face] = match (true) {
                                    $chatting->admin_id !== null => [getInHouseShopConfig(key: 'name'), getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop')],
                                    (bool) $chatting->seller_id => [$chatting->seller?->shop?->name ?? translate('shop_not_found'), getStorageImages(path: $chatting->seller?->shop?->image_full_url, type: 'shop')],
                                    default => [trim($chatting->deliveryMan?->f_name . ' ' . $chatting->deliveryMan?->l_name), getStorageImages(path: $chatting->deliveryMan?->image_full_url, type: 'avatar')],
                                };
                            @endphp
                            <li class="list_filter">
                                <button type="button" @class(['lk-person get-ajax-message-view', 'active' => $loop->first, 'is-new' => $chatting->unseen_message_count > 0]) data-user-id="{{ $userId }}" data-word-file="{{ translate('a_picture_or_a_file') }}">
                                    <img src="{{ $face }}" alt="" width="48" height="48" loading="lazy">
                                    <span class="lk-person__name" dir="auto">{{ $userName }}</span>
                                    <time>{{ $chatting->created_at->isToday() ? dateForItsReaders(date: $chatting->created_at, format: 'h:i A') : ($chatting->created_at->isYesterday() ? translate('yesterday') : dateForItsReaders(date: $chatting->created_at, format: 'd F')) }}</time>
                                    <span class="lk-person__last" dir="auto">{{ $chatting->message ?: translate('a_picture_or_a_file') }}</span>
                                    @if ($chatting->unseen_message_count > 0)<b id="count-unread-messages-{{ $userId }}" dir="ltr">{{ $chatting->unseen_message_count }}</b>@endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <section class="lk-talks" aria-label="{{ translate('inbox') }}">
                    <header>
                        <x-lk.button kind="round" icon="chevron-start" class="lk-chat__back" :label="translate('back')" />
                        <img class="profile-image" src="{{ $userData['image'] }}" alt="" width="42" height="42">
                        <h2 class="profile-name">{{ $userData['name'] }}</h2>
                    </header>
                    <ol class="lk-talk" id="chatting-messages-section" data-lk-talk>@include('web-views.users-profile.inbox.messages')</ol>
                    <div class="lk-talks__line">
                        <x-lk.notice kind="warning" data-shop-is="closed" :hidden="!$userData['temporary-close-status']">{{ translate('the_shop_takes_no_messages_until_it_opens_again') }}</x-lk.notice>
                        <x-lk.notice data-shop-is="away" :hidden="!($userData['vacation-status'] ?? 0) || $userData['temporary-close-status']">{{ translate('the_shop_is_away_write_and_it_answers_when_it_is_back') }}</x-lk.notice>
                        <form class="chatting-messages-form" method="post" enctype="multipart/form-data" data-word-sending="{{ translate('sending') }}" data-word-failed="{{ translate('File_size_is_too_large') }} {{ translate('Please_upload_a_smaller_file') }}" @if ($userData['temporary-close-status']) hidden @endif>
                            @csrf
                            @include('web-views.partials._account-writing-line', ['name' => 'message', 'id' => 'msgInputValue', 'hasSmiles' => true, 'kinds' => [
                                ['id' => 'select-media', 'name' => 'media', 'picture' => 'chat_media', 'icon' => 'image', 'title' => translate('pictures_and_films'), 'largest' => getFileUploadMaxSize(), 'accept' => implode(',', [...\App\Enums\GlobalConstant::IMAGE_EXTENSION, ...\App\Enums\GlobalConstant::VIDEO_EXTENSION])],
                                ['id' => 'select-file', 'name' => 'file', 'picture' => 'chat_file', 'icon' => 'file', 'title' => translate('files'), 'largest' => getFileUploadMaxSize(), 'accept' => getFileUploadFormats(type: 'file', skip: '.txt')],
                            ]])
                            <progress class="lk-writes__sends" max="100" value="0" hidden aria-label="{{ translate('sending') }}"></progress>
                        </form>
                    </div>
                </section>
            </div>
            <span id="chatting-post-url" data-url="{{ $isWithShops ? route('messages') . '?vendor_id=' : route('messages') . '?delivery_man_id=' }}"></span>
        @endif
    </x-lk.room>
@endsection

@push('script')
    @if (isset($chattingMessages) && count($chattingMessages) > 0)
        <script src="{{ theme_asset(path: 'public/assets/front-end/js/chatting.js') }}"></script>
        <script src="{{ theme_asset(path: 'public/assets/front-end/js/picmo-emoji.js') }}"></script>
        <script src="{{ theme_asset(path: 'public/assets/front-end/js/emoji.js') }}"></script>
    @endif
@endpush
