{{-- Five stars, as many of them lit as were given. Expects `rating`. --}}
<span class="k-stars" style="--k-part:{{ round(min(5, max(0, (float) $rating)) * 20) }}%" role="img" aria-label="{{ round((float) $rating, 1) }} / 5"></span>
