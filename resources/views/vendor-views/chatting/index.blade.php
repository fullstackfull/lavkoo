@extends('layouts.vendor.app')

@section('title', request()->route('type') == 'delivery-man' ? translate('Deliveryman_Chatting_List') : translate('Customer_Chatting_List'))

@php
    $isRiders = request('type') == 'delivery-man';
    $people = $allChattingUsers ?? collect();
    $unread = $countUnreadMessages ?? [];
    $isOurs = static fn (object $chat): bool => !$chat['sent_by_customer'] && !$chat['sent_by_delivery_man'];
    [$answered, $waiting] = $people->partition($isOurs);
@endphp

@section('content')
    <x-k.area name="talk" script />
    <div class="content container-fluid">
        <div class="k-parley is-chat is-shops {{ $people->isEmpty() ? 'is-alone' : '' }}" data-k-parley>
            <div class="k-parley__who">
                <header class="k-parley__find">
                    <h1>{{ translate('messages') }}</h1>
                    <nav class="k-segments k-parley__states" data-k-segments aria-label="{{ translate('messages') }}">
                        <a href="{{ route('vendor.messages.index', ['type' => 'customer']) }}" @unless ($isRiders) aria-current="true" class="is-active" @endunless>{{ translate('customers') }}</a>
                        <a href="{{ route('vendor.messages.index', ['type' => 'delivery-man']) }}" @if ($isRiders) aria-current="true" class="is-active" @endif>{{ translate('delivery_men') }}</a>
                    </nav>
                    @if ($people->isNotEmpty())
                        <form id="chat-search-form" role="search">
                            <x-k.icon name="search" :size="18" />
                            <input type="search" id="myInput" placeholder="{{ request('type') == 'customer' ? translate('search_customers') : translate('search_delivery_men')}}" aria-label="{{ translate('search_in_the_conversations') }}">
                        </form>
                    @endif
                </header>
                @if ($people->isEmpty())
                    <x-k.empty scene="chat" :title="translate('nobody_wrote_a_message_yet')" :text="$isRiders ? translate('messages_of_delivery_men_appear_here') : translate('messages_of_customers_appear_here')" />
                @else
                    <div class="k-parley__people">
                        <div class="k-parley__list k-post" data-k-list data-k-people="{{ route('vendor.messages.message') }}?{{ $isRiders ? 'delivery_man_id' : 'user_id' }}=" data-k-not-read="{{ translate('something_went_wrong') }}">
                            @foreach ([['wait_for_your_answer', $waiting, false], ['letters_you_answered', $answered, true]] as [$heading, $letters, $isAnswered])
                                <section @class(['k-post__pile', 'is-sealed' => !$isAnswered])>
                                    <h2>{{ translate($heading) }}</h2>
                                    <ol @if ($isAnswered) data-k-answered @endif>
                                        @foreach ($letters as $chatting)
                                            @include('vendor-views.chatting.partials._letter', ['person' => $isRiders ? $chatting->deliveryMan : $chatting->customer, 'isHere' => ($isRiders ? $chatting->delivery_man_id : $chatting->user_id) == $lastChatUser->id])
                                        @endforeach
                                    </ol>
                                </section>
                            @endforeach
                        </div>
                        <p class="k-parley__nobody" data-k-nobody hidden>{{ request('type') == 'customer' ? translate('No_Customer_Found') : translate('No_Deliveryman_Found') }}</p>
                    </div>
                @endif
            </div>
            @if(isset($lastChatUser))
                <section class="k-parley__sheet" aria-label="{{ translate('what_was_said') }}">
                    <header class="k-parley__head">
                        <h2 id="profile_name">{{ $lastChatUser['f_name'].' '.$lastChatUser['l_name'] }}</h2>
                    </header>
                    <aside class="k-between" data-k-known aria-label="{{ translate('what_is_known') }}">@include('vendor-views.chatting.partials._between')</aside>
                    <div class="k-parley__said" id="chatting-messages-section" data-k-said tabindex="0">@include('vendor-views.chatting.messages', ['lastChatUser'=> $lastChatUser, 'chattingMessages'=>$chattingMessages])</div>
                    <footer class="k-parley__foot">
                        <x-k.answer :action="route('vendor.messages.message')" name="message" :placeholder="translate('write_a_message_to')" emoji
                                    :pictures="['guide' => 'chat_media', 'accept' => '.jpg, .jpeg, .jpe, .jif, .jfif, .jfi, .png, .gif, .webp, .tiff, .tif, .bmp, .svg, .mp4, .mkv, .avi, .mov, .wmv, .flv, .webm, .mpeg, .mpg, .m4v, .3gp, .ogv', 'label' => translate('add_pictures_or_films')]"
                                    :papers="['guide' => 'chat_file', 'accept' => getFileUploadFormats(type: 'file', skip: '.txt'), 'label' => translate('add_files')]">
                            <input type="hidden" id="current-user-hidden-id" value="{{ $lastChatUser->id }}" name="{{ $userType == 'customer' ? 'user_id' : 'delivery_man_id' }}">
                        </x-k.answer>
                    </footer>
                </section>
            @endif
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/picmo-emoji.js')}}"></script>
@endpush
