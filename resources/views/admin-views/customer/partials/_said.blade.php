{{-- What the customer told the shop, the newest first. Expects `said` (App\Services\Customer\WhatACustomerSaid). --}}
@php
    use App\Utils\Helpers;

    $mayOpenOrders = Helpers::module_permission_check('orders');
@endphp
<section class="k-said" aria-labelledby="k-said-title">
    <h2 class="k-title" id="k-said-title">{{ translate('what_they_told_the_shop') }}</h2>
    @if ($said['last']->isEmpty())
        <p class="k-said__none">{{ translate('no_review_no_ticket_and_no_return_yet') }}</p>
    @else
        <p class="k-said__counts">
            @foreach (array_filter($said['counts']) as $kind => $count)<span>{{ translate($kind) }}: <b class="k-num">{{ number_format($count) }}</b></span>@endforeach
        </p>
        <ol class="k-said__lines">
            @foreach ($said['last'] as ['kind' => $kind, 'when' => $when, 'row' => $row])
                <li>
                    @if ($kind === 'review')
                        <p class="k-said__what"><span class="k-stars" role="img" aria-label="{{ translate('rated_from_five') }}: {{ $row['rating'] }}">@for ($star = 1; $star <= 5; $star++)<x-k.icon name="star" :size="14" @class(['is-lit' => $star <= $row['rating']]) />@endfor</span></p>
                        @if ($row['comment'])<blockquote><bdi>{{ $row['comment'] }}</bdi></blockquote>@endif
                        @if ($row->product)<p class="k-said__on"><a href="{{ route('admin.products.view', ['addedBy' => $row->product['added_by'] === 'seller' ? 'vendor' : 'in-house', 'id' => $row->product['id']]) }}"><bdi>{{ $row->product['name'] }}</bdi></a></p>@endif
                    @elseif ($kind === 'ticket')
                        <p class="k-said__what">{{ translate('opened_a_ticket') }} <x-k.badge :tone="$row['status'] === 'open' ? 'warning' : 'neutral'" :dot="false">{{ translate($row['status'] === 'open' ? 'still_open' : $row['status']) }}</x-k.badge></p>
                        <blockquote><a href="{{ route('admin.support-ticket.singleTicket', $row['id']) }}"><bdi>{{ $row['subject'] }}</bdi></a></blockquote>
                    @else
                        <p class="k-said__what">{{ translate('asked_to_send_something_back') }} <x-k.badge tone="neutral" :dot="false">{{ translate($row['status']) }}</x-k.badge></p>
                        <blockquote>@if ($mayOpenOrders)<a href="{{ route('admin.refund-section.refund.details', ['id' => $row['id']]) }}"><bdi>{{ $row['refund_reason'] }}</bdi></a>@else<bdi>{{ $row['refund_reason'] }}</bdi>@endif</blockquote>
                    @endif
                    <time class="k-said__when" datetime="{{ $when }}">{{ dateForItsReaders($when, 'j F Y') }}</time>
                </li>
            @endforeach
        </ol>
    @endif
</section>
