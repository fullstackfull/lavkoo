{{-- The words of one conversation; also what the answer to a new one carries. --}}
@if (isset($chattingMessages))
    @include('web-views.partials._account-letters', ['letters' => collect($chattingMessages)->sortBy('id')->map(fn ($message) => [
        'key' => $message->id,
        'isMine' => !($message->sent_by_seller || $message->sent_by_admin || $message->sent_by_delivery_man),
        'face' => match ($userType) {
            'admin' => getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop'),
            'vendor' => getStorageImages(path: $message?->shop?->image_full_url, type: 'shop'),
            default => getStorageImages(path: $message?->deliveryMan?->image_full_url, type: 'avatar'),
        },
        'text' => $message->message,
        'files' => $message->attachment_full_url,
        'at' => $message->created_at,
    ])])
@endif
