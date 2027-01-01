@use('App\Services\Odoo\Taxes\TaxWords')
<x-k.field :label="TaxWords::say($words)" :for="$name" required>
    <select class="form-select" id="{{ $name }}" name="{{ $name }}" required>
        @foreach ($values as $value)<option value="{{ $value }}" @selected(old($name, $now) === $value)>{{ TaxWords::say($words . '_' . $value) }}</option>@endforeach
    </select>
</x-k.field>
