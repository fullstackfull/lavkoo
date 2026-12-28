{{-- Where an order stands, as the list of the shop, the paper beside it and the page of the order say it. --}}
<x-k.state :status="$status">{{ translate(['processing' => 'packaging', 'failed' => 'failed_to_deliver'][$status] ?? str_replace('_', ' ', $status)) }}</x-k.state>
