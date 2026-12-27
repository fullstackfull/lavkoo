@extends('layouts.vendor.app')

@section('title',translate('earning_Statement'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3">
            <h1 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                {{translate('earning_Statement')}}
            </h1>
        </div>
        @include('vendor-views.delivery-man.pages-inline-menu')
        <div class="flex-between d-sm-flex row align-items-center justify-content-between mb-2 mx-1">
            <div>
                <a href="{{route('vendor.delivery-man.list')}}"
                   class="btn btn--primary mt-3 mb-3">{{translate('back_to_delivery-man_list')}}</a>
            </div>
            <div></div>
        </div>
        <x-k.ledger class="mb-3" id="order_stats" :title="translate('deliveryman_Wallet')" :leadLabel="translate('cash_in_hand')"
                    :leadAmount="riderMoneyOfEach(account: $riderAccount ?? null, figure: 'cash_in_hand') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount:$deliveryMan->wallet->cash_in_hand), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode()))"
                    :rows="[
                        ['label' => translate('Current_Balance'), 'amount' => riderMoneyOfEach(account: $riderAccount ?? null, figure: 'current_balance') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount:$deliveryMan->wallet->current_balance), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount:0, currencyCode: getCurrencyCode()))],
                        ['label' => translate('total_withdrawn'), 'amount' => riderMoneyOfEach(account: $riderAccount ?? null, figure: 'total_withdraw') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount:$deliveryMan->wallet->total_withdraw), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount:0, currencyCode: getCurrencyCode()))],
                        ['label' => translate('pending_withdraw'), 'amount' => riderMoneyOfEach(account: $riderAccount ?? null, figure: 'pending_withdraw') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount:$deliveryMan->wallet->pending_withdraw), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount:0, currencyCode: getCurrencyCode()))],
                        ['label' => translate('withdrawable_balance'), 'amount' => riderMoneyOfEach(account: $riderAccount ?? null, figure: 'withdrawable_balance') ?? (empty($withdrawableBalance) ? setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: usdToDefaultCurrency(amount: $withdrawableBalance), currencyCode: getCurrencyCode()))],
                    ]">
            <x-slot:action><a href="{{ route('vendor.delivery-man.wallet.cash-collect', ['id' => $deliveryMan->id]) }}" class="btn btn--primary text-capitalize">{{translate('collect_cash')}}</a></x-slot:action>
        </x-k.ledger>

        <div class="row">
            <div class="col-md-6 mt-3">
                <div class="card">
                    <div class="card-header text-capitalize">
                        <h5 class="mb-0 text-capitalize">{{translate('delivery_man_account')}}</h5>
                    </div>
                    <div class="card-body">
                        <div class="flex-start">
                            <div><h4>{{translate('status')}} : </h4></div>
                            <div class="mx-1">
                                <h4>{!! $deliveryMan->is_active == 1?'<label class="badge badge-success">'.translate('Active').'</label>':'<label class="badge badge-danger">'.translate('inactive').'</label>' !!}</h4>
                            </div>
                        </div>
                        <div class="flex-start">
                            <div><h5 class="text-nowrap">{{translate('name')}} : </h5></div>
                            <div class="mx-1"><h5>{{$deliveryMan->f_name}} {{$deliveryMan->l_name}}</h5></div>
                        </div>
                        <div class="flex-start">
                            <div><h5>{{translate('email')}} : </h5></div>
                            <div class="mx-1"><h5>{{$deliveryMan->email}}</h5></div>
                        </div>
                        <div class="flex-start">
                            <div><h5>{{translate('phone')}} : </h5></div>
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
                            <div class="flex-start">
                                <div><h4>{{translate('bank_name')}} : </h4></div>
                                <div class="mx-1">
                                    <h4>{{$deliveryMan->bank_name ??  translate('no_data_found')}}</h4>
                                </div>
                            </div>
                            <div class="flex-start">
                                <div><h6>{{translate('branch')}} : </h6></div>
                                <div class="mx-1">
                                    <h6>{{$deliveryMan->branch ??  translate('no_data_found')}}</h6>
                                </div>
                            </div>
                            <div class="flex-start">
                                <div><h6>{{translate('holder_name')}} : </h6></div>
                                <div class="mx-1">
                                    <h6>{{$deliveryMan->holder_name ?? translate('no_data_found')}}</h6>
                                </div>
                            </div>
                            <div class="flex-start">
                                <div><h6>{{translate('account_no')}} : </h6></div>
                                <div class="mx-1">
                                    <h6>{{$deliveryMan->account_no ?? translate('no_data_found')}}</h6>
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
                    <button id="invoice_close" type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body row">
                    <div class="col-md-12 mb-3">
                        <div class="d-flex flex-wrap gap-2 mt-3 title-color" id="chosen_price_div">
                            <div class="product-description-label">{{translate('total_Cash_In_Hand')}}: </div>
                            <div class="product-price">
                                <strong>{{ riderMoneyOfEach(account: $riderAccount ?? null, figure: 'cash_in_hand') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount:$deliveryMan->wallet->cash_in_hand), currencyCode: getCurrencyCode()) : 0) }}</strong>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-12 mb-3">
                        <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" class="form-control" name="amount" placeholder="{{ translate('Enter_Amount_to_withdraw') }}">
                    </div>
                    <div class="col-md-12 mb-3">
                        <div class="mt-4 text-center">
                            <form action="">
                                <button type="button" class="btn btn-danger" data-dismiss="modal">{{translate('close')}}</button>
                                <button class="btn btn--primary text-capitalize" data-toggle="modal" data-target="#exampleModal">{{translate('collect_cash')}}</button>
                            </form>
                        </div>
                        <hr class="non-printable">
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
