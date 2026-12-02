{{-- Test-only stand-in for the real screen, which needs the admin shell and the installation database: the markets this employee may
     price, the destinations with the money a route into each is typed in, and the rates they are allowed to see. The real Blade is
     rendered through the real admin layout by StaffRealViewsTest instead, so neither file is left unexercised. --}}
@foreach ($sources as $source)[source:{{ $source }}]@endforeach
@foreach ($destinations as $destination)[destination:{{ $destination }}:{{ $money[$destination]['currency'] ?? 'none' }}:{{ $money[$destination]['decimals'] ?? '-' }}]@endforeach
@foreach ($rates as $rate)[rate:{{ $rate->source }}:{{ $rate->destination }}:{{ $rate->currency }}:{{ $rate->base_cost }}:{{ $rate->is_active ? 'in-use' : 'not-in-use' }}]@endforeach
@if (!$ready)[not-migrated]@endif
@if (!$charging)[not-charging]@endif
