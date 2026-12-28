{{-- The receipt of a sale at a shop's own till: the counter's one receipt (admin-views/pos/order/invoice), under the name, the mark and the street of the shop. --}}
<x-k.area name="till"/>
@include('admin-views.pos.order.invoice', ['shopOfTheSale' => $shop ?? null])
