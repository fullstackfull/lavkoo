{{-- What a ledger of the customers can be narrowed to. Expects $address, $drawer, $dateRange, $types (value => name), $transaction_status, $customers and $person. --}}
<div class="offcanvas offcanvas-end" tabindex="-1" id="{{ $drawer }}" aria-labelledby="{{ $drawer }}Label">
    <form action="{{ route($address) }}" method="get" id="filter-form" class="k-own-filter">
        @if (requestString('searchValue'))<input type="hidden" name="searchValue" value="{{ requestString('searchValue') }}">@endif
        <div class="offcanvas-header">
            <h3 id="{{ $drawer }}Label">{{ translate('Filter') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="17" /></button>
        </div>
        <div class="offcanvas-body">
            <div class="k-own-filter__part">
                <x-k.field :label="translate('Date_Range')" for="ledger-days">
                    <input type="text" id="ledger-days" class="k-input js-daterangepicker previous-date-true placeholder-mode-true" name="date" value="{{ $dateRange }}"
                           placeholder="{{ translate('Start_Date') . ' - ' . translate('End_Date') }}" autocomplete="off">
                </x-k.field>
                <x-k.field :label="translate('transaction_type')" for="transaction_type">
                    <select name="transaction_type" id="transaction_type" class="k-select" title="{{ translate('select_transaction_type') }}">
                        <option value="">{{ translate('all') }}</option>
                        @foreach ($types as $type => $name)
                            <option value="{{ $type }}" {{ $transaction_status === $type ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('Customer')" for="ledger-customer">
                    <select name="customer_id" id="ledger-customer" class="custom-select" data-choices="customers">
                        @foreach ($customers as $choice)
                            <option value="{{ $choice['id'] }}" {{ (string) $choice['id'] === ($person ?: 'all') ? 'selected' : '' }}>{{ $choice['text'] }}</option>
                        @endforeach
                    </select>
                </x-k.field>
            </div>
        </div>
        <div class="offcanvas-footer">
            <x-k.button variant="secondary" :href="route($address)">{{ translate('reset') }}</x-k.button>
            <x-k.button variant="primary" type="submit">{{ translate('filter') }}</x-k.button>
        </div>
    </form>
</div>
