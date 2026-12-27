@foreach (['success' => 'success', 'error' => 'danger'] as $kind => $tone)
    @if (session($kind))
        <div class="alert alert-{{ $tone }} fs-12" role="alert">{{ session($kind) }}</div>
    @endif
@endforeach
