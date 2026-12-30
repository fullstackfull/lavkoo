{{-- Who owes points, the furthest below zero first: a return took back more than they still had. Expects what App\Services\Loyalty\CustomersWhosePointsAreBelowZero::report() answers. --}}
@use('App\Services\SellerCenter\Copy')
@use('App\Services\Storefront\StorefrontChoice')
<section class="k-owes" aria-labelledby="k-owes-name">
    <h2 id="k-owes-name" class="k-title">{{ translate('customers_with_points_below_zero') }}</h2>
    <p class="k-owes__said">
        {{ Copy::choice(
            singularKey: 'one_customer_has_a_points_balance_below_zero',
            pluralKey: 'n_customers_have_a_points_balance_below_zero',
            count: $customersBelowZero['customers'],
            replace: ['points' => $customersBelowZero['points']],
        ) }}
        {{ translate('a_refund_took_back_more_points_than_the_customer_still_had') }}
    </p>
    <ul class="k-owes__people">
        @foreach ($customersBelowZero['listed'] as $belowZero)
            <li>
                <a href="{{ route('admin.customer.view', ['user_id' => $belowZero['id']]) }}"><bdi>{{ $belowZero['name'] ?: translate('customer') . ' # ' . $belowZero['id'] }}</bdi></a>
                @if (StorefrontChoice::isTold(country: $belowZero['market']))<small>{{ StorefrontChoice::nameOf($belowZero['market']) }}</small>@endif
                <span class="k-num">{{ $belowZero['points'] }}</span>
            </li>
        @endforeach
    </ul>
    @if ($customersBelowZero['unlisted'] > 0)
        <p class="k-owes__more">
            {{ Copy::choice(
                singularKey: 'one_more_customer_is_below_zero',
                pluralKey: 'n_more_customers_are_below_zero',
                count: $customersBelowZero['unlisted'],
            ) }}
        </p>
    @endif
</section>
