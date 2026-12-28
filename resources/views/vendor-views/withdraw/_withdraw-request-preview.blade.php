@php($withdrawalMethodFields = isset($withdrawRequest?->withdrawal_method_fields) && is_array($withdrawRequest?->withdrawal_method_fields) ? $withdrawRequest?->withdrawal_method_fields : json_decode($withdrawRequest?->withdrawal_method_fields ?? '', true))
<div class="offcanvas-sidebar k-asks" id="withdrawInfoViewOffcanvas{{ $withdrawRequest['id'] }}" role="dialog" aria-modal="true" aria-labelledby="k-drawn-{{ $withdrawRequest['id'] }}">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content">
        <header class="offcanvas-header">
            <h2 id="k-drawn-{{ $withdrawRequest['id'] }}">{{ translate('this_request_for_money') }}</h2>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
        </header>
        <div class="offcanvas-body">
            <p class="k-drawn__amount"><b class="k-num">{{ $requestMoney[$withdrawRequest['id']]->written(amount: $withdrawRequest['amount']) }}</b>
                <span class="k-drawn__stamp" data-state="{{ [1 => 'paid', 2 => 'refused'][(int) $withdrawRequest->approved] ?? 'waits' }}">{{ $withdrawRequest->approved == 0 ? translate('pending') : ($withdrawRequest->approved == 1 ? translate('sent_to_you') : translate('denied')) }}</span></p>
            <x-k.facts lines>
                <div><dt>{{ translate('Request_Time') }}</dt><dd>{{ dateForItsReaders($withdrawRequest->created_at, 'j M Y, g:i A') }}</dd></div>
                @if($withdrawalMethodFields && count($withdrawalMethodFields) > 0)
                    @foreach($withdrawalMethodFields as $fieldKey => $field)
                        <div><dt>{{ \Illuminate\Support\Str::ucfirst(str_replace('_', ' ', translateIfKnown(text: (string) $fieldKey))) }}</dt><dd><bdi>{{ $field }}</bdi></dd></div>
                    @endforeach
                @endif
            </x-k.facts>
            @if($withdrawRequest->approved != 0 && $withdrawRequest->transaction_note)
                <blockquote class="k-drawn__note" data-state="{{ $withdrawRequest->approved == 1 ? 'paid' : 'refused' }}">
                    <b>{{ $withdrawRequest->approved == 1 ? translate('what_the_platform_wrote_to_it') : translate('why_it_was_refused') }}</b>
                    <p dir="auto">{{ $withdrawRequest->transaction_note }}</p>
                </blockquote>
            @endif
        </div>
        @if ($withdrawRequest->approved == 0)
            <footer class="offcanvas-footer k-asks__foot">
                <button type="button" class="k-btn k-btn--secondary delete show-delete-data-alert"
                        data-alert-title="{{ translate('do_you_take_this_request_back') }}"
                        data-alert-text="{{ translate('the_amount_returns_to_your_balance_and_you_can_ask_for_it_again') }}"
                        data-id="vendor-withdraw-offcanvas-delete-form-{{ $withdrawRequest['id'] }}">{{ translate('take_the_request_back') }}</button>
                <button type="button" class="k-btn k-btn--primary" data-toggle="modal" data-target="#editWithdrawInfoModal{{ $withdrawRequest['id'] }}">{{ translate('change_this_request') }}</button>
            </footer>
            <form id="vendor-withdraw-offcanvas-delete-form-{{ $withdrawRequest['id'] }}" method="POST" hidden action="{{ route('vendor.business-settings.withdraw.close', [$withdrawRequest['id']]) }}">
                @csrf
            </form>
        @endif
    </div>
</div>
