{{-- A mobile number of the country as its customer types it: the code, and a space for every digit. --}}
@php $phone = $market['phone'] ?? null; @endphp
@if ($phone)
    <div class="k-numberplate" dir="ltr"><b>+{{ $phone['country_code'] ?? '' }}</b>@for ($digit = 0; $digit < (int) ($phone['national_length'] ?? 0); $digit++)<i></i>@endfor</div>
@endif
