{{-- How many products stand in a row: two ways for a wide screen and two for a phone, of which each shows its own. The browser remembers it. --}}
<div class="lk-rows" role="group" aria-label="{{ translate('products_in_a_row') }}" data-lk-rows>
    @foreach (['narrow' => [1, 2], 'wide' => [3, 4]] as $__screenSize => $__ways)
        @foreach ($__ways as $__inARow)
            <button type="button" class="lk-rows__way is-{{ $__screenSize }}" data-lk-row="{{ $__screenSize }}" value="{{ $__inARow }}" aria-pressed="false" aria-label="{{ translate('products_in_a_row') }}: {{ $__inARow }}">
                @for ($__bar = 0; $__bar < $__inARow; $__bar++)<i aria-hidden="true"></i>@endfor
            </button>
        @endforeach
    @endforeach
</div>
<script>
    ["narrow", "wide"].forEach((screen) => {
        try { const kept = localStorage.getItem("lk-row-" + screen); if (/^[1-4]$/.test(kept)) document.body.setAttribute("data-lk-row-" + screen, kept); } catch { /* the browser keeps nothing */ }
    });
</script>
