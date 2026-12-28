{{-- Which of the five states a campaign is in. Pass $campaign and $stands. --}}
<x-k.badge :tone="['live' => 'success', 'coming' => 'info', 'paused' => 'warning', 'draft' => 'neutral', 'over' => 'neutral'][$stands]">{{ match ($stands) {
    'live' => translate('running_now'),
    'coming' => translate('upcoming'),
    'paused' => translate('paused'),
    'draft' => translate('draft'),
    'over' => $campaign->status === 'cancelled' ? translate('cancelled') : translate('ended'),
} }}</x-k.badge>
