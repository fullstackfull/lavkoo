{{-- Takes a shop off the list, after it was asked. Expects `seller`. --}}
<button type="button" class="k-round k-round--small delete-data" data-id="shop-away-{{ $seller->id }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }} {{ $seller->shop?->name }}"><x-k.icon name="trash" :size="16" /></button>
<form action="{{ route('admin.vendors.destroy', $seller->id) }}" method="POST" id="shop-away-{{ $seller->id }}">
    @csrf
    @method('DELETE')
</form>
