<x-k.field :label="translate($words)" :for="$name" required>
    <select class="form-select" id="{{ $name }}" name="{{ $name }}" required>
        @foreach ($values as $value)<option value="{{ $value }}" @selected(old($name, $now) === $value)>{{ translate($words . '_' . $value) }}</option>@endforeach
    </select>
</x-k.field>
