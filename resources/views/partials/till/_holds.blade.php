<x-k.dialog id="hold-orders-modal" :title="translate('held_sales')" :lead="translate('each_waits_here_until_its_customer_is_back')" size="wide">
    <div class="modal-body k-holds">
        <label class="k-holds__find">
            <x-k.icon name="search" :size="18" />
            <input type="search" class="view_all_hold_orders_search no-first-space" placeholder="{{ translate('search_by_customer_name') }}" aria-label="{{ translate('search_by_customer_name') }}">
        </label>
        <div id="hold-orders-modal-content" class="k-holds__all" aria-live="polite"></div>
    </div>
</x-k.dialog>
