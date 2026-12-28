{{-- The sign over the shop of a market: its name in every language that has one, and the address of its pages. It follows the fields key by key. --}}
<div class="k-shopsign">
    <i aria-hidden="true"></i>
    <b dir="auto" data-k-mirror="name" data-k-empty="{{ translate('name_of_the_market') }}">{{ $market['name'] ?? '' }}</b>
    <p>@foreach ($languages as $locale => $language)<span dir="auto" data-k-mirror="names[{{ $locale }}]" data-k-empty="">{{ $market['names'][$locale] ?? '' }}</span>@endforeach</p>
    <small dir="ltr">{{ preg_replace('#^https?://#', '', url('/')) }}/<span data-k-mirror="path" data-k-empty="…">{{ $market['path'] ?? '' }}</span></small>
</div>
