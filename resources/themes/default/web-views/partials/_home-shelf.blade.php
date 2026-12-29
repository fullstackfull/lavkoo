{{-- One shelf of the shop's own home: its heading, the way to all of it, and the same cards every shelf of a theme draws. `rail` is a row one pushes on, else columns. --}}
@php($__shelfId = 'ml-home-' . $id)
<section class="tbs is-home">
    <div class="container">
        @include('theme-sections.partials.heading', ['s' => [], 'head' => ['title' => $title, 'subtitle' => $under ?? '', 'way' => $way ?? null, 'row' => ($rail ?? true) ? $__shelfId : null]])
        @include('theme-sections.partials.shelf', ['s' => [], 'rail' => $rail ?? true, 'id' => $__shelfId, 'products' => $products, 'quickView' => true])
    </div>
</section>
