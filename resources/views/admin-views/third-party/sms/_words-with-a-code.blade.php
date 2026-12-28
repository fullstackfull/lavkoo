{{-- The words of the message with the place of the code drawn as four letters nobody can read. --}}
@foreach (explode('#OTP#', $words) as $place => $part)@if ($place > 0)<span class="k-code" role="img" aria-label="{{ translate('code') }}"><i></i><i></i><i></i><i></i></span>@endif{{ $part }}@endforeach
