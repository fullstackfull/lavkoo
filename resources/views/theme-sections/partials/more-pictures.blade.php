{{-- The further pictures of a product, inside the frame of the first. They have an address and no source: a picture is fetched when a finger or a pointer first comes to it. --}}
@foreach ($further as $picture)<img alt="" data-lk-src="{{ $picture }}" width="300" height="300" decoding="async">@endforeach
