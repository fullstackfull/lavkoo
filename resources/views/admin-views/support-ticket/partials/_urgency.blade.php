{{-- How urgent a ticket is: four strokes, as many lit as it presses, and the word beside them. Expects `priority`. --}}
@php
    $level = ['low' => 1, 'medium' => 2, 'high' => 3, 'urgent' => 4][strtolower((string) $priority)] ?? 0;
@endphp
<span class="k-urgency" data-k-level="{{ $level }}"><i aria-hidden="true"></i><span>{{ $level ? match ($level) { 1 => translate('low'), 2 => translate('medium'), 3 => translate('high'), 4 => translate('urgent') } : $priority }}</span></span>
