@php
    $keys = [
        translate('the_goods') => ['Q' => translate('to_the_search')],
        translate('the_customer') => ['A' => translate('add_new_customer'), 'N' => translate('save_the_new_customer')],
        translate('the_receipt') => ['D' => translate('coupon_discount'), 'E' => translate('extra_Discount'), 'C X' => translate('empty_this_receipt'), 'R' => translate('new_sale')],
        translate('the_end_of_the_sale') => ['O' => translate('complete_the_sale'), 'S' => translate('yes_to_the_question'), 'Z' => translate('no_to_the_question'), 'P' => translate('print_the_receipt'), 'B' => translate('put_the_receipt_away')],
        translate('this_help') => ['K' => translate('open_this_help')],
    ];
@endphp
<x-k.dialog id="short-cut-keys" size="wide" :title="translate('short_cut_keys')" :lead="translate('hold_alt_and_press_the_letter')">
    <div class="modal-body k-keys">
        @foreach ($keys as $of => $letters)
            <section>
                <h3>{{ $of }}</h3>
                <dl>@foreach ($letters as $letter => $does)<div><dt dir="ltr"><kbd>Alt</kbd>@foreach (explode(' ', $letter) as $one)@if (!$loop->first) / @endif<kbd>{{ $one }}</kbd>@endforeach</dt><dd>{{ $does }}</dd></div>@endforeach</dl>
            </section>
        @endforeach
    </div>
</x-k.dialog>
