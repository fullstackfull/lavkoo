{{-- One collection as a pile of its photographs. Pass $collection, $names, $editable. The photographs come from the preview address, the same twelve the shop would show. --}}
@php
    use App\Services\Commerce\RuleWords;

    $rules = $collection->ruleRows();
@endphp
<li class="k-stack {{ $collection->status ? '' : 'is-off' }}">
    <button type="button" class="k-stack__pile cx-preview" data-id="{{ $collection->id }}" data-name="{{ $collection->name }}" data-url="{{ route('admin.commerce.collections.preview') }}" @disabled(!$collection->status || !$enabled) aria-label="{{ translate('lay_out_its_products') }}: {{ $collection->name }}">
        <span></span><span></span><span></span>
    </button>
    <div class="k-stack__said">
        <h3><bdi>{{ $collection->name }}</bdi> @if (!$collection->status)<x-k.badge>{{ translate('switched_off') }}</x-k.badge>@endif</h3>
        <p>
            @forelse ($rules as $rule)
                {{ $loop->first ? translate('products_whose') . ' ' : RuleWords::andThen() }}{{ RuleWords::ofTheRule(rule: $rule, names: $names) }}
            @empty
                {{ translate('every_product_on_sale') }}
            @endforelse
        </p>
        <small>{{ RuleWords::ofTheOrder(sort: $collection->sort_by) }}</small>
        @if ($editable)
            <div class="k-group__do">
                <form action="{{ route('admin.commerce.collections.update') }}" method="post">
                    @csrf
                    <input type="hidden" name="id" value="{{ $collection->id }}">
                    <input type="hidden" name="status" value="{{ $collection->status ? 0 : 1 }}">
                    <button type="submit" class="k-btn k-btn--secondary k-btn--sm">
                        @if ($collection->status){{ translate('turn_off') }}@else{{ translate('turn_on') }}@endif
                    </button>
                </form>
                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon cx-edit" aria-label="{{ translate('edit') }}: {{ $collection->name }}" data-k-tip="{{ translate('edit') }}"
                        data-collection="{{ json_encode([
                            'id' => $collection->id,
                            'name' => $collection->name,
                            'sort_by' => $collection->sort_by,
                            'rules' => $collection->ruleRows(),
                            'merchandising' => $collection->merchandising,
                        ]) }}"><x-k.icon name="edit" :size="16" /></button>
                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" aria-label="{{ translate('delete') }}: {{ $collection->name }}" data-k-tip="{{ translate('delete') }}" data-bs-toggle="modal" data-bs-target="#collection-{{ $collection->id }}-delete"><x-k.icon name="trash" :size="16" /></button>
            </div>
        @endif
    </div>
</li>
@if ($editable)
    @push('commerce-windows')
        <x-k.dialog :id="'collection-' . $collection->id . '-delete'" size="narrow" :title="asked(translate('delete_this_collection'))" :of="$collection->name" :lead="translate('a_section_filled_from_it_shows_nothing_until_you_choose_another_source_for_it')">
            <form action="{{ route('admin.commerce.collections.delete') }}" method="post">
                @csrf
                <input type="hidden" name="id" value="{{ $collection->id }}">
                <div class="modal-footer">
                    <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button type="submit" class="k-btn k-btn--danger">{{ translate('delete') }}</button>
                </div>
            </form>
        </x-k.dialog>
    @endpush
@endif
