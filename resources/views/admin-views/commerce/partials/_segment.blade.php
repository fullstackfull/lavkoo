{{-- One group of customers: who they are as a sentence, and how many now. Pass $segment. --}}
@php
    use App\Services\Commerce\CommerceWords;
    use App\Services\Commerce\RuleWords;

    $people = $sizes['of'][$segment->id] ?? null;
@endphp
<li class="k-group {{ $segment->status ? '' : 'is-off' }}" id="segment-{{ $segment->id }}">
    @if ($sizes)
        <span class="k-group__size {{ $people ? '' : 'is-empty' }}" style="--k-at:{{ $sizes['all'] ? round(sqrt($people / $sizes['all']) * 100, 1) : 0 }}" aria-hidden="true"><i></i></span>
    @endif
    <div class="k-group__said">
        <h3><bdi>{{ $segment->name }}</bdi> @if (!$segment->status)<x-k.badge>{{ translate('switched_off') }}</x-k.badge>@endif</h3>
        <p>
            @forelse ($segment->ruleRows() as $rule)
                {{ $loop->first ? translate('customers_whose') . ' ' : RuleWords::andThen() }}{{ RuleWords::within(RuleWords::ofTheCustomer(field: $rule['field'] ?? '')) }} {{ RuleWords::within(CommerceWords::of(word: $rule['operator'] ?? '')) }} <b class="k-num">{{ RuleWords::valueOf(rule: $rule) }}</b>
            @empty
                {{ translate('it_has_no_condition_yet_so_nobody_is_in_it') }}
            @endforelse
        </p>
    </div>
    @if ($sizes)
        <p class="k-group__people"><b class="k-num">{{ number_format($people) }}</b><span>{{ countedWord(of: 'customer', count: $people) }}</span></p>
    @endif
    @if ($editable)
        <div class="k-group__do">
            <form action="{{ route('admin.commerce.segments.update') }}" method="post">
                @csrf
                <input type="hidden" name="id" value="{{ $segment->id }}">
                <input type="hidden" name="status" value="{{ $segment->status ? 0 : 1 }}">
                <button type="submit" class="k-btn k-btn--secondary k-btn--sm">
                    @if ($segment->status){{ translate('turn_off') }}@else{{ translate('turn_on') }}@endif
                </button>
            </form>
            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon sg-edit" aria-label="{{ translate('edit') }}: {{ $segment->name }}" data-k-tip="{{ translate('edit') }}"
                    data-segment="{{ json_encode([
                        'id' => $segment->id,
                        'name' => $segment->name,
                        'rules' => $segment->ruleRows(),
                    ]) }}"><x-k.icon name="edit" :size="16" /></button>
            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" aria-label="{{ translate('delete') }}: {{ $segment->name }}" data-k-tip="{{ translate('delete') }}" data-bs-toggle="modal" data-bs-target="#segment-{{ $segment->id }}-delete"><x-k.icon name="trash" :size="16" /></button>
        </div>
    @endif
</li>
@if ($editable)
    @push('commerce-windows')
        <x-k.dialog :id="'segment-' . $segment->id . '-delete'" size="narrow" :title="asked(translate('delete_this_segment'))" :of="$segment->name" :lead="translate('what_is_shown_to_this_group_alone_will_be_shown_to_nobody')">
            <form action="{{ route('admin.commerce.segments.delete') }}" method="post">
                @csrf
                <input type="hidden" name="id" value="{{ $segment->id }}">
                <div class="modal-footer">
                    <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button type="submit" class="k-btn k-btn--danger">{{ translate('delete') }}</button>
                </div>
            </form>
        </x-k.dialog>
    @endpush
@endif
