{{-- What the orders of one customer can be narrowed to. --}}
@php
    $states = [
        'pending' => ['orderStatusPending', 'Pending'],
        'confirmed' => ['orderStatusConfirmed', 'Confirmed'],
        'processing' => ['orderStatusPackaging', 'Packaging'],
        'out_for_delivery' => ['orderStatusOutForDelivery', 'Out_For_Delivery'],
        'delivered' => ['orderStatusDelivered', 'Delivered'],
        'canceled' => ['orderStatusCanceled', 'Canceled'],
        'returned' => ['orderStatusReturned', 'Returned'],
        'failed' => ['orderStatusFailedToDeliver', 'Failed_to_Deliver'],
    ];
@endphp
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasCustomerFilter" aria-labelledby="offcanvasCustomerFilterLabel">
    <form action="{{ route('admin.customer.view', $customer['id']) }}" method="GET" class="k-own-filter">
        @if (requestString('searchValue'))<input type="hidden" name="searchValue" value="{{ requestString('searchValue') }}">@endif
        <div class="offcanvas-header">
            <h3 id="offcanvasCustomerFilterLabel">{{ translate('Filter') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="17" /></button>
        </div>
        <div class="offcanvas-body">
            <div class="k-own-filter__part" data-k-days>
                <x-k.field :label="translate('order_date')" for="date_type">
                    <select class="k-select" name="date_type" id="date_type">
                        <option value="all" {{ empty($dateType) ? 'selected' : '' }}>{{ translate('All') }}</option>
                        <option value="today" {{ $dateType == 'today' ? 'selected' : '' }}>{{ translate('Today') }}</option>
                        <option value="this_week" {{ $dateType == 'this_week' ? 'selected' : '' }}>{{ translate('this_Week') }}</option>
                        <option value="this_month" {{ $dateType == 'this_month' ? 'selected' : '' }}>{{ translate('this_Month') }}</option>
                        <option value="this_year" {{ $dateType == 'this_year' ? 'selected' : '' }}>{{ translate('this_Year') }}</option>
                        <option value="custom_date" {{ $dateType == 'custom_date' ? 'selected' : '' }}>{{ translate('custom_Date') }}</option>
                    </select>
                </x-k.field>
                <div class="k-own-filter__days">
                    <div id="from_div"><x-k.field :label="translate('Start_Date')" for="from_date"><input type="date" name="from" value="{{ $from }}" id="from_date" class="k-input"></x-k.field></div>
                    <div id="to_div"><x-k.field :label="translate('End_Date')" for="to_date"><input type="date" name="to" value="{{ $to }}" id="to_date" class="k-input"></x-k.field></div>
                </div>
            </div>
            <fieldset class="k-own-filter__part">
                <legend>{{ translate('Order_Status') }}</legend>
                <div class="k-own-filter__ticks">
                    @foreach ($states as $status => [$id, $label])
                        <label for="{{ $id }}">
                            <input class="visually-hidden" type="checkbox" name="order_current_status[]" {{ in_array($status, $orderStatus) ? 'checked' : '' }} id="{{ $id }}" value="{{ $status }}">
                            <x-k.state :status="$status">{{ translate($label) }}</x-k.state>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </div>
        <div class="offcanvas-footer">
            <x-k.button variant="secondary" :href="route('admin.customer.view', $customer['id'])">{{ translate('Clear_Filter') }}</x-k.button>
            <x-k.button variant="primary" type="submit">{{ translate('Apply') }}</x-k.button>
        </div>
    </form>
</div>
