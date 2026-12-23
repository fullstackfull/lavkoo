@extends('layouts.admin.app')

@section('title', translate('coupons_of_the_campaign'))

@section('content')
    <div class="content container-fluid">
        @include('admin-views.commerce._nav', ['current' => 'campaigns'])

        <div class="mb-3">
            <h2 class="h1 mb-1">{{ translate('coupons_of_the_campaign') }}: {{ $campaign->name }}</h2>
            <p class="text-muted mb-0">{{ translate('a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen') }}</p>
        </div>

        <form action="{{ route('admin.commerce.campaigns.coupons.update', ['id' => $campaign->id]) }}" method="post">
            @csrf
            @forelse ($couponsOfMarket as $market => $coupons)
                <div class="card mb-3" id="coupons-of-{{ $market }}">
                    <div class="card-header d-flex align-items-center gap-2">
                        <h5 class="mb-0">{{ $market }}</h5>
                        @if (!in_array($market, $marketsOfTheCampaign, true))
                            <span class="badge badge-soft-warning">{{ translate('the_campaign_does_not_run_in_this_market') }}</span>
                        @endif
                    </div>
                    <div class="card-body p-0">
                        <div class="k-table-wrap">
                            <table class="k-table">
                                <thead>
                                    <tr>
                                        <th></th>
                                        <th>{{ translate('coupon') }}</th>
                                        <th class="text-center">{{ translate('discount') }}</th>
                                        <th class="text-center">{{ translate('minimum_purchase') }}</th>
                                        <th class="text-center">{{ translate('limit_for_same_user') }}</th>
                                        <th class="text-center">{{ translate('eligible_items') }}</th>
                                        <th class="text-center">{{ translate('budget') }}</th>
                                        <th class="text-center">{{ translate('duration') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @foreach ($coupons as $coupon)
                                    @php($spend = $spending[$coupon->id])
                                    @php($rule = $items[$coupon->id])
                                    <tr>
                                        <td class="text-center">
                                            <input type="checkbox" name="coupons[]" value="{{ $coupon->id }}" id="coupon-{{ $coupon->id }}"
                                                   @checked(in_array($coupon->id, $linked, true))>
                                        </td>
                                        <td>
                                            <label class="mb-0" for="coupon-{{ $coupon->id }}">
                                                <span class="fw-bold">{{ $coupon->title }}</span> · <code dir="ltr">{{ $coupon->code }}</code>
                                            </label>
                                            @if (!$coupon->status)
                                                <span class="badge badge-soft-secondary">{{ translate('inactive') }}</span>
                                            @endif
                                            @if (in_array($coupon->id, $waiting, true))
                                                <span class="badge badge-soft-warning">{{ translate('closed_until_a_campaign_of_it_runs') }}</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            {{ $coupon->coupon_type === 'free_delivery' ? translate('free_delivery') : $amounts[$coupon->id]['discount'] }}
                                        </td>
                                        <td class="text-center">{{ $amounts[$coupon->id]['minimumPurchase'] }}</td>
                                        <td class="text-center">{{ $coupon->limit ?? '—' }}</td>
                                        <td class="text-center">
                                            @if ($rule === null)
                                                {{ translate('all_products') }}
                                            @else
                                                {{ count($rule['products']) }} {{ translate('products') }}
                                                · {{ count($rule['categories']) }} {{ translate('categories') }}
                                                · {{ count($rule['brands']) }} {{ translate('brands') }}
                                            @endif
                                        </td>
                                        <td class="text-center">{{ $spend === null ? '—' : $spend['spent'] . ' / ' . $spend['budget'] }}</td>
                                        <td class="text-center small" dir="ltr">{{ $coupon->start_date?->format('Y-m-d') }}<br>{{ $coupon->expire_date?->format('Y-m-d') }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @empty
                <div class="alert alert-info">{{ translate('no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet') }}</div>
            @endforelse

            <div class="d-flex justify-content-end gap-2">
                <a href="{{ route('admin.commerce.campaigns.index') }}" class="btn btn-secondary">{{ translate('back') }}</a>
                <button type="submit" class="btn btn-primary">{{ translate('save_Changes') }}</button>
            </div>
        </form>
    </div>
@endsection
