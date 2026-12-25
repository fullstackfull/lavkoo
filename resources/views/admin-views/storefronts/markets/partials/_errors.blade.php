@if ($errors->any())
    <div class="alert alert-danger fs-12" role="alert">
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif
