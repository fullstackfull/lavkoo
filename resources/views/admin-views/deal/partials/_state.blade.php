{{-- Where the days of a deal stand, in one word. Pass $state. --}}
<x-k.badge :tone="['running' => 'success', 'resting' => 'neutral', 'coming' => 'info', 'over' => 'danger'][$state]">{{ ['running' => translate('running_now'), 'resting' => translate('switched_off'), 'coming' => translate('upcoming'), 'over' => translate('expired')][$state] }}</x-k.badge>
