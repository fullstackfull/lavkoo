{{-- The pages that nobody looks after yet. Pass $pages and $id. --}}
<select class="form-select" id="{{ $id }}" name="profile_id" required>
    @foreach ($pages as $page)<option value="{{ $page->id }}" @selected((int) old('profile_id') === $page->id)>{{ $page->displayName() ?: $page->slug }}</option>@endforeach
</select>
