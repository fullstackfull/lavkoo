{{-- What the last press led to. --}}
@if (session('success'))<x-k.word tone="good">{{ session('success') }}</x-k.word>@endif
@if (session('error'))<x-k.word tone="danger">{{ session('error') }}</x-k.word>@endif
@if ($errors->any())
    <x-k.word tone="danger">
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </x-k.word>
@endif
