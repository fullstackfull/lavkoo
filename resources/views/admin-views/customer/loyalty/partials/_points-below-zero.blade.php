@use('App\Services\SellerCenter\Copy')
@use('App\Services\Storefront\StorefrontChoice')
<x-k.card class="mb-3" :title="translate('customers_with_points_below_zero')" :padded="false">
    <div class="p-3">
        <div class="bg-warning bg-opacity-10 fs-12 px-12 py-10 text-dark rounded d-flex gap-2 align-items-center">
            <i class="fi fi-sr-info text-warning"></i>
            <span>
                {{ Copy::choice(
                    singularKey: 'one_customer_has_a_points_balance_below_zero',
                    pluralKey: 'n_customers_have_a_points_balance_below_zero',
                    count: $customersBelowZero['customers'],
                    replace: ['points' => $customersBelowZero['points']],
                ) }}
                {{ translate('a_refund_took_back_more_points_than_the_customer_still_had') }}
            </span>
        </div>
    </div>
    <div class="k-table-wrap">
        <table class="k-table">
            <thead><tr><th>{{ translate('Customer_Name') }}</th><th class="k-table__num">{{ translate('loyalty_point') }}</th></tr></thead>
            <tbody>
            @foreach ($customersBelowZero['listed'] as $belowZero)
                <tr>
                    <td>
                        <a href="{{ route('admin.customer.view', ['user_id' => $belowZero['id']]) }}" class="text-dark text-hover-primary">
                            {{ $belowZero['name'] ?: translate('customer') . ' # ' . $belowZero['id'] }}
                        </a>
                        @if ($belowZero['market'] !== '')
                            <div class="fs-12 text-muted">{{ StorefrontChoice::nameOf($belowZero['market']) }}</div>
                        @endif
                    </td>
                    <td class="k-table__num"><span class="k-num">{{ $belowZero['points'] }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if ($customersBelowZero['unlisted'] > 0)
        <x-slot:footer>
            <span class="fs-12 text-muted">
                {{ Copy::choice(
                    singularKey: 'one_more_customer_is_below_zero',
                    pluralKey: 'n_more_customers_are_below_zero',
                    count: $customersBelowZero['unlisted'],
                ) }}
            </span>
        </x-slot:footer>
    @endif
</x-k.card>
