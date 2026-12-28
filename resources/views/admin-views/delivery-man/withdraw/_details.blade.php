{{-- The envelope of one rider, opened: the slip with the sum, where it goes, who asks, and the answer. withdraw.js turns from the slip to the note and back. --}}
@php
    $rider = $details?->deliveryMan;
    $phone = $rider ? \App\Models\DeliveryMan::countryCodeWithItsPlus($rider->country_code) . $rider->phone : null;
    $asks = session('direction') === 'rtl' ? '؟' : '?';
    $nothing = translate('no_data_found');
@endphp
<div class="withdraw-details k-payslip">
    <div class="k-payslip__paper">
        <p dir="auto">{{ $rider?->f_name.' '.$rider?->l_name }}</p>
        <strong class="k-num">{{ riderMoney(currencyCode: $details['currency_code'], amount: $details['amount']) }}</strong>
        <p>
            @if ($details['approved'] == 1)
                <x-k.badge tone="success">{{ translate('approved') }}</x-k.badge>
            @elseif ($details['approved'] == 0)
                <x-k.badge tone="warning">{{ translate('pending') }}</x-k.badge>
            @else
                <x-k.badge tone="danger">{{ translate('denied') }}</x-k.badge>
            @endif
            <time datetime="{{ $details['created_at']?->toIso8601String() }}">{{ translate('request_time') }}: {{ dateForItsReaders($details['created_at'], 'j M Y g:i A') }}</time>
        </p>
    </div>

    <h4>{{ translate('the_account_it_goes_to') }}</h4>
    <dl>
        <div><dt>{{translate('bank_name')}}</dt> <dd dir="auto">{{ $rider?->bank_name ?? $nothing }}</dd></div>
        <div><dt>{{translate('branch')}}</dt> <dd dir="auto">{{ $rider?->branch ?? $nothing }}</dd></div>
        <div><dt>{{translate('holder_name')}}</dt> <dd dir="auto">{{ $rider?->holder_name ?? $nothing }}</dd></div>
        <div><dt>{{translate('account_no')}}</dt> <dd dir="auto">{{ $rider?->account_no ?? $nothing }}</dd></div>
    </dl>

    <h4>{{ translate('who_asks') }}</h4>
    <dl>
        <div><dt>{{translate('email')}}</dt> <dd><a dir="ltr" href="mailto:{{ $rider?->email }}">{{ $rider?->email }}</a></dd></div>
        <div><dt>{{translate('phone')}}</dt> <dd>@if ($phone)<a dir="ltr" href="tel:{{ $phone }}">{{ $phone }}</a>@else{{ translate('no_data_found') }}@endif</dd></div>
    </dl>

    @if($details['transaction_note'])
        <h4>{{ translate('note') }}</h4>
        <p class="k-payslip__note" dir="auto">{{$details['transaction_note']}}</p>
    @endif

    @if ($details['approved'] == 0)
        <div class="k-payslip__do">
            <button type="button" class="k-btn k-btn--primary open-note" data-id="approval-note" data-message="{{translate('want_to_approve_this_withdraw_request') . $asks}}">{{ translate('pay_the_rider') }}</button>
            <button type="button" class="k-btn k-btn--ghost open-note" data-id="denial-note" data-message="{{translate('want_to_deny_this_withdraw_request') . $asks}}">{{ translate('Deny') }}</button>
        </div>
    @endif
</div>
<div class="d-none note-section k-payslip">
    <form action="{{route('admin.delivery-man.withdraw-update-status',[$details['id']])}}" method="POST" id="approval-note-form" data-message="{{ translate('want_to_approve_this_withdraw_request') . $asks }}">
        @csrf
        <input name="approved" value="1" hidden="">
        <div class="d-none note-area" id="approval-note">
            <h4>{{ translate('pay_the_rider') }}: <span class="k-num">{{ riderMoney(currencyCode: $details['currency_code'], amount: $details['amount']) }}</span></h4>
            <p>{{ translate('the_sum_counts_as_paid_and_leaves_what_the_rider_is_owed') }}</p>
            <x-k.field :label="translate('Approval_Note')" for="k-note-yes"><textarea name="note" id="k-note-yes" class="k-input" rows="5" dir="auto" placeholder="{{translate('type_a_note_about_request_approval').'.'}}"></textarea></x-k.field>
            <div class="k-payslip__do">
                <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="approval-note-form" data-message="">{{ translate('send_the_answer') }}</button>
                <button type="button" class="k-btn k-btn--ghost back-to-details">{{translate('back')}}</button>
            </div>
        </div>
    </form>
    <form action="{{route('admin.delivery-man.withdraw-update-status',[$details['id']])}}" method="POST" id="denial-note-form"  data-message="{{ translate('want_to_deny_this_withdraw_request') . $asks }}">
        @csrf
        <input name="approved" value="2" hidden="">
        <div class="d-none note-area" id="denial-note">
            <h4>{{ translate('deny_the_request') }}: <span class="k-num">{{ riderMoney(currencyCode: $details['currency_code'], amount: $details['amount']) }}</span></h4>
            <p>{{ translate('the_sum_goes_back_to_what_the_rider_can_withdraw') }}</p>
            <x-k.field :label="translate('denial_note')" for="k-note-no"><textarea name="note" id="k-note-no" class="k-input" rows="5" dir="auto" placeholder="{{translate('type_a_note_about_request_denial').'.'}}"></textarea></x-k.field>
            <div class="k-payslip__do">
                <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="denial-note-form" data-message="">{{ translate('send_the_answer') }}</button>
                <button type="button" class="k-btn k-btn--ghost back-to-details">{{translate('back')}}</button>
            </div>
        </div>
    </form>
</div>
