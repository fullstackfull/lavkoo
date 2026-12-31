<?php

namespace App\Services;

use App\Services\Notification\BroadcastMarkets;
use App\Services\Notification\WhereABroadcastLeads;
use App\Traits\FileManagerTrait;

class NotificationService
{
    use FileManagerTrait;

    /**
     * @param list<string> $markets the markets this broadcast is for; empty means every market, which is what a broadcast has always been
     */
    public function getNotificationAddData(object $request, array $markets = []):array
    {
        $image = $request['image'] ? $this->upload(dir:'notification/', format: 'webp',image:  $request->file('image')) : '';
        return [
            'title' => $request['title'],
            'description' => $request['description'],
            'image' => $image,
            'notification_count' => 1,
            ...app(BroadcastMarkets::class)->columnFor(markets: $markets),
            ...$this->pageItOpens(request: $request),
        ];
    }
    /**
     * @param list<string>|null $markets the markets to change this broadcast to, or null to leave the ones it was sent with alone
     */
    public function getNotificationUpdateData(object $request,string|null $notificationImage, ?array $markets = null):array
    {
        $image = $request['image'] ? $this->update(dir:'notification/', oldImage: $notificationImage, format: 'webp',image:  $request->file('image')) : $notificationImage;
        return [
            'title' => $request['title'],
            'description' => $request['description'],
            'image' => $image,
            ...($markets === null ? [] : app(BroadcastMarkets::class)->columnFor(markets: $markets)),
            ...$this->pageItOpens(request: $request),
        ];
    }

    /**
     * A form without the question, as an older one, changes nothing about the page.
     *
     * @return array{link?: string|null}
     */
    private function pageItOpens(object $request): array
    {
        return $request['leads_to'] === null ? [] : app(WhereABroadcastLeads::class)->columnFor(kind: $request['leads_to'], chosen: (array) $request['leads_to_one']);
    }
}
