@use('App\Models\GroupMessage')
@use('App\Services\SellerCenter\Moment')
@switch($message->status)
    @case(GroupMessage::DRAFT)<x-k.badge>{{ translate('not_sent_yet') }}</x-k.badge>@break
    @case(GroupMessage::SCHEDULED)<x-k.badge tone="info">{{ translate('it_leaves_at') }} {{ Moment::stamp($message->leaves_at) }}</x-k.badge>@break
    @case(GroupMessage::LEAVING)<x-k.badge tone="accent">{{ translate('it_is_leaving') }}</x-k.badge>@break
    @case(GroupMessage::STOPPED)<x-k.badge tone="warning">{{ translate('stopped') }}</x-k.badge>@break
    @default<x-k.badge tone="success">{{ translate('it_left_at') }} {{ Moment::stamp($message->leaves_at) }}</x-k.badge>
@endswitch
