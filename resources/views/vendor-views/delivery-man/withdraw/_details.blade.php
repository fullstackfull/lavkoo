{{-- One request of a rider, beside the page: the sum, where it goes, and the answer. withdraw.js turns from the request to the answer and back. --}}
@php
    $rider = $details?->deliveryMan;
    $phone = $rider ? $rider->countryCodeWithItsPlus($rider->country_code) . $rider->phone : null;
    $asks = session('direction') === 'rtl' ? '؟' : '?';
    $nothing = translate('no_data_found');
@endphp
<div class="withdraw-info-sidebar-overlay"></div>
<div class="withdraw-info-sidebar k-reply" role="dialog" aria-modal="true" aria-label="{{ translate('withdraw_information') }}">
    <button type="button" class="k-round k-round--small withdraw-info-hide" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="17" /></button>
    <header>
        <p dir="auto">{{ $rider?->f_name }} {{ $rider?->l_name }}</p>
        <strong class="k-num">{{ riderMoney(currencyCode: $details['currency_code'], amount: $details['amount']) }}</strong>
        <time datetime="{{ $details['created_at'] }}">{{ translate('request_time') }}: {{ dateForItsReaders($details['created_at'], 'j M Y, g:i A') }}</time>
    </header>

    <div class="withdraw-details">
        <h3>{{ translate('the_account_it_goes_to') }}</h3>
        @if ($rider?->bank_name || $rider?->account_no)
        <dl>
            <div><dt>{{translate('bank_name')}}</dt><dd dir="auto">{{$rider?->bank_name ?? $nothing}}</dd></div>
            <div><dt>{{translate('branch')}}</dt><dd dir="auto">{{$rider?->branch ?? $nothing }}</dd></div>
            <div><dt>{{translate('holder_name')}}</dt><dd dir="auto">{{$rider?->holder_name ?? $nothing }}</dd></div>
            <div><dt>{{translate('account_no')}}</dt><dd dir="auto">{{$rider?->account_no ?? $nothing }}</dd></div>
        </dl>
        @else
            <p>{{ translate('they_have_not_written_an_account_in_their_app_yet') }}</p>
        @endif
        <h3>{{ translate('who_asks') }}</h3>
        <dl>
            <div><dt>{{translate('email')}}</dt><dd><a dir="ltr" href="mailto:{{$rider?->email}}">{{$rider?->email}}</a></dd></div>
            <div><dt>{{translate('phone')}}</dt><dd>@if ($phone)<a dir="ltr" href="tel:{{ $phone }}">{{ $phone }}</a>@else{{ $nothing }}@endif</dd></div>
        </dl>
        @if($details['approved'] != 0)
            <h3>{{ translate($details['approved'] == 1 ? 'you_paid' : 'you_refused') }}</h3>
            <p dir="auto">{{ $details['transaction_note'] ?: translate('you_wrote_no_note') }}</p>
        @endif
        @if ($details['approved'] == 0)
            <div class="k-reply__do">
                <button type="button" class="k-btn k-btn--primary open-note" data-id="approval-note" data-message="{{ translate('want_to_approve_this_withdraw_request') . $asks }}">{{ translate('pay_the_rider') }}</button>
                <button type="button" class="k-btn k-btn--ghost open-note" data-id="denial-note" data-message="{{ translate('want_to_deny_this_withdraw_request') . $asks }}">{{ translate('Deny') }}</button>
            </div>
        @endif
    </div>
    <div class="d-none note-section">
        <form action="{{route('vendor.delivery-man.withdraw.update-status',[$details['id']])}}" method="POST" id="approval-note-form">
            @csrf
            <input name="approved" value="1" hidden="">
            <div class="d-none note-area" id="approval-note">
                <h3>{{ translate('pay_the_rider') }}</h3>
                <p>{{ translate('the_sum_counts_as_paid_and_leaves_what_the_rider_is_owed') }}</p>
                <x-k.field :label="translate('Approval_Note')" for="k-note-yes"><textarea name="note" id="k-note-yes" class="form-control" rows="4" dir="auto" placeholder="{{ translate('for_example_paid_in_cash_today') }}"></textarea></x-k.field>
                <div class="k-reply__do">
                    <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="approval-note-form" data-message="{{ translate('want_to_approve_this_withdraw_request') . $asks }}">{{ translate('send_the_answer') }}</button>
                    <button type="button" class="k-btn k-btn--ghost back-to-details">{{translate('back')}}</button>
                </div>
            </div>
        </form>
        <form action="{{route('vendor.delivery-man.withdraw.update-status',[$details['id']])}}" method="POST" id="denial-note-form">
            @csrf
            <input name="approved" value="2" hidden="">
            <div class="d-none note-area" id="denial-note">
                <h3>{{ translate('deny_the_request') }}</h3>
                <p>{{ translate('the_sum_goes_back_to_what_the_rider_can_withdraw') }}</p>
                <x-k.field :label="translate('denial_note')" for="k-note-no"><textarea name="note" id="k-note-no" class="form-control" rows="4" dir="auto" placeholder="{{ translate('tell_them_why_so_they_can_ask_again') }}"></textarea></x-k.field>
                <div class="k-reply__do">
                    <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="denial-note-form" data-message="{{ translate('want_to_deny_this_withdraw_request') . $asks }}">{{ translate('send_the_answer') }}</button>
                    <button type="button" class="k-btn k-btn--ghost back-to-details">{{translate('back')}}</button>
                </div>
            </div>
        </form>
    </div>
</div>
