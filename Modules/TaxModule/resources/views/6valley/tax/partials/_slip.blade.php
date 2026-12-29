{{-- What a tax does, as the till writes it: a hundred, the line of the tax, and what is paid. While it is written it follows the form. $rate, $says --}}
<div class="k-slip" @if ($follows ?? false) data-k-slip="tax_rate" @endif>
    <p><span>{{ translate('goods') }}</span><b class="k-num">100</b></p>
    <p class="is-tax"><span dir="auto" @if ($follows ?? false) data-k-mirror="name" data-k-else="{{ translate('Tax') }}" @endif>{{ $says }}</span><b class="k-num" data-k-slip-tax>{{ (float) $rate }}</b></p>
    <p class="is-sum"><span>{{ translate('what_is_paid') }}</span><b class="k-num" data-k-slip-sum>{{ 100 + (float) $rate }}</b></p>
</div>
