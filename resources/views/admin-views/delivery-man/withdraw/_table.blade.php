{{-- The requests of the riders for their pay: what waits as sealed envelopes with the sum in their window, what was decided as a list. --}}
@php
    [$waitingHere, $decided] = $withdrawRequests->getCollection()->partition(static fn (object $withdraw): bool => $withdraw->approved == 0);
    $waitingHere = $waitingHere->sortBy('created_at');
@endphp
@if ($waitingHere->isNotEmpty())
    <p class="k-quiet">{{ translate('whoever_asked_first_stands_first') }}</p>
    <ol class="k-wages">
        @foreach ($waitingHere as $withdraw)
            @php $payee = $withdraw->deliveryMan ? trim($withdraw->deliveryMan->f_name . ' ' . $withdraw->deliveryMan->l_name) : translate('this_rider_is_no_longer_here'); @endphp
            <li @class(['k-wage', 'is-nobodys' => !$withdraw->deliveryMan])>
                <span class="k-wage__flap" aria-hidden="true"></span>
                <time datetime="{{ $withdraw->created_at?->toIso8601String() }}" title="{{ dateForItsReaders($withdraw->created_at, 'j M Y, g:i A') }}">{{ $withdraw->created_at?->diffForHumans() }}</time>
                <b class="k-wage__sum k-num">{{ riderMoney(currencyCode: $withdraw['currency_code'], amount: $withdraw['amount']) }}</b>
                <span class="k-wage__to" dir="auto">{{ $payee }}</span>
                @if (isset($withdraw->deliveryMan))
                    <button type="button" data-bs-toggle="offcanvas" data-bs-target="#offcanvasWithdraw" class="k-wage__open withdraw-info-show"
                            data-action="{{route('admin.delivery-man.withdraw-view',[$withdraw['id']])}}" aria-label="{{ translate('open_the_envelope_of') }} {{ $payee }}"></button>
                @endif
            </li>
        @endforeach
    </ol>
@endif

@if ($decided->isNotEmpty())
    <section class="k-wages__done" aria-labelledby="k-wages-done">
        <h2 class="k-title" id="k-wages-done">{{ translate('already_decided') }}</h2>
        <div class="k-table-wrap"><table class="k-table k-table--folds">
            <thead>
            <tr>
                <th class="k-cell--grows">{{ translate('delivery_man') }}</th>
                <th>{{ translate('request_time') }}</th>
                <th>{{ translate('status') }}</th>
                <th class="k-table__num">{{ translate('amount') }}</th>
                <th class="k-cell--do"><span class="visually-hidden">{{ translate('Details') }}</span></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($decided as $withdraw)
                <tr>
                    <td class="k-cell--key">
                        @if ($withdraw->deliveryMan)
                            <b dir="auto">{{ $withdraw->deliveryMan->f_name . ' ' . $withdraw->deliveryMan->l_name }}</b>
                        @else
                            <span class="k-quiet">{{ translate('this_rider_is_no_longer_here') }}</span>
                        @endif
                    </td>
                    <td><time class="k-quiet" datetime="{{ $withdraw->created_at?->toIso8601String() }}">{{ dateForItsReaders($withdraw->created_at, 'j M Y, g:i A') }}</time></td>
                    <td class="k-cell--state">
                        @if($withdraw->approved==1)
                            <x-k.badge tone="success">{{translate('approved')}}</x-k.badge>
                        @else
                            <x-k.badge tone="danger">{{translate('denied')}}</x-k.badge>
                        @endif
                    </td>
                    <td class="k-table__num"><b class="k-num">{{ riderMoney(currencyCode: $withdraw['currency_code'], amount: $withdraw['amount']) }}</b></td>
                    <td class="k-cell--do">
                        @if (isset($withdraw->deliveryMan))
                            <button type="button" data-bs-toggle="offcanvas" data-bs-target="#offcanvasWithdraw" class="k-round k-round--small withdraw-info-show"
                                    data-action="{{route('admin.delivery-man.withdraw-view',[$withdraw['id']])}}" title="{{translate('view')}}" aria-label="{{ translate('view') }}"><x-k.icon name="eye" :size="16" /></button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </section>
@endif

@if(count($withdrawRequests)==0)
    @if (requestString('searchValue') !== '' || in_array(requestString('status'), ['pending', 'approved', 'denied'], true))
        <x-k.empty scene="search_none" :title="translate('no_request_fits')">
            <x-slot:action><x-k.button variant="secondary" :href="route('admin.delivery-man.withdraw-list')">{{ translate('clear_all') }}</x-k.button></x-slot:action>
        </x-k.empty>
    @else
        <x-k.empty scene="receipt" :title="translate('nobody_waits_for_money')" :text="translate('when_a_rider_asks_for_their_pay_the_request_stands_here')" />
    @endif
@endif
