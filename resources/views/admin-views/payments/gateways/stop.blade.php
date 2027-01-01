@extends('layouts.admin.app')

@section('title', translate('stop_an_account'))

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate($market === null ? 'stop_this_account_in_every_market' : 'stop_in_this_market')" :subtitle="$account->label"
                         :back="route('admin.payments.gateways.show', ['gateway' => $account->gateway, 'section' => 'accounts'])" :back-label="translate('gateway_section_accounts')" />
        <form action="{{ route('admin.payments.gateways.accounts.stop', ['account' => $account->id] + ($market === null ? [] : ['market' => $market])) }}" method="post" class="k-pane k-publish">
            @csrf
            <input type="hidden" name="version" value="{{ $version }}">
            <h2>{{ translate('it_stops_at_once_for_new_payments') }}</h2>
            <ul class="k-queue">
                @foreach ($market === null ? $served : [$market] as $one)<li><x-k.flag :market="$one" :size="34" /><span>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $one) }}</span></li>@endforeach
            </ul>
            <p class="k-pay-quiet">{{ translate('payments_that_were_begun_are_still_finished_and_refunds_still_go') }}</p>
            @if ($market !== null && count($served) > 1)<p class="k-pay-quiet">{{ translate('the_other_markets_of_this_account_go_on') }}: {{ count($served) - 1 }}</p>@endif
            @include('admin-views.payments.gateways._no-way-left')
            <x-k.field :label="translate('why_in_a_few_words')" for="stop-words"><input class="form-control" id="stop-words" name="words" maxlength="190"></x-k.field>
            <div class="k-pay-keep">
                <x-k.button variant="ghost" :href="route('admin.payments.gateways.show', ['gateway' => $account->gateway, 'section' => 'accounts'])">{{ translate('cancel') }}</x-k.button>
                <x-k.button type="submit" variant="danger">{{ translate('stop_it_now') }}</x-k.button>
            </div>
        </form>
    </div>
@endsection
