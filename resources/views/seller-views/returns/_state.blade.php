{{-- Where goods that come back have got to, in words. Expects $return. --}}
@use('App\Services\Marketplace\GoodsThatCameBack')
{{ translate(match ($return->status) {
    'in_transit' => 'on_the_way_back',
    'received' => 'came_and_stays_off_the_shelf',
    'restocked' => 'back_on_the_shelf',
    'rejected' => 'not_taken_back',
    default => $return->created_by_type === GoodsThatCameBack::OPENED_BY ? 'with_whoever_carried_it' : 'still_with_the_customer',
}) }}
