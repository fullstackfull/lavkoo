@extends('layouts.vendor.app')

@section('title',translate('cash_Withdraw'))

@section('content')

    <div class="content container-fluid">
        <div class="mb-3">
            <h1 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                {{translate('collect_Cash')}}
            </h1>
        </div>
        <div class="k-desk">
            <div class="k-desk__make">
                <div class="row mb-5">
                    <div class="col-12">
                        <div class="card">
                            <form action="{{ route('vendor.delivery-man.wallet.cash-collect', ['id' => $deliveryMan->id]) }}" method="post">
                                @csrf
                            <div class="card-body">
                                <h5 class="mb-0 page-header-title d-flex align-items-center gap-2 border-bottom pb-3 mb-3">
                                    <i class="tio-money"></i>
                                    {{translate('cash_Withdraw')}}
                                </h5>
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <div class="d-flex flex-wrap gap-2 mt-3 title-color" id="chosen_price_div">
                                            <div class="product-description-label">{{translate('total_Cash_In_Hand')}}: </div>
                                            <div class="product-price">
                                                <strong>{{ riderMoneyOfEach(account: $riderAccount ?? null, figure: 'cash_in_hand') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->cash_in_hand), currencyCode: getCurrencyCode()) : 0) }}</strong>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
        @if (isset($riderAccount) && $riderAccount->count() > 1)
                                        <div class="form-group">
                                            <select name="currency_code" class="form-control" aria-label="{{ translate('which_money_is_handed_over') }}" required>
                                                <option value="">{{ translate('which_money_is_handed_over') }}</option>
                                                @foreach ($riderAccount as $held)
                                                    <option value="{{ $held['currency_code'] }}">{{ $held['currency_code'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
        @elseif (isset($riderAccount))
                                        <input type="hidden" name="currency_code" value="{{ $riderAccount->first()['currency_code'] ?? '' }}">
        @endif
                                        <div class="form-group">
                                            <input type="number" name="amount" class="form-control" min="{{ isset($riderAccount) ? '.001' : '.01' }}" step="any" placeholder="{{ translate('enter_withdraw_amount') }}"
                                                   required>
                                            @if($errors->any())
                                                @foreach ($errors->all() as $error)
                                                    <span class="text-danger">{{ $error }}</span>
                                                @endforeach
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex gap-3 justify-content-end">
                                    <button type="submit" class="btn btn--primary px-4">{{translate('receive')}}</button>
                                </div>
                            </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <div class="k-desk__list">
                <div class="row">
                    <div class="col-sm-12 mb-3">
                        <x-k.card :title="translate('collected_cash')" :padded="false">
                            <div class="k-table-wrap">
                                <table class="k-table">
                                    <thead>
                                    <tr>
                                        <th>{{ translate('SL') }}</th>
                                        <th>{{ translate('name') }}</th>
                                        <th class="k-table__num">{{ translate('amount') }}</th>
                                        <th>{{ translate('Transaction_Date') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody id="set-rows">
                                    @foreach($transactions as $transaction)
                                        <tr>
                                            <td><span class="k-num">{{ $loop->iteration }}</span></td>
                                            <td>
                                                {{ $deliveryMan->f_name. ' ' .$deliveryMan->l_name  }}
                                            </td>
                                            <td class="k-table__num">
                                                <span class="k-num">{{ riderMoney(currencyCode: $transaction['currency_code'], amount: $transaction['credit']) }}</span>
                                            </td>
                                            <td>
                                                <span class="k-num">{{ date_format( $transaction['created_at'], 'd-M-Y, h:i:s A') }}</span>
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @if(count($transactions)==0)
                                <x-k.empty icon="reports" :title="translate('no_data_found')" />
                            @endif
                            @if ($transactions->total() > 0)
                                <x-slot:footer>
                                    {!! $transactions->appends(request()->except('page'))->links() !!}
                                </x-slot:footer>
                            @endif
                        </x-k.card>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
