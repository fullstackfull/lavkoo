@extends('layouts.admin.app')
@section('title', translate('earning_Statement'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-4 pb-2">
            <h1 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                {{translate('earning_statement')}}
            </h1>
        </div>
        @include('admin-views.delivery-man.pages-inline-menu')

        <x-k.ledger class="mb-3" id="order_stats" :title="translate('deliveryman_Wallet')" :leadLabel="translate('cash_in_hand')"
                    :leadAmount="riderMoneyOfEach(account: $riderAccount ?? null, figure: 'cash_in_hand') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->cash_in_hand), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode()))"
                    :rows="[
                        ['label' => translate('Current_Balance'), 'amount' => riderMoneyOfEach(account: $riderAccount ?? null, figure: 'current_balance') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->current_balance), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode()))],
                        ['label' => translate('total_withdrawn'), 'amount' => riderMoneyOfEach(account: $riderAccount ?? null, figure: 'total_withdraw') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->total_withdraw), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode()))],
                        ['label' => translate('pending_withdraw'), 'amount' => riderMoneyOfEach(account: $riderAccount ?? null, figure: 'pending_withdraw') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->pending_withdraw), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode()))],
                        ['label' => translate('withdrawable_balance'), 'amount' => riderMoneyOfEach(account: $riderAccount ?? null, figure: 'withdrawable_balance') ?? ($withdrawalableBalance <= 0 ? setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: usdToDefaultCurrency(amount: $withdrawalableBalance), currencyCode: getCurrencyCode()))],
                    ]">
            <x-slot:action><a href="{{ route('admin.delivery-man.collect-cash', ['id' => $deliveryMan->id]) }}" class="btn btn-primary">{{translate('collect_Cash')}}</a></x-slot:action>
        </x-k.ledger>

        <div class="row">
            <div class="col-md-6 mt-3">
                <div class="card">
                    <div class="card-header text-capitalize">
                        <h4 class="mb-0">{{translate('delivery_Man_Account')}}</h4>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-start">
                            <div><h3>{{translate('status')}} : </h3></div>
                            <div class="mx-1">
                                <h3>{!! $deliveryMan->is_active == 1?'<label class="badge badge-success text-bg-success">'.translate('Active').'</label>':'<label class="badge badge-danger">'.translate('inactive').'</label>' !!}</h3>
                            </div>
                        </div>
                        <div class="d-flex justify-content-start">
                            <div><h4 class="text-nowrap">{{translate('name')}} : </h4></div>
                            <div class="mx-1"><h5>{{$deliveryMan->f_name}} {{$deliveryMan->l_name}}</h5></div>
                        </div>
                        <div class="d-flex justify-content-start">
                            <div><h4 class="text-nowrap">{{translate('email')}} : </h4></div>
                            <div class="mx-1"><h5>{{$deliveryMan->email}}</h5></div>
                        </div>
                        <div class="d-flex justify-content-start">
                            <div><h4 class="text-nowrap">{{translate('phone')}} : </h4></div>
                            <div class="mx-1"><h5>{{$deliveryMan->phone}}</h5></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 mt-3">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"> {{translate('bank_info')}}</h5>
                    </div>
                    <div class="card-body">
                        <div class="mt-2">
                            <div class="d-flex justify-content-start">
                                <div><h3 class="text-nowrap">{{translate('bank_name')}} : </h3></div>
                                <div class="mx-1">
                                    <h3>{{$deliveryMan->bank_name ?? translate('no_Data_found')}}</h3>
                                </div>
                            </div>
                            <div class="d-flex justify-content-start">
                                <div><h5 class="text-nowrap">{{translate('branch')}} : </h5></div>
                                <div class="mx-1">
                                    <h5>{{$deliveryMan->branch ?? translate('no_Data_found')}}</h5>
                                </div>
                            </div>
                            <div class="d-flex justify-content-start">
                                <div><h5 class="text-nowrap">{{translate('holder_name')}} : </h5></div>
                                <div class="mx-1">
                                    <h5>{{$deliveryMan->holder_name ?? translate('no_Data_found')}}</h5>
                                </div>
                            </div>
                            <div class="d-flex justify-content-start">
                                <div><h5 class="text-nowrap">{{translate('account_no')}} : </h5></div>
                                <div class="mx-1">
                                    <h5>{{$deliveryMan->account_no ?? translate('no_Data_found')}}</h5>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade py-5" id="exampleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{translate('cash_Withdraw')}}</h5>
                    <button id="invoice_close" type="button" class="close-btn" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body row">
                    <div class="col-md-12 mb-3">
                        <div class="d-flex flex-wrap gap-2 mt-3 title-color" id="chosen_price_div">
                            <div class="product-description-label">{{translate('total_Cash_In_Hand')}}: </div>
                            <div class="product-price">
                                <strong>{{ riderMoneyOfEach(account: $riderAccount ?? null, figure: 'cash_in_hand') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->cash_in_hand), currencyCode: getCurrencyCode()) : 0) }}</strong>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-12 mb-3">
                        <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" class="form-control" name="amount" placeholder="{{ translate('Enter_Amount_to_withdraw') }}">
                    </div>
                    <div class="col-md-12 mb-3">
                        <div class="text-center">
                            <form action="">
                                <button type="button" class="btn btn-danger" data-bs-dismiss="modal">{{ translate('Close') }}</button>
                                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#exampleModal">{{translate('collect_Cash')}}</button>
                            </form>
                        </div>
                        <hr class="non-printable">
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
