{{-- The conversation with one customer or one delivery man. Also what comes back when another person is chosen or a message was sent. Expects `chattingMessages` and `lastChatUser`. --}}
@php use App\Services\Support\WhatWasSaid; @endphp
<x-k.said :days="WhatWasSaid::inChat(messages: collect($chattingMessages))" :name="trim($lastChatUser['f_name'] . ' ' . $lastChatUser['l_name'])"
          :face="data_get($lastChatUser->image_full_url, 'status') == 200 ? getStorageImages(path: $lastChatUser->image_full_url, type: 'backend-profile') : null" />
