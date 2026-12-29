{{-- The four questions about a rider. What names no country, their money and their stars, is not offered to an employee of some countries: the pages answer nobody of them. --}}
@php $seesAll = !app(\App\Services\Staff\StaffCountryScope::class)->restricts(); @endphp
<x-k.way :label="translate('their_file')">
    @if ($seesAll)<x-k.way-to :href="route('admin.delivery-man.earning-statement-overview', ['id' => $deliveryMan['id']])" :open="Request::is('admin/delivery-man/earning-statement-overview/*', 'admin/delivery-man/collect-cash/*')">{{ translate('money_between_us') }}</x-k.way-to>@endif
    <x-k.way-to :href="route('admin.delivery-man.order-history-log', ['id' => $deliveryMan['id']])" :open="Request::is('admin/delivery-man/order-history-log*')">{{ translate('their_road') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.delivery-man.order-wise-earning', ['id' => $deliveryMan['id']])" :open="Request::is('admin/delivery-man/order-wise-earning*')">{{ translate('what_they_earned') }}</x-k.way-to>
    @if ($seesAll && (int) $deliveryMan['seller_id'] === 0)<x-k.way-to :href="route('admin.delivery-man.rating', ['id' => $deliveryMan['id']])" :open="Request::is('admin/delivery-man/rating/*')">{{ translate('what_is_said_of_them') }}</x-k.way-to>@endif
</x-k.way>
