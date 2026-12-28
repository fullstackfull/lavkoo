<x-k.dialog id="holdOrderModal" :title="translate('hold_this_sale')" :lead="translate('the_receipt_waits_on_the_rail_and_a_new_one_begins')" scene="hourglass" size="narrow">
    <form action="{{ route('admin.pos.new-cart-id') }}" method="GET" class="modal-footer">
        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('yes_hold') }}</button>
    </form>
</x-k.dialog>
