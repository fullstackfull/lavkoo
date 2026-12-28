{{-- What a section of a campaign looks like in its place: its picture, or its drawing where it hangs none. Pass $section. --}}
@php
    use App\Services\Commerce\CampaignCalendar;

    $picture = CampaignCalendar::pictureOf(section: $section);
    $drawing = ['hero_banner' => 'hero', 'promotional_banner' => 'split', 'banner_strip' => 'strip', 'product_slider' => 'rail', 'flash_deal' => 'flash', 'spacer' => 'spacer'][$section['type'] ?? ''] ?? 'block';
@endphp
@if ($picture)<img src="{{ $picture }}" alt="" loading="lazy" decoding="async">@else<x-k.shape :of="$drawing" />@endif
