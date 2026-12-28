{{-- The requests of the shop, each with the road it goes: asked for, looked at, sent or refused with its reason. --}}
<ul class="k-draws">
    @foreach ($withdrawRequests as $withdrawRequest)
        @php($sentTo = is_array($withdrawRequest->withdrawal_method_fields) ? $withdrawRequest->withdrawal_method_fields : (json_decode((string) $withdrawRequest->withdrawal_method_fields, true) ?: []))
        <li>
            <div class="k-draws__what">
                <b class="k-num">{{ $requestMoney[$withdrawRequest['id']]->written(amount: $withdrawRequest['amount']) }}</b>
                @if ($sentTo)<small><bdi>{{ $sentTo['method_name'] ?? collect($sentTo)->filter()->last() }}</bdi></small>@endif
            </div>
            @include('vendor-views.partials._road-of-a-payout', [
                'stops' => [
                    [translate('you_asked_for_this_payout'), $withdrawRequest->created_at],
                    [translate('under_review'), null],
                    $withdrawRequest->approved == 2 ? [translate('denied'), $withdrawRequest->updated_at] : [translate('sent_to_you'), $withdrawRequest->approved == 1 ? $withdrawRequest->updated_at : null],
                ],
                'at' => $withdrawRequest->approved == 0 ? 1 : 2,
                'end' => [1 => 'paid', 2 => 'refused'][(int) $withdrawRequest->approved] ?? null,
            ])
            <div class="k-draws__do">
                <button type="button" data-target="#withdrawInfoViewOffcanvas{{ $withdrawRequest['id'] }}" data-toggle="offcanvas" class="k-round" aria-label="{{ translate('view') }}" data-k-tip="{{ translate('view') }}"><x-k.icon name="eye" :size="17" /></button>
                @if ($withdrawRequest->approved == 0)
                    <button type="button" class="k-round delete show-delete-data-alert" aria-label="{{ translate('take_the_request_back') }}" data-k-tip="{{ translate('take_the_request_back') }}"
                            data-alert-title="{{ translate('do_you_take_this_request_back') }}"
                            data-alert-text="{{ translate('the_amount_returns_to_your_balance_and_you_can_ask_for_it_again') }}"
                            data-alert-confirm="{{ translate('yes_take_it_back') }}" data-alert-cancel="{{ translate('leave_the_request') }}"
                            data-id="vendor-withdraw-delete-form-{{ $withdrawRequest['id'] }}"><x-k.icon name="trash" :size="17" /></button>
                @endif
            </div>
            @if ($withdrawRequest->approved != 0 && $withdrawRequest->transaction_note)
                <p class="k-draws__note"><x-k.icon name="message" :size="16" /><span dir="auto">{{ $withdrawRequest->transaction_note }}</span></p>
            @endif
            @if ($withdrawRequest->approved == 0)
                <form id="vendor-withdraw-delete-form-{{ $withdrawRequest['id'] }}" method="POST" hidden action="{{ route('vendor.business-settings.withdraw.close', [$withdrawRequest['id']]) }}">
                    @csrf
                </form>
            @endif
        </li>
    @endforeach
</ul>

@if ($withdrawRequests->total() <= 0)
    <x-k.empty scene="card" :title="translate('you_have_not_asked_for_anything_yet')" :text="translate('here_you_see_how_far_each_request_has_come')" />
@endif

@if ($withdrawRequests->hasPages())
    <div class="k-pager">
        <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $withdrawRequests->firstItem() }}–{{ $withdrawRequests->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $withdrawRequests->total() }}</span></span>
        <div>{!! $withdrawRequests->appends(request()->except('page'))->links() !!}</div>
    </div>
@endif
