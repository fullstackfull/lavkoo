<x-k.dialog id="confirm-edit-order-modal" size="narrow" scene="bag_full" :title="translate('Edit_this_order')" :lead="translate('the_products_of_the_order_open_and_the_bill_is_counted_again_when_you_save')">
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
        <button type="button" id="confirm-edit-order" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('Edit_Products') }}</button>
    </div>
</x-k.dialog>
