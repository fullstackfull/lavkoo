{{-- What a choice of a report offers: $options by their value, and the one that is $chosen. --}}
@foreach ($options as $value => $words)
    <option value="{{ $value }}" @selected((string) $value === (string) $chosen)>{{ $words }}</option>
@endforeach
