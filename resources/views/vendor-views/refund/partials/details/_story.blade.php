{{-- Who answered what, the latest first, with the whole of what they wrote, and who carried the parcel. Expects $refund and $order. --}}
@php
    $told = [
        'pending' => ['hourglass', translate('pending')], 'approved' => ['check', translate('approved')],
        'refunded' => ['undo', translate('money_given_back')], 'rejected' => ['close', translate('rejected')],
    ];
    $hands = ['admin' => translate('the_platform'), 'seller' => translate('your_shop'), 'customer' => translate('customer')];
    $moments = $refund->refundStatus->sortBy([['created_at', 'desc'], ['id', 'desc']])->values();
    $rider = $order->deliveryMan;
@endphp
<section aria-labelledby="k-came-story">
    <h2 id="k-came-story">{{ translate('what_happened') }}</h2>
    <div class="k-return__story">
        <x-k.story>
            @foreach ($moments as $status)
                @php([$icon, $name] = $told[$status['status']] ?? ['info', translate('pending')])
                <x-k.moment :name="$name" :icon="$icon" :state="$status['status'] === 'rejected' ? 'bad' : ($loop->first ? 'now' : null)"
                            :when="($hands[$status->change_by] ?? $status->change_by) . (Session::get('direction') === 'rtl' ? '، ' : ', ') . dateForItsReaders($status['created_at'], 'j F Y, g:i A')">
                    @if ($status?->message)<q><bdi>{{ $status->message === 'Auto approved before refund' ? translate('approved_together_with_the_refund') : $status->message }}</bdi></q>@endif
                </x-k.moment>
            @endforeach
            <x-k.moment :name="translate('refund_was_asked_for')" icon="user" :state="count($moments) === 0 && $refund['status'] === 'pending' ? 'now' : null" :when="dateForItsReaders($refund['created_at'], 'j F Y, g:i A')" />
        </x-k.story>
        @if(count($refund->refundStatus)==0)
            @unless ($refund['status'] === 'pending')<p class="k-return__quiet">{{ translate('nobody_wrote_down_who_decided_this_request') }}</p>@endunless
        @endif
    </div>
    <div class="k-came__carrier">
        <x-k.icon :name="$rider ? 'bike' : 'truck'" :size="19" />
        @if($order->deliveryMan)
            <p><small>{{ translate('it_was_carried_by') }}</small> <b><bdi>{{$order->deliveryMan->f_name . ' ' .$order->deliveryMan->l_name}}</bdi></b></p>
            @if ($rider->phone)<a class="k-round" href="tel:{{ $order->deliveryMan->phone }}" aria-label="{{ translate('phone_number') }}" data-k-tip="{{ $rider->phone }}"><x-k.icon name="phone" :size="17" /></a>@endif
            @if ($rider->email)<a class="k-round" href="mailto:{{ $order->deliveryMan->email }}" aria-label="{{ translate('email_address') }}" data-k-tip="{{ $rider->email }}"><x-k.icon name="mail" :size="17" /></a>@endif
        @else
            <p><small>{{ translate('delivery_man') }}</small> <b>{{ translate('no_delivery_man_assigned') }}</b></p>
        @endif
    </div>
</section>
