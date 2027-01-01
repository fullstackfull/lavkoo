@extends('layouts.admin.app')

@section('title', translate('copy_to_another_market'))

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('copy_to_another_market')" :subtitle="translate('the_order_names_and_what_is_hidden_go_over_and_no_account_company_or_key')" />
        @include('admin-views.payments.gateways._head', ['current' => 'copy'])
        <form action="{{ route('admin.payments.gateways.copying') }}" method="get" class="k-pay-ask">
            @foreach (['from' => $from, 'to' => $to] as $side => $chosen)
                <x-k.field :label="translate($side === 'from' ? 'from_market' : 'to_market')" for="copy-{{ $side }}"><select class="form-select" id="copy-{{ $side }}" name="{{ $side }}" required><option value="">{{ translate('choose') }}</option>@foreach ($markets as $market)<option value="{{ $market->key }}" @selected($chosen?->key === $market->key)>{{ $market->name }}</option>@endforeach</select></x-k.field>
            @endforeach
            <x-k.button type="submit">{{ translate('show_what_it_would_be') }}</x-k.button>
        </form>
        @isset($after)
            <div class="k-pay-lines">
                @foreach (['as_it_is' => $before, 'as_it_would_be' => $after] as $title => $places)
                    <section class="k-pane k-pay-line-up">
                        <header><x-k.flag :market="$to->key" :size="34" /><h2>{{ $to->name }}</h2><span>{{ \App\Services\Payments\Panel\WordsOfPaying::named($title) }}</span></header>
                        <ol>
                            @foreach ($places as $place)
                                @php($isByHand = in_array($overview->describe(key: $place->gateway)?->standing->value, ['manual', 'internal'], true))
                                <li @class(['is-hidden' => !$place->isOn])><b class="k-num">{{ $place->position ?? '–' }}</b><bdi>{{ \App\Services\Payments\NameOfAGateway::shown(key: $place->gateway) }}</bdi>@if (!$isByHand && !in_array($place->gateway, $withAnAccount, true))<small class="is-bad">{{ translate('no_account_there_so_it_is_not_shown_yet') }}</small>@elseif ($place->isDefault)<small>{{ translate('chosen_beforehand') }}</small>@endif</li>
                            @endforeach
                        </ol>
                    </section>
                @endforeach
            </div>
            <form action="{{ route('admin.payments.gateways.copy') }}" method="post">
                @csrf
                <input type="hidden" name="from" value="{{ $from->key }}"><input type="hidden" name="to" value="{{ $to->key }}">
                @include('admin-views.payments.gateways._keep')
            </form>
        @endisset
    </div>
@endsection
