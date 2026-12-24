{{-- One account's list of its channel's own product types: how old it is, and the button that asks the channel again. --}}
<form method="POST" action="{{ route('admin.sales-channels.accounts.product-types', $account) }}" class="d-flex flex-wrap gap-2 align-items-center mb-2">@csrf
    <span class="fs-12 fw-bold">{{ $account->name }}</span>
    @if ($list === null)
        <span class="fs-12 text-muted">{{ translate('the_channels_product_types_were_never_read') }}</span>
    @else
        <span class="fs-12 text-muted">{{ translate('the_channels_product_types_were_read_on') }} {{ $list->readAt->format('Y-m-d H:i') }} ({{ count($list->types) }})</span>
    @endif
    <button class="btn btn-outline-secondary btn-sm" type="submit">{{ translate('read_the_channels_product_types') }}</button>
</form>
