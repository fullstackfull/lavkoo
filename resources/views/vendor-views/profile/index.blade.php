@extends('layouts.vendor.app')

@section('title', translate('bank_Information'))

@section('content')
    @php($hasAnAccount = filled($vendor->account_no))
    <x-k.area name="shop-self" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('bank_Information')" :subtitle="translate('the_account_your_money_is_sent_to')" />
        <section class="k-mybank{{ $hasAnAccount ? '' : ' is-blank' }}">
            @include('vendor-views.profile.partials._bank-card')
            <div class="k-mybank__says">
                <h2>{{ $hasAnAccount ? translate('is_this_still_your_account') : translate('write_where_your_money_goes') }}</h2>
                <p>@if ($isOpenToMe){{ translate('update_your_bank_details_with_correct_information').'.' }} @endif{{ translate('it_will_be_used_for_your_withdraw_request_transactions by admin').'.' }}</p>
                @includeUnless($isOpenToMe, 'vendor-views.partials._for-the-whole-shop')
                <div>
                    @if ($isOpenToMe)<x-k.button :href="route('vendor.profile.update-bank-info', [$vendor->id])" variant="primary">{{ $hasAnAccount ? translate('change_the_account') : translate('write_the_account') }}</x-k.button>@endif
                    <x-k.button :href="route('vendor.business-settings.payouts.index')">{{ translate('payouts') }}</x-k.button>
                </div>
            </div>
        </section>
    </div>
@endsection
