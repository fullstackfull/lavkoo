{{-- An address with its places left open: {id} is filled in by whoever calls it. --}}
<code class="k-address" dir="ltr">{!! preg_replace('/\{[^}]+\}/', '<i>$0</i>', e($path)) !!}</code>
