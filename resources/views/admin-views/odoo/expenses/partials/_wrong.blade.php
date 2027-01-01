@if ($errors->any())
    <x-k.word tone="danger"><ul>@foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul></x-k.word>
@endif
