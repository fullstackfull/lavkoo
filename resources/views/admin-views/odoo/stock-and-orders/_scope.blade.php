{{-- Which connection the page speaks of, and the names of what that company has in Odoo. --}}
<div class="k-row">
    @if ($scopes->count() > 1)
        <form method="GET" action="{{ $page }}" class="k-row">
            <label for="scope-shown">{{ translate('connection_with_odoo') }}</label>
            <select class="k-select" id="scope-shown" name="scope">@foreach ($scopes as $id => $name)<option value="{{ $id }}" @selected($id === $chosen)>{{ $name }}</option>@endforeach</select>
            <button class="k-btn k-btn--secondary" type="submit">{{ translate('show') }}</button>
        </form>
    @else
        <span>{{ translate('connection_with_odoo') }}: <b><bdi>{{ $scopes->first() }}</bdi></b></span>
    @endif
    <form method="POST" action="{{ route('admin.odoo.stock-and-orders.names', $chosen) }}">
        @csrf
        <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('read_the_names_from_odoo') }}</button>
    </form>
</div>
