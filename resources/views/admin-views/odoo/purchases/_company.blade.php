{{-- Which company it is for. Expects $companies. --}}
@php $companyId = 'company-' . ($key ?? 'of'); @endphp
<x-k.field :label="translate('company')" :for="$companyId" :error="$errors->first('legal_entity_id')">
    <select class="k-select" id="{{ $companyId }}" name="legal_entity_id">
        <option value="">{{ translate('not_said') }}</option>
        @foreach ($companies as $id => $name)<option value="{{ $id }}" @selected((int) old('legal_entity_id') === $id)>{{ $name }}</option>@endforeach
    </select>
</x-k.field>
