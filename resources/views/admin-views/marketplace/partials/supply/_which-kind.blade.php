{{-- Which kind of a product the units are, asked only where it comes in several. $kinds are their names, $id the place of the field, $known the kind that was ordered. --}}
@if (count($kinds ?? []) > 1)
    <select name="variant" @isset($id) id="{{ $id }}" @endisset class="form-control" required aria-label="{{ translate('kind_of_it') }}">
        <option value="">{{ translate('kind_of_it') }}</option>
        @foreach ($kinds as $kind)<option value="{{ $kind }}" @selected(old('variant', $known ?? null) === $kind)>{{ $kind }}</option>@endforeach
    </select>
@endif
