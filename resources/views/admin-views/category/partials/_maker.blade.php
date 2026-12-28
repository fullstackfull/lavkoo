{{-- A new category of this height, made at the head of its list. Pass $height, $action and what the fields and the stage ask for. --}}
<x-k.maker :open="$open ?? $errors->any()">
    <x-k.bench>
        <form action="{{ $action }}" method="POST" enctype="multipart/form-data" class="k-pane k-sheet form-advance-validation form-advance-file-validation non-ajax-form-validate" data-k-asks-first>
            @csrf
            @include('admin-views.category.partials._fields', ['category' => null])
            <x-k.save :making="true">
                <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary px-4">{{ translate(['Add_Category', 'Add_Sub_Category', 'Add_Sub_Sub_Category'][$height]) }}</button>
            </x-k.save>
        </form>
        <x-slot:side>@include('admin-views.category.partials._stage', ['category' => null])</x-slot:side>
    </x-k.bench>
</x-k.maker>
