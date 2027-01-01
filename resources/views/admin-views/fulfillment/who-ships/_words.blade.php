{{-- A rule in sentences. Expects $words: first the parcels it speaks of, then a sentence for each company. --}}
<p class="k-in-words">{{ $words[0] }}</p>
<ul class="k-in-words__then">@foreach (array_slice($words, 1) as $sentence)<li>{{ $sentence }}</li>@endforeach</ul>
