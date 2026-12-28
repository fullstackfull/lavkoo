<x-k.dialog id="clearCartModal" :title="translate('empty_this_receipt')" :lead="translate('every_product_leaves_the_receipt_and_nothing_is_sold')" scene="bag_empty" size="narrow">
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal" data-dismiss="modal">{{ translate('keep_it') }}</button>
        <button type="button" class="k-btn k-btn--danger" data-k-empties>{{ translate('yes_clear') }}</button>
    </div>
</x-k.dialog>
