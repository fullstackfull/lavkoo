@extends('layouts.admin.app')

@section('title', translate('cross_border_route_rates'))

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('cross_border_route_rates')" :subtitle="translate('cross_border_route_rates_subtitle')" />

        @if (!$ready)
            <div class="alert alert-warning fs-12" role="alert">{{ translate('the_route_rate_table_has_not_been_created_yet') }}</div>
        @endif

        @if (!$charging)
            <div class="alert alert-info fs-12" role="alert">
                {{ translate('route_rates_are_saved_but_not_charged_yet_every_basket_pays_what_it_pays_today') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger fs-12" role="alert">
                @foreach ($errors->all() as $refusal)
                    <div>{{ $refusal }}</div>
                @endforeach
            </div>
        @endif

        @if (session('success'))
            <div class="alert alert-success fs-12" role="alert">{{ session('success') }}</div>
        @endif

        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0">{{ translate('price_a_route') }}</h5>
                <small class="text-muted">{{ translate('a_route_with_no_rate_is_charged_the_shipping_method_s_own_cost') }}</small>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.shipping.route-rates.record') }}" method="POST" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-sm-3">
                        <label class="form-label" for="source">{{ translate('ships_from') }}</label>
                        <select class="form-control" id="source" name="source" required>
                            @foreach ($sources as $source)
                                <option value="{{ $source }}" @selected(old('source') === $source)>{{ $source }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label" for="destination">{{ translate('ships_to') }}</label>
                        <select class="form-control" id="destination" name="destination" required>
                            @foreach ($destinations as $destination)
                                <option value="{{ $destination }}" @selected(old('destination') === $destination)>
                                    {{ $destination }}{{ ($money[$destination]['currency'] ?? null) ? ' — ' . $money[$destination]['currency'] : '' }}
                                </option>
                            @endforeach
                        </select>
                        <small class="text-muted">{{ translate('the_figures_are_typed_in_the_money_of_the_market_the_parcel_arrives_in') }}</small>
                    </div>

                    @foreach ($figures as $figure)
                        <div class="col-sm-3">
                            <label class="form-label" for="{{ $figure }}">{{ translate($figure) }}</label>
                            <input class="form-control" type="text" inputmode="decimal" id="{{ $figure }}" name="{{ $figure }}"
                                   value="{{ old($figure) }}"
                                   placeholder="{{ in_array($figure, $openEnded, true) ? translate('and_above') : '0' }}"
                                   @required(!in_array($figure, $openEnded, true))>
                        </div>
                    @endforeach

                    <div class="col-sm-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active'))>
                            <label class="form-check-label" for="is_active">{{ translate('this_rate_is_in_use') }}</label>
                        </div>
                    </div>
                    <div class="col-sm-3">
                        <button type="submit" class="btn btn--primary">{{ translate('save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">{{ translate('the_rates_a_person_entered') }}</h5>
                <small class="text-muted">{{ translate('the_narrowest_band_that_fits_a_parcel_is_the_one_charged') }}</small>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>{{ translate('route') }}</th>
                                <th>{{ translate('Currency') }}</th>
                                <th>{{ translate('weight') }}</th>
                                <th>{{ translate('order_value') }}</th>
                                <th>{{ translate('base_cost') }}</th>
                                <th>{{ translate('per_kg_cost') }}</th>
                                <th>{{ translate('free_over') }}</th>
                                <th>{{ translate('status') }}</th>
                                <th class="text-center">{{ translate('action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rates as $rate)
                                <tr>
                                    <td>{{ $rate->source }} &rarr; {{ $rate->destination }}</td>
                                    <td>{{ $rate->currency }}</td>
                                    <td>{{ $rate->min_weight }} &ndash; {{ $rate->max_weight ?? translate('and_above') }}</td>
                                    <td>{{ amountWithoutCode(amount: $rate->min_order_value, currencyCode: $rate->currency) }} &ndash; {{ $rate->max_order_value === null ? translate('and_above') : amountWithoutCode(amount: $rate->max_order_value, currencyCode: $rate->currency) }}</td>
                                    <td>{{ amountWithoutCode(amount: $rate->base_cost, currencyCode: $rate->currency) }}</td>
                                    <td>{{ amountWithoutCode(amount: $rate->per_kg_cost, currencyCode: $rate->currency) }}</td>
                                    <td>{{ $rate->free_over === null ? '—' : amountWithoutCode(amount: $rate->free_over, currencyCode: $rate->currency) }}</td>
                                    <td>
                                        <span class="badge {{ $rate->is_active ? 'badge-soft-success' : 'badge-soft-secondary' }}">
                                            {{ $rate->is_active ? translate('in_use') : translate('not_in_use') }}
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <form action="{{ route('admin.shipping.route-rates.switch', $rate->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="is_active" value="{{ $rate->is_active ? 0 : 1 }}">
                                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                                {{ $rate->is_active ? translate('stop_using_it') : translate('start_using_it') }}
                                            </button>
                                        </form>
                                        <form action="{{ route('admin.shipping.route-rates.destroy', $rate->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('remove') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center">{{ translate('no_route_has_been_priced_yet') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
