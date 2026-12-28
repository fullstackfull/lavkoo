{{-- What the riders asked for and what the shop answered, as they would say it to each other: who waits for an answer first, then the rest as it went. --}}
@php
    [$open, $answered] = $withdrawRequests->getCollection()->partition(static fn (object $withdraw): bool => $withdraw->approved == 0);
@endphp
@if (count($withdrawRequests) > 0)
    <ol class="k-talk">
        @foreach ($open->sortBy('created_at')->concat($answered) as $withdrawRequest)
            @php
                $rider = $withdrawRequest->deliveryMan;
                $riderName = $rider ? $rider->f_name . ' ' . $rider->l_name : translate('this_rider_is_no_longer_here');
                $answer = trim((string) $withdrawRequest->transaction_note);
            @endphp
            <li @class(['k-talk__turn', 'is-open' => $withdrawRequest->approved == 0])>
                <x-k.avatar :name="$riderName" :src="$rider?->image ? getStorageImages(path: $rider->image_full_url, type: 'backend-profile') : null" />
                <div class="k-talk__asks">
                    <p><b dir="auto">{{ $riderName }}</b> <time datetime="{{ $withdrawRequest->created_at }}">{{ dateForItsReaders($withdrawRequest->created_at, 'j M Y, g:i A') }}</time></p>
                    <strong class="k-num">{{ riderMoney(currencyCode: $withdrawRequest['currency_code'], amount: $withdrawRequest['amount']) }}</strong>
                    @if ($withdrawRequest->approved == 0 && $answer !== '')<q dir="auto">{{ $answer }}</q>@endif
                </div>
                <div @class(['k-talk__says', 'is-yes' => $withdrawRequest->approved == 1, 'is-no' => $withdrawRequest->approved == 2])>
                    @if($withdrawRequest->approved==0)
                        <span>{{ translate('waits_for_your_answer') }}</span>
                    @elseif($withdrawRequest->approved==1)
                        <span><x-k.icon name="check" :size="16" /> {{translate('you_paid')}}</span>
                    @else
                        <span><x-k.icon name="close" :size="16" /> {{translate('you_refused')}}</span>
                    @endif
                    @if ($withdrawRequest->approved != 0 && $answer !== '')<q dir="auto">{{ $answer }}</q>@endif
                    @if (isset($withdrawRequest->deliveryMan))
                        <button type="button" class="withdraw-info-show {{ $withdrawRequest->approved == 0 ? 'k-btn k-btn--primary' : 'k-talk__more' }}"
                                data-action="{{route('vendor.delivery-man.withdraw.details',[$withdrawRequest['id']])}}">{{ translate($withdrawRequest->approved == 0 ? 'answer_their_request' : 'Details') }}</button>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@elseif (requestString('searchValue') !== '' || in_array(requestString('status'), ['pending', 'approved', 'denied'], true))
    <x-k.empty scene="search_none" :title="translate('no_request_fits')">
        <x-slot:action><x-k.button variant="secondary" :href="route('vendor.delivery-man.withdraw.index')">{{ translate('clear_all') }}</x-k.button></x-slot:action>
    </x-k.empty>
@else
    <x-k.empty scene="chat" :title="translate('no_rider_asked_for_money_yet')" :text="translate('a_rider_asks_in_their_app_and_you_answer_here')" />
@endif
@if ($withdrawRequests->hasPages())
    <div class="k-pager">
        <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $withdrawRequests->firstItem() }}–{{ $withdrawRequests->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $withdrawRequests->total() }}</span></span>
        <div>{!! $withdrawRequests->appends(request()->except('page'))->links() !!}</div>
    </div>
@endif
