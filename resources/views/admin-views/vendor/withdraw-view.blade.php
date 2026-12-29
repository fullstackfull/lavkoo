@extends('layouts.admin.app')

@section('title', translate('Withdraw information View'))

@section('content')
    @php
        $seller = $withdrawRequest->seller;
        $shop = $seller?->shop;
    @endphp
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('cheque_for_the_shop')" :back="route('admin.vendors.withdraw_list')" :backLabel="translate('all_requests')" />

        <div class="k-chequebook">
            @include('admin-views.vendor.partials._cheque', ['request' => $withdrawRequest, 'sum' => $requestMoney[$withdrawRequest['id']]->written(amount: $withdrawRequest['amount']), 'large' => true])

            <section class="k-counterfoil" aria-labelledby="k-counterfoil-name">
                <h2 class="k-counterfoil__name" id="k-counterfoil-name">{{ translate('your_answer') }}</h2>
                @if ($withdrawRequest->approved == 0)
                    <form action="{{route('admin.vendors.withdraw_status',[$withdrawRequest['id']])}}" method="POST">
                        @csrf
                        <div class="k-counterfoil__ways" role="radiogroup" aria-labelledby="k-counterfoil-name">
                            <label><input type="radio" class="form-check-input" name="approved" value="1" required><b>{{ translate('pay_the_shop') }}</b><small>{{ translate('the_amount_counts_as_paid_out_and_leaves_what_the_shop_is_owed') }}</small></label>
                            <label class="is-no"><input type="radio" class="form-check-input" name="approved" value="2" required><b>{{ translate('deny') }}</b><small>{{ translate('the_amount_goes_back_to_the_wallet_of_the_shop') }}</small></label>
                        </div>
                        <label class="k-counterfoil__note" for="message-text">{{ translate('note_about_transaction_or_request') }}</label>
                        <textarea class="form-control" name="note" id="message-text" rows="3" dir="auto"></textarea>
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('send_the_answer') }}</button>
                        <p class="k-quiet">{{ translate('the_answer_is_final') }}</p>
                    </form>
                @else
                    <p class="k-counterfoil__told"><x-k.icon :name="$withdrawRequest?->approved == 1 ? 'check' : 'close'" :size="18" />{{translate($withdrawRequest?->approved == 1 ? 'approved' : 'denied')}}</p>
                    <dl class="k-counterfoil__said">
                        <div><dt>{{ translate('answered_on') }}</dt> <dd><time datetime="{{ $withdrawRequest->updated_at }}">{{ dateForItsReaders($withdrawRequest->updated_at, 'j M Y, g:i A') }}</time></dd></div>
                        <div><dt>{{ translate('note') }}</dt> <dd><bdi>{{ $withdrawRequest->transaction_note ?: translate('no_note_was_written') }}</bdi></dd></div>
                    </dl>
                @endif
            </section>
        </div>

        <div class="k-payee">
            <section aria-labelledby="k-payee-account">
                <h2 class="k-title" id="k-payee-account">{{ translate('the_account_it_goes_to') }}</h2>
                <dl>
                    @if($withdrawalMethod)
                        @php($withdrawalMethod = is_array($withdrawalMethod) ? $withdrawalMethod : (is_object($withdrawalMethod) ? (array) $withdrawalMethod : json_decode($withdrawalMethod, true)))
                        @foreach($withdrawalMethod as $key => $method)
                            <div><dt>{{ translateIfKnown(ucwords(str_replace('_', ' ', $key))) }}</dt> <dd dir="auto">{{ is_scalar($method) ? $method : '' }}</dd></div>
                        @endforeach
                    @else
                        <div><dt>{{ translate('bank_name') }}</dt> <dd dir="auto">{{ $seller->bank_name ?? translate('no_data_found') }}</dd></div>
                        <div><dt>{{ translate('branch') }}</dt> <dd dir="auto">{{ $seller->branch ?? translate('no_data_found') }}</dd></div>
                        <div><dt>{{ translate('holder_name') }}</dt> <dd dir="auto">{{ $seller->holder_name ?? translate('no_data_found') }}</dd></div>
                        <div><dt>{{ translate('account_no') }}</dt> <dd dir="auto">{{ $seller->account_no ?? translate('no_data_found') }}</dd></div>
                    @endif
                </dl>
            </section>
            <section aria-labelledby="k-payee-who">
                <h2 class="k-title" id="k-payee-who">{{ translate('who_asks') }}</h2>
                @if ($seller)
                    <dl>
                        <div><dt>{{ translate('request_time') }}</dt> <dd><time datetime="{{ $withdrawRequest->created_at }}">{{ dateForItsReaders($withdrawRequest->created_at, 'j M Y, g:i A') }}</time></dd></div>
                        <div><dt>{{ translate('name') }}</dt> <dd><a dir="auto" href="{{ route('admin.vendors.view', $seller['id']) }}">{{ $seller->f_name . ' ' . $seller->l_name }}</a></dd></div>
                        <div><dt>{{ translate('phone') }}</dt> <dd><a dir="ltr" href="tel:{{ $seller->phone }}">{{ $seller->phone }}</a></dd></div>
                        <div><dt>{{ translate('email') }}</dt> <dd><a dir="ltr" href="mailto:{{ $seller->email }}">{{ $seller->email }}</a></dd></div>
                        @if($withdrawRequest->seller->shop)
                            <div><dt>{{ translate('shop_Phone') }}</dt> <dd><a dir="ltr" href="tel:{{ $shop->contact }}">{{ $shop->contact }}</a></dd></div>
                            <div><dt>{{ translate('address') }}</dt> <dd dir="auto">{{ $shop->address }}</dd></div>
                        @endif
                    </dl>
                @else
                    <p>{{ translate('the_seller_is_no_longer_here') }}</p>
                @endif
            </section>
        </div>
    </div>
@endsection
