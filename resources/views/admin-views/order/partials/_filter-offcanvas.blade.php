{{-- What the list of orders is narrowed by, asked as people ask it. order.js answers the period, the shop and the customer. --}}
@php
    use App\Models\OrderStaffNote;
    use App\Services\Orders\NotesOfTheStaff;
    use App\Services\Storefront\StorefrontChoice;

    $whens = ['all' => 'any_time', 'today' => 'Today', 'this_week' => 'this_Week', 'this_month' => 'this_Month', 'this_year' => 'this_Year', 'custom_date' => 'a_period_of_your_own'];
    $places = [
        'pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Packaging', 'out_for_delivery' => 'Out_For_Delivery',
        'delivered' => 'Delivered', 'canceled' => 'Canceled', 'failed' => 'Failed_to_Deliver', 'returned' => 'Returned',
    ];
    $settled = request('order_amount_settlement', []);
@endphp
@inject('notesOfTheStaff', NotesOfTheStaff::class)
<form action="{{ route('admin.orders.list', ['status' => request('status')]) }}" id="form-data" method="GET">
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="offcanvasOrderFilter" aria-labelledby="offcanvasOrderFilterLabel">
        <header class="offcanvas-header">
            <h2 id="offcanvasOrderFilterLabel">{{ translate('which_orders_do_you_want') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </header>
        <div class="offcanvas-body">
            @foreach ($sorting->inTheAddress() as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            @if (request('delivery_man_id'))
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

            @if (count($markets) > 1)
                <section>
                    <h3>{{ translate('in_which_market') }}</h3>
                    <div class="k-field">
                        <x-k.choose for="orders-storefront" look="words" class="k-asks__chips" :label="translate('market')">
                            <x-k.choice value="">{{ translate('all_markets') }}</x-k.choice>
                            @foreach ($markets as $one)<x-k.choice :value="$one"><x-k.flag :market="$one" :size="18" />{{ StorefrontChoice::nameOf(country: $one) }}</x-k.choice>@endforeach
                        </x-k.choose>
                        <select name="storefront" id="orders-storefront" aria-label="{{ translate('market') }}">
                            <option value="">{{ translate('all_markets') }}</option>
                            @foreach ($markets as $one)<option value="{{ $one }}" @selected($one === $market)>{{ StorefrontChoice::nameOf(country: $one) }}</option>@endforeach
                        </select>
                    </div>
                    <p>{{ translate('amounts_can_be_put_in_order_once_one_market_is_chosen') }}</p>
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

            @if ($status == 'all')
                <section>
                    <h3>{{ translate('where_are_they_now') }}</h3>
                    <div class="k-asks__chips">
                        @foreach ($places as $place => $name)
                            <label><input type="checkbox" id="inlineCheckbox{{ $loop->iteration }}" name="order_current_status[]" value="{{ $place }}" {{ in_array($place, $orderStatus) ? 'checked' : '' }}><x-k.state :status="$place">{{ translate($name) }}</x-k.state></label>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($notesOfTheStaff->areKept())
                <section>
                    <h3>{{ translate('did_the_customer_confirm_by_phone') }}</h3>
                    <div class="k-segments k-segments--fields" role="radiogroup" data-k-segments aria-label="{{ translate('did_the_customer_confirm_by_phone') }}">
                        @foreach (['' => 'All', OrderStaffNote::CONFIRMED => 'confirmed_by_phone', NotesOfTheStaff::NOT_CONFIRMED => 'not_confirmed_yet'] as $call => $name)
                            <label><input class="visually-hidden" type="radio" name="{{ NotesOfTheStaff::FILTER }}" value="{{ $call }}" @checked(requestString(NotesOfTheStaff::FILTER) === $call)>{{ translate($name) }}</label>
                        @endforeach
                    </div>
                </section>
            @endif

            <section>
                <h3>{{ translate('who_sold_them') }}</h3>
                <div class="k-segments k-segments--fields" role="radiogroup" data-k-segments aria-label="{{ translate('Show_Order_For') }}">
                    <label for="inlineRadioAll"><input type="radio" name="filter" id="inlineRadioAll" value="all" {{ empty($filter) || $filter == 'all' ? 'checked' : '' }}>{{ translate('All') }}</label>
                    <label for="inlineRadioInhouse"><input type="radio" name="filter" id="inlineRadioInhouse" value="admin" {{ $filter == 'admin' ? 'checked' : '' }}>{{ translate('the_platform') }}</label>
                    <label for="inlineRadioVendor"><input type="radio" name="filter" id="inlineRadioVendor" value="seller" {{ $filter == 'seller' ? 'checked' : '' }}>{{ translate('the_vendors') }}</label>
                </div>
                <div class="k-field vendor-list-dropdown-section d--none">
                    <label for="vendor_list">{{ translate('Vendor') }}</label>
                    <select class="custom-select form-control" name="seller_id" id="vendor_list">
                        <option value="all">{{ translate('all_vendors') }}</option>
                        @foreach($sellers as $seller)
                            @if($seller?->shop)
                                <option value="{{ $seller->id }}" {{ $seller->id == request('seller_id') ? 'selected' : '' }}>{{ $seller?->shop?->name }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                @if (($status == 'all' || $status == 'delivered') && !request()->has('delivery_man_id'))
                    <div class="k-asks__chips" role="group" aria-label="{{ translate('order_type') }}">
                        @foreach (['pos' => ['inlineCheckboxPosOrder', 'Only_POS_Orders'], 'default_type' => ['inlineCheckboxWebsiteOrder', 'Only_Website_Orders']] as $type => [$id, $name])
                            <label><input type="checkbox" id="{{ $id }}" value="{{ $type }}" name="order_types[]" {{ in_array($type, $orderTypes) ? 'checked' : '' }}><span>{{ translate($name) }}</span></label>
                        @endforeach
                    </div>
                @endif
            </section>

            <section>
                <h3 id="k-asks-whose">{{ translate('whose_orders') }}</h3>
                <input type="hidden" id="customer_id" name="customer_id" value="{{ request('customer_id') ? request('customer_id') : 'all' }}">
                <select id="customer_id_value" class="custom-select" data-choices="customers" aria-labelledby="k-asks-whose">
                    @foreach($customers as $customer)
                        <option value="{{ $customer['id'] }}" {{ (request('customer_id', 'all') === (string) $customer['id']) ? 'selected' : '' }}>{{ $customer['text'] }}</option>
                    @endforeach
                </select>
            </section>
        </div>
        <footer class="offcanvas-footer k-asks__end">
            <a class="k-btn k-btn--ghost" href="{{ route('admin.orders.list', ['status' => request('status'), 'delivery_man_id' => request('delivery_man_id')]) }}">{{ translate('clear_all') }}</a>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('show_the_orders') }}</button>
        </footer>
    </div>
</form>
