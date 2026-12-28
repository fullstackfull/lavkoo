@extends('layouts.vendor.app')

@section('title', translate('change_the_account'))

@section('content')
    <x-k.area name="shop-self" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('change_the_account')" :subtitle="translate('the_account_your_money_is_sent_to')" :back="route('vendor.profile.index')" :backLabel="translate('bank_Information')" />
        @includeUnless($isOpenToMe, 'vendor-views.partials._for-the-whole-shop')
        <form action="{{route('vendor.profile.update-bank-info',[$vendor->id])}}" method="post" enctype="multipart/form-data" class="k-mybank k-mybank--written" data-k-bench>
            @csrf
            <div class="k-mybank__stage">
                @include('vendor-views.profile.partials._bank-card', ['isWrittenBeside' => true])
                <p>{{ translate('after_a_change_your_payouts_rest_a_while_so_that_nobody_else_can_draw_them') }}</p>
            </div>
            <div class="k-pane k-mybank__asks">
                <x-k.field :label="translate('bank_Name')" for="bank_name" required>
                    <input type="text" name="bank_name" value="{{ $vendor->bank_name }}" class="form-control" id="bank_name" dir="auto" required>
                </x-k.field>
                <x-k.field :label="translate('account_Number')" for="account_no" required>
                    <input type="text" name="account_no" value="{{ $vendor->account_no }}" class="form-control k-num" id="account_no" dir="ltr" autocomplete="off" required>
                </x-k.field>
                <x-k.field :label="translate('holder_name')" for="holder_name" required>
                    <input type="text" name="holder_name" value="{{ $vendor->holder_name }}" class="form-control" id="holder_name" dir="auto" required>
                </x-k.field>
                <x-k.field :label="translate('branch_Name')" for="branch" required>
                    <input type="text" name="branch" value="{{ $vendor->branch }}" class="form-control" id="branch" dir="auto" required>
                </x-k.field>
                <x-k.save :said="$isOpenToMe ? null : translate('nothing_can_be_changed_here_with_your_account')">
                    <a class="k-btn k-btn--ghost" href="{{route('vendor.profile.index')}}">{{ translate('cancel') }}</a>
                    <button type="submit" class="k-btn k-btn--primary" id="btn_update" @disabled(!$isOpenToMe)>{{ translate('save_Changes') }}</button>
                </x-k.save>
            </div>
        </form>
    </div>
@endsection
