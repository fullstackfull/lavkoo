{{-- Everything that was said in a ticket, the question first. Also what comes back when an answer was sent. Expects `ticket`. --}}
@php
    use App\Services\Support\WhatWasSaid;

    $customer = $ticket->customer;
@endphp
<x-k.said :days="WhatWasSaid::inTicket(ticket: $ticket)" :name="$customer ? trim($customer['f_name'] . ' ' . $customer['l_name']) : translate('their_account_is_gone')"
          :face="data_get($customer?->image_full_url, 'status') == 200 ? getStorageImages(path: $customer->image_full_url, type: 'backend-profile') : null" />
