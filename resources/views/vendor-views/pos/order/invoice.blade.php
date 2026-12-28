{{-- The receipt the customer of a shop takes away: the paper of both tills, with the name and the picture of the shop at its head. --}}
@include('partials.till._receipt', ['shopOfTheSale' => $shop ?? null])
