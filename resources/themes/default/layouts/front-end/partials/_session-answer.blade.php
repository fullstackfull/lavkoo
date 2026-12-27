@foreach (['success', 'error'] as $kind)
    @if (is_string(session($kind)) && !collect(session('toastr::messages'))->contains('message', session($kind)))
        <script>toastr.{{ $kind }}(@json(e(session($kind))));</script>
    @endif
@endforeach
