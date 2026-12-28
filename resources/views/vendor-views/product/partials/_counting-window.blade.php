{{-- The window at the side in which the kinds of one product are counted; what it holds is fetched when it is opened. Expects `id`. --}}
<x-k.dialog :id="$id" class="k-dialog--side update-stock-modal" :title="translate('update_quantity')">
    <form action="{{ route('vendor.products.update-quantity') }}" method="post" class="k-counting">
        @csrf
        <div class="rest-part-content"></div>
        <footer>
            <button type="button" class="k-btn k-btn--secondary" data-dismiss="modal">{{ translate('close') }}</button>
            <button class="k-btn k-btn--primary" type="submit">{{ translate('update') }}</button>
        </footer>
    </form>
</x-k.dialog>
