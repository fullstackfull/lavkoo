<?php

namespace App\Services\Odoo\Documents\Choices;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooEvent;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\WaitsForAChoice;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Engine\WorkAtHand;

/** An event whose documents still wait for somebody to decide is held, and is not counted as told. What of it can be told is told first. */
class OpenChoices
{
    /** What the page of the choices settles. */
    public const SETTLED_ON_THE_PAGE = [
        DocumentWaits::SELLER_POLICY_NOT_SET, DocumentWaits::CHOICE_NOT_MADE, DocumentWaits::ACCOUNT_NOT_SET,
        DocumentWaits::NO_ISSUER, DocumentWaits::SHIPPING_PRODUCT_NOT_SET, DocumentWaits::NO_JOURNAL, DocumentWaits::SERVICE_PRODUCT_NOT_SET, DocumentWaits::TAX_NOT_DECIDED,
        // The contact guests are written to is chosen there. Any other customer is tied elsewhere and waits again.
        DocumentWaits::CUSTOMER_NOT_TIED,
    ];

    /** What else somebody has to decide or to tie. Every other reason is over when something happens: an invoice is posted, money is captured. */
    private const SETTLED_ELSEWHERE = [
        DocumentWaits::PRODUCT_NOT_TIED, DocumentWaits::SELLER_NOT_TIED, DocumentWaits::CREATOR_NOT_TIED,
    ];

    private ?DocumentWaits $open = null;

    public function __construct(private readonly WorkAtHand $work)
    {
    }

    /** The name by which the engine is told that it was decided. */
    public static function nameOf(string $reason): string
    {
        return "documents.{$reason}";
    }

    public function note(DocumentWaits $because): void
    {
        if (in_array($because->reason, [...self::SETTLED_ON_THE_PAGE, ...self::SETTLED_ELSEWHERE], true)) {
            $this->open ??= $because;
        }
    }

    /** @throws WaitsForAChoice after the last step */
    public function holding(OdooScope $scope, OdooDomain $domain, ShopEvent $event, iterable $steps): iterable
    {
        $this->open = null;
        yield from $steps;
        if ($this->open === null) {
            return;
        }
        $choice = self::nameOf(reason: $this->open->reason);
        if (!$this->isHeldAlready(scope: $scope, domain: $domain, event: $event, choice: $choice)) {
            throw new WaitsForAChoice(choice: $choice, reason: $this->open->reason);
        }
    }

    /** The documents of an order are asked for every day. One event that waits for the choice is enough: it tells all of them once the choice is made. */
    private function isHeldAlready(OdooScope $scope, OdooDomain $domain, ShopEvent $event, string $choice): bool
    {
        return $this->work->eventId !== null && OdooEvent::query()->where('scope_id', $scope->id)->where('domain', $domain->value)
            ->where(['local_type' => $event->of->type, 'local_id' => $event->of->id, 'local_line' => $event->of->line, 'waits_for' => $choice, 'state' => OdooEvent::HELD])
            ->where('id', '<', $this->work->eventId)->exists();
    }
}
