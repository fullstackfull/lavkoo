{{-- Said once to a guest whose order was placed, over the home page. A signed-in customer is told the same over the orders (users-profile/orders/_success). --}}
@if ($orderSuccessIds && !auth('customer')->check())
    <x-lk.area name="buying" />
    <div class="modal fade" id="order_successfully" aria-labelledby="order_successfully_title" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content lk-placed-window">
                <button class="lk-window__shut lk-placed-window__shut" type="button" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
                @include('web-views.partials._order-is-placed', ['numbers' => $orderSuccessIds, 'isNewCustomer' => $isNewCustomerInSession ?? false, 'titleId' => 'order_successfully_title'])
            </div>
        </div>
    </div>
@endif
