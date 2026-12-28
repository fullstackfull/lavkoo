{{-- One thing of a pile: its face, how long it has waited, and its step. $as: 'label' on the stage, 'slip' in a pile beside it. --}}
@php
    use App\Services\SellerCenter\IssueAction;

    $step = IssueAction::resolve($issue->action_key, $issue->action_params);
    $subject = $subjects[$issue->id] ?? null;
    $orderId = $issue->entity_type === 'order' ? $issue->entity_id : ($issue->entity_type === 'refund_request' ? ($issue->action_params['order_id'] ?? null) : null);
    $isTimed = $issue->due_at !== null;
    /* What the sentence says beyond the thing itself and its hour: why the platform refused it, what is missing, what it is worth. */
    $saysMore = !in_array($issue->title, ['insight_order_late', 'insight_order_due_soon', 'insight_refund_response_overdue', 'insight_out_of_stock'], true);
    $name = $orderId ? translate('order') . ' ' . $orderId : ($subject['name'] ?? null);
@endphp
<li class="k-pile__one is-{{ $as }}" @if ($loop->index >= ($most ?? PHP_INT_MAX)) hidden data-k-later @endif>
    @if ($subject !== null)<img src="{{ getStorageImages(path: $subject['picture'], type: 'backend-product') }}" alt="" width="60" height="72" loading="lazy">@endif
    <div class="k-pile__said">
        <h3><a href="{{ route('seller.issues.show', $issue->id) }}" dir="auto">{{ $name ?? ($issue->body ?: translate($issue->title)) }}</a></h3>
        @if ($orderId && $subject)<p dir="auto">{{ $subject['name'] }}@if ($subject['more']) <span class="k-num">+{{ $subject['more'] }}</span>@endif</p>@endif
        @if ($name !== null && $saysMore && $issue->body)<p dir="auto">{{ $issue->body }}</p>@endif
        @if ($isTimed)@include('seller-views.partials._due', ['at' => $issue->due_at, 'withDay' => $as === 'label'])@else<p class="k-pile__seen">{{ translate('seen_first') }}: {{ dateForItsReaders($issue->first_detected_at, 'j M') }}</p>@endif
    </div>
    @if ($step['href'])<a class="k-btn k-btn--secondary k-btn--sm" href="{{ $step['href'] }}">{{ $step['label'] }}</a>@endif
</li>
