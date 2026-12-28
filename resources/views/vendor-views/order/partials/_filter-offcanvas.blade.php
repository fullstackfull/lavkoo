{{-- What the list of the shop's orders is narrowed by, asked as people ask it. order.js answers the period and the customer. --}}
@php
    $whens = ['all' => 'any_time', 'today' => 'Today', 'this_week' => 'this_Week', 'this_month' => 'this_Month', 'this_year' => 'this_Year', 'custom_date' => 'a_period_of_your_own'];
    $places = [
        'pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Packaging', 'out_for_delivery' => 'Out_For_Delivery',
        'delivered' => 'Delivered', 'canceled' => 'Canceled', 'failed' => 'Failed_to_Deliver', 'returned' => 'Returned',
    ];
    $settled = request('order_amount_settlement', []);
@endphp
<form action="{{route('vendor.orders.list', ['status'=>request('status')])}}" id="form-data" method="GET">
    <div class="offcanvas-sidebar k-sheet k-asks" id="offcanvasOrderFilter">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="k-order-asks-name">
            <header class="offcanvas-header">
                <h2 id="k-order-asks-name">{{ translate('which_orders_do_you_want') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
            </header>
            <div class="offcanvas-body">
                @foreach ($sorting->inTheAddress() as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                @if(request('delivery_man_id'))
                    <input type="hidden" name="delivery_man_id" value="{{ requestString('delivery_man_id') }}">
                @endif

                <section>
                    <h3>{{ translate('when_were_they_placed') }}</h3>
                    <div class="k-field">
                        <x-k.choose for="date_type" look="words" class="k-asks__chips" :label="translate('Date_Type')">
                            @foreach ($whens as $when => $name)<x-k.choice :value="$when">{{ translate($name) }}</x-k.choice>@endforeach
                        </x-k.choose>
                        <select name="date_type" id="date_type" aria-label="{{ translate('Date_Type') }}">
                            @foreach ($whens as $when => $name)
                                <option value="{{ $when }}" {{ ($dateType ?: 'all') == $when ? 'selected' : '' }}>{{ translate($name) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="k-asks__period">
                        <div class="k-field" id="from_div">
                            <label for="from_date">{{ translate('from') }}</label>
                            <input type="date" name="from" value="{{ $from }}" id="from_date" class="form-control">
                        </div>
                        <div class="k-field" id="to_div">
                            <label for="to_date">{{ translate('to') }}</label>
                            <input class="form-control" type="date" value="{{ $to }}" name="to" id="to_date">
                        </div>
                    </div>
                </section>

                @if($status == 'all')
                    <section>
                        <h3>{{ translate('where_are_they_now') }}</h3>
                        <div class="k-asks__chips">
                            @foreach ($places as $place => $name)
                                <label><input type="checkbox" id="inlineCheckbox{{ $loop->iteration }}" name="order_current_status[]" value="{{ $place }}" {{ in_array($place, $orderStatus) ? 'checked' : '' }}><x-k.state :status="$place">{{ translate($name) }}</x-k.state></label>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section>
                    <h3>{{ translate('are_they_paid') }}</h3>
                    <div class="k-asks__chips">
                        @foreach (['paid' => ['inlineCheckboxPaid', 'Paid'], 'unpaid' => ['inlineCheckboxUnpaid', 'Unpaid']] as $paid => [$id, $name])
                            <label><input type="checkbox" id="{{ $id }}" name="payment_status[]" value="{{ $paid }}" {{ in_array($paid, $paymentPaidStatus) ? 'checked' : '' }}><span>{{ translate($name) }}</span></label>
                        @endforeach
                    </div>
                    <div class="k-asks__chips" role="group" aria-labelledby="k-asks-settled">
                        <p id="k-asks-settled">{{ translate('after_a_change_of_the_products') }}</p>
                        @foreach (['due' => ['hasDueAmount', 'the_customer_still_owes'], 'return' => ['hasReturnAmount', 'the_customer_gets_money_back']] as $open => [$id, $name])
                            <label><input type="checkbox" id="{{ $id }}" name="order_amount_settlement[]" value="{{ $open }}" {{ in_array($open, $settled) ? 'checked' : '' }}><span>{{ translate($name) }}</span></label>
                        @endforeach
                    </div>
                </section>

                @if (($status == 'all' || $status == 'delivered') && !request()->has('delivery_man_id'))
                    <section>
                        <h3>{{ translate('where_were_they_sold') }}</h3>
                        <div class="k-asks__chips">
                            @foreach (['pos' => ['inlineCheckboxPosOrder', 'Only_POS_Orders'], 'default_type' => ['inlineCheckboxWebsiteOrder', 'Only_Website_Orders']] as $type => [$id, $name])
                                <label><input type="checkbox" id="{{ $id }}" value="{{ $type }}" name="order_types[]" {{ in_array($type, $orderTypes) ? 'checked' : '' }}><span>{{ translate($name) }}</span></label>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section>
                    <h3 id="k-asks-whose">{{ translate('whose_orders') }}</h3>
                    <input type="hidden" id='customer_id' name="customer_id" value="{{request('customer_id') ? request('customer_id') : 'all'}}">
                    <select id="customer_id_value" class="custom-select" aria-labelledby="k-asks-whose">
                        @foreach($customers as $customer)
                            <option value="{{ $customer['id'] }}" {{ (request('customer_id', 'all') === (string) $customer['id']) ? 'selected' : '' }}>{{ $customer['text'] }}</option>
                        @endforeach
                    </select>
                </section>
            </div>
            <footer class="offcanvas-footer k-asks__end">
                <a class="k-btn k-btn--ghost" href="{{ route('vendor.orders.list', ['status' => request('status')]) }}">{{ translate('clear_all') }}</a>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('show_the_orders') }}</button>
            </footer>
        </div>
    </div>
</form>
