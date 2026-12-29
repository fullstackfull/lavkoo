{{-- Where an order stands, as its list and the panel beside it say it. --}}
<x-k.state :status="$status">{{ translate(['processing' => 'packaging', 'failed' => 'failed_to_deliver'][$status] ?? str_replace('_', ' ', $status)) }}</x-k.state>
