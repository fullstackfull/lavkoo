{{-- A day to choose. Expects $name and $label; $value and $isNeeded where there are any. --}}
@php $dayId = 'day-' . ($key ?? $name); @endphp
<x-k.field :label="$label" :for="$dayId" :required="$isNeeded ?? false" :error="$errors->first($name)">
    <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => $label])<input type="date" id="{{ $dayId }}" name="{{ $name }}" value="{{ old($name, $value ?? '') }}" @required($isNeeded ?? false)></label>
</x-k.field>
