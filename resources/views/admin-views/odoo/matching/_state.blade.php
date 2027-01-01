@php($value = is_string($state) ? $state : $state->value)
<x-k.badge :tone="['matched' => 'success', 'matched_within_rounding' => 'success', 'awaiting_transfer' => 'info', 'partial' => 'warning', 'no_evidence' => 'neutral', 'not_applicable' => 'neutral'][$value] ?? 'danger'">{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'state', code: $value) }}</x-k.badge>
