{{-- Why this switch does not move: no currency that is switched on is one this gateway takes. --}}
@if($gateway['is_active'] == 1)
    @php $scene = 'rings_link'; @endphp
@else
    @php $scene = 'rings_apart'; @endphp
@endif
<x-k.dialog id="gateway-modal-{{ $gateway['key_name'] }}" :scene="$scene" size="narrow" :title="translate('no_currency_of_the_shop_is_one_it_takes')" :lead="translate('turn_on_a_currency_it_takes_then_open_it')">
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('not_now') }}</button>
        <a class="k-btn k-btn--primary" href="{{ route('admin.system-setup.currency.view') }}">{{ translate('Go_to_currency_settings') }}</a>
    </div>
</x-k.dialog>
