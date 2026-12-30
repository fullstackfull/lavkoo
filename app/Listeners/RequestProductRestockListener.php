<?php

namespace App\Listeners;

use App\Enums\SellerPushSubject;
use App\Events\RequestProductRestockEvent;
use App\Models\RestockProduct;
use App\Models\RestockProductCustomer;
use App\Services\Notification\PartForBrowsers;
use App\Services\Notification\SellerPhones;
use App\Traits\EmailTemplateTrait;
use App\Traits\PushNotificationTrait;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Listeners\Concerns\QueuedMailDelivery;
use App\Listeners\Concerns\RunsInTheDispatchingStorefront;

/**
 * Queued: this listener sends mail, and sending inline let an unreachable SMTP host
 * hold the whole request until the connect timed out — measured at ~60 seconds per
 * recipient on real data. The mail host comes from business_settings, and
 * EmailTemplateTrait::sendingMail() already swallows the exception, so the failure
 * was silent as well as slow.
 */
class RequestProductRestockListener implements ShouldQueue
{
    use EmailTemplateTrait, PushNotificationTrait, QueuedMailDelivery, RunsInTheDispatchingStorefront;

    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(RequestProductRestockEvent $event): void
    {
        $this->sendNotification($event);
    }

    private function sendNotification(RequestProductRestockEvent $event): void
    {
        $data = $event->data;

        if (isset($data['firebase_token'])) {
            $this->tellOnePhone(token: $data['firebase_token'], data: $data);
        }

        if (isset($data['restock_product_id'])) {
            $this->tellThePeopleOfTheShop(restockProductId: $data['restock_product_id']);
        }
    }

    /** Asked here and not where the request was made: a queue may be behind, and whoever has left the shop since hears nothing. */
    private function tellThePeopleOfTheShop(int|string $restockProductId): void
    {
        $product = RestockProduct::with('product.seller')->find($restockProductId)?->product;

        if ($product === null) {
            return;
        }

        $waiting = RestockProductCustomer::whereIn('restock_product_id', RestockProduct::where('product_id', $product->id)->select('id'))->count();
        $phones = app(SellerPhones::class);

        foreach ($phones->ofProduct(seller: $product->seller, product: $product, subject: SellerPushSubject::Restock) as $phone) {
            $phones->inTheLanguageOf(phone: $phone, send: fn () => $this->tellOnePhone(token: $phone->token, data: [
                'title' => $product->name,
                'body' => strtr(translate('this_product_is_awaited_by_:customers'), [':customers' => $waiting < 100 ? countOf(of: 'customer', count: $waiting) : '99+ ' . countedWord(of: 'customer', count: 99)]),
                'image' => getStorageImages(path: $product->thumbnail_full_url ?? '', type: 'product'),
            ]));
        }
    }

    private function tellOnePhone(string $token, array $data): void
    {
        $this->sendNotificationToHttp([
            'message' => [
                'token' => $token,
                'data' => [
                    'title' => (string)$data['title'],
                    'body' => (string)$data['body'],
                    'image' => (string)($data['image'] ?? ''),
                ],
                'notification' => [
                    'title' => (string)$data['title'],
                    'body' => (string)$data['body'],
                ]
            ] + app(PartForBrowsers::class)->opening(page: route('vendor.products.request-restock-list')),
        ]);
    }
}
