{{-- A product, a shop or a category, found by its name. $scope says which of them. --}}
<x-k.field :label="$label" :for="$id">
    <x-k.pick :url="route('admin.marketplace.commission-rules.find', ['of' => $scope])" :says="translate('write_its_name_or_its_number')" :known="$known($scope, $value)">
        <input type="number" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" class="form-control" min="1">
    </x-k.pick>
</x-k.field>
