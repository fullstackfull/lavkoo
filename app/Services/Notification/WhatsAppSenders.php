<?php

namespace App\Services\Notification;

use App\Exceptions\WhatsAppNotSentException;
use App\Services\ChatwootService;
use App\Services\Fulfillment\Support\RefusalInWords;
use Throwable;

/** Whether a WhatsApp message would find an account to leave through. Only what is kept here is read: nothing is asked of the provider. */
final class WhatsAppSenders
{
    /**
     * @param list<string> $markets the markets messages speak for; none where the shop has no markets
     * @return list<array{market: ?string, why: ?string}> `why` is null for an account that can send
     */
    public function of(array $markets): array
    {
        return array_map(fn (?string $market): array => ['market' => $market, 'why' => $this->whyNot(market: $market)], $markets === [] ? [null] : $markets);
    }

    private function whyNot(?string $market): ?string
    {
        try {
            app()->makeWith(ChatwootService::class, ['storefront' => $market]);

            return null;
        } catch (WhatsAppNotSentException $refusal) {
            return RefusalInWords::of($refusal->getMessage());
        } catch (Throwable) {
            return translate('refusal_whatsapp_account_incomplete');
        }
    }
}
