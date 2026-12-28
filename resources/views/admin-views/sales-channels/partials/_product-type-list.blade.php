{{-- One account's list of its channel's own product types: how old it is, and the button that asks the channel again. --}}
<form method="POST" action="{{ route('admin.sales-channels.accounts.product-types', $account) }}" class="k-typesread">@csrf
    <p><b><bdi>{{ $account->name }}</bdi></b>
        @if ($list === null){{ translate('the_channels_product_types_were_never_read') }}
        @else{{ translate('the_channels_product_types_were_read_on') }} {{ dateForItsReaders(date: $list->readAt, format: 'j F Y, H:i') }} ({{ count($list->types) }})@endif</p>
    <x-k.button type="submit" size="sm" icon="refresh">{{ translate('read_the_channels_product_types') }}</x-k.button>
</form>
