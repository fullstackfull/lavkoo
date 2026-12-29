{{-- The decision under the product, and what was decided about it before. A yes needs no reason; every other answer is read by the seller. --}}
@php
    $answers = ['approved' => 'check', 'needs_changes' => 'edit', 'rejected' => 'close', 'suspended' => 'pause'];
@endphp
<form class="k-verdict" action="{{ route('admin.marketplace.product-moderation.moderate') }}" method="post">
    @csrf
    <input type="hidden" id="product_id" name="product_id" value="{{ $product->id }}">
    <h2 class="k-title" id="action-name">{{ translate('what_do_you_decide') }}</h2>
    <x-k.choose for="action" look="words" class="k-verdict__answers">
        @foreach ($answers as $answer => $sign)
            <x-k.choice :value="$answer"><x-k.icon :name="$sign" :size="18" />{{ translate($answer) }}</x-k.choice>
        @endforeach
    </x-k.choose>
    <select class="form-control" id="action" name="action" required aria-labelledby="action-name">
        <option value="approved">{{ translate('approved') }}</option>
        <option value="needs_changes">{{ translate('needs_changes') }}</option>
        <option value="rejected">{{ translate('rejected') }}</option>
        <option value="suspended">{{ translate('suspended') }}</option>
    </select>
    <fieldset class="k-verdict__reasons">
        <legend>{{ translate('reasons') }} <small>{{ translate('the_seller_reads_these') }}</small></legend>
        @foreach ($reasons as $reason)
            <label><input class="visually-hidden" type="checkbox" name="reason_codes[]" value="{{ $reason }}"><span>{{ translate($reason) }}</span></label>
        @endforeach
    </fieldset>
    <x-k.field :label="translate('note_to_the_seller')" for="note">
        <textarea class="form-control" id="note" name="note" rows="2" maxlength="2000" placeholder="{{ translate('the_exact_correction_required') }}"></textarea>
    </x-k.field>
    <div class="k-verdict__end">
        <p class="k-note">{{ translate('every_decision_is_recorded_with_its_reason_and_appears_on_the_audit_log') }}</p>
        <button class="k-btn k-btn--primary">{{ translate('record_decision') }}</button>
    </div>
</form>
@if ($decisions->isNotEmpty())
    <section class="k-verdict__before">
        <h2 class="k-title">{{ translate('what_was_decided_before') }}</h2>
        <x-k.story>
            @foreach ($decisions as $decision)
                <x-k.moment :name="translate($decision->action)" :when="dateForItsReaders($decision->created_at, 'j M Y, H:i')" :state="in_array($decision->action, ['rejected', 'suspended']) ? 'bad' : null">
                    @if ($decision->reason_codes)<p class="k-verdict__said">@foreach ($decision->reason_codes as $reason)<span>{{ translate($reason) }}</span>@endforeach</p>@endif
                    @if ($decision->moderator_name)<p>{{ translate('who_decided') }}: <bdi>{{ $decision->moderator_name }}</bdi></p>@endif
                    @if ($decision->note)<p><bdi>{{ $decision->note }}</bdi></p>@endif
                </x-k.moment>
            @endforeach
        </x-k.story>
    </section>
@endif
