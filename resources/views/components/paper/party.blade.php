{{-- One party of an invoice as its order keeps it: the name, the street, the place, the phone. A structured copy names its region, city, district and National Address; an older one says its city and ZIP code in one line. --}}
@use('App\Services\Address\AddressSnapshot')
@use('App\Services\Address\AddressSnapshotLines')
@props(['heading', 'address'])
@php
    $isUnified = AddressSnapshot::isUnified($address);
    $city = trim(($address->city ?? '') . ' ' . ($address->zip ?? ''));
@endphp
<div class="deed-quiet">{{ $heading }}@if ($address->address_type ?? null) ({{ addressTypeName(type: $address->address_type) }})@endif</div>
<div class="deed-strong">{{ $address->contact_person_name ?? '' }}</div>
<div>{{ $address->address ?? '' }}</div>
@if ($isUnified)
    @foreach (AddressSnapshotLines::location($address) as $line)
        <div><span class="deed-quiet">{{ translate($line['label']) }}</span> {{ $line['value'] }}</div>
    @endforeach
@elseif ($city !== '')
    <div>{{ $city }}</div>
@endif
<div><span dir="ltr">{{ $address->phone ?? '' }}</span></div>
