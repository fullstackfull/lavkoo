{{-- Who decided what about the request, the latest first, with their whole note. Expects $refund. --}}
@php
    $told = [
        'pending' => ['hourglass', translate('pending')], 'approved' => ['check', translate('approved')],
        'refunded' => ['undo', translate('refunded')], 'rejected' => ['close', translate('rejected')],
    ];
    $hands = ['admin' => translate('the_platform'), 'seller' => translate('vendor'), 'customer' => translate('customer')];
    $moments = $refund->refundStatus->sortBy([['created_at', 'desc'], ['id', 'desc']])->values();
@endphp
<section class="k-return__story" aria-labelledby="k-return-story">
    <h2 id="k-return-story">{{ translate('what_happened') }}</h2>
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
</section>
