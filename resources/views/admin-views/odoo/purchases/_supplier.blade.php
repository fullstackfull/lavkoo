{{-- Which supplier. Expects $suppliers. --}}
@php $supplierField = 'supplier-' . ($key ?? 'of'); @endphp
<x-k.field :label="translate('supplier')" :for="$supplierField" :required="$isNeeded ?? false" :error="$errors->first('supplier_id')">
    <select class="k-select" id="{{ $supplierField }}" name="supplier_id" @required($isNeeded ?? false)>
        <option value="">{{ $nothing ?? translate('choose') }}</option>
        @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $chosen ?? 0) === $supplier->id)>{{ $supplier->name }}</option>@endforeach
    </select>
</x-k.field>
