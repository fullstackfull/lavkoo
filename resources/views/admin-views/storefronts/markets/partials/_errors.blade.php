@if ($errors->any())
    <x-k.word tone="danger">
        <div role="alert">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    </x-k.word>
@endif
