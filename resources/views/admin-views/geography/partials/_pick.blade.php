{{-- A place of the same country, looked for by any name. Expects $id, $country and $label. Without the script the number of the place is typed. --}}
<x-k.field :label="$label" :for="$id" name="to" required :error="$errors->first('to') ?: null" :hint="translate('a_name_or_the_number_of_the_place')">
    <div class="k-world__pick" data-k-place="{{ route('admin.geography.directory.find', ['country' => $country]) }}" data-k-none="{{ translate('no_place_of_this_name') }}">
        <input class="form-control" id="{{ $id }}" name="to" value="{{ old('to') }}" required autocomplete="off" dir="auto">
    </div>
</x-k.field>
