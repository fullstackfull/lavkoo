{{-- The picture of a lower category, or the first letter of its name: a row of the same grey placeholder reads as a fault rather than as "this one has none". --}}
@php $picture = category_icon_url($category); @endphp
<span class="k-twig__leaf">@if ($picture)<img src="{{ $picture }}" alt="" loading="lazy">@else{{ mb_substr(trim((string) $category['defaultname']), 0, 1) }}@endif</span>
