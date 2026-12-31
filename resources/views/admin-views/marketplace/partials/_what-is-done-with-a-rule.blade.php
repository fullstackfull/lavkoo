{{-- Switching a rule on or off, and deleting it: each with the proof it asks for. --}}
<div class="k-rung__tools">
    <form action="{{ route('admin.marketplace.commission-rules.toggle', $rule->id) }}" method="post">
        @csrf
        <input type="hidden" name="is_active" value="{{ $rule->is_active ? 0 : 1 }}">
        <x-k.step-up :id="'rule-switch-' . $rule->id" action="commission_rate" />
        <button class="k-btn k-btn--secondary k-btn--sm">{{ $rule->is_active ? translate('disable') : translate('enable') }}</button>
    </form>
    <form action="{{ route('admin.marketplace.commission-rules.destroy', $rule->id) }}" method="post">
        @csrf @method('DELETE')
        <x-k.step-up :id="'rule-delete-' . $rule->id" action="commission_rate" />
        <button class="k-btn k-btn--ghost k-btn--sm" data-k-sure="{{ translate('press_again_to_delete') }}" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
    </form>
</div>
