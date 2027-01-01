<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\WaitsForAChoice;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\DocumentWaits;

/**
 * What was decided about the sales of one scope, in the settings of its policy. What a scope does not say follows the owner's rule for all shops: every sale is told, those of sellers, tills and marketplaces too; it is confirmed in Odoo as soon as it is
 * placed, and changed or cancelled there when it is here. Whether sales are told at all is a switch of its own.
 */
class SalePolicy
{
    /** When a sale told to Odoo is confirmed there, which reserves the goods. */
    public const CONFIRM_WHEN = 'confirm_when';

    public const NEVER = 'never';

    public const PLACED = 'placed';

    public const PAID = 'paid';

    /** What happens to a confirmed sale that is changed here: `aside`, or `again`, which cancels it there, writes it anew and confirms it. */
    public const CHANGE_CONFIRMED = 'change_confirmed';

    public const AGAIN = 'again';

    /** What happens to a confirmed sale that is cancelled here: `aside`, or `cancel`. */
    public const CANCEL_CONFIRMED = 'cancel_confirmed';

    public const CANCEL = 'cancel';

    public const ASIDE = 'aside';

    /** Which sales beside the shop's own are told: `tells.seller`, `tells.till`, `tells.marketplace`. */
    public const TELLS = 'tells';

    /** What a sale says whose tax the shop did not record: `hold`, `none`, or the number of a tax in Odoo. */
    public const UNRECORDED_TAX = 'unrecorded_tax';

    public const HOLD = 'hold';

    public const NO_TAX = 'none';

    public const GUEST = 'guest_partner_id';

    public const MARKETPLACE_CUSTOMER = 'channel_partner_id';

    public const DISCOUNT_PRODUCT = 'discount_product_id';

    public const SHIPPING_PRODUCT = 'shipping_product_id';

    public const PRICE_LIST = 'pricelist_id';

    public const WAREHOUSE = 'warehouse_id';

    public const TEAM = 'team_id';

    /** How far the total of Odoo may be from what the customer pays, for its rounding of taxes; nothing while it is not said. */
    public const DIFFERENCE = 'total_may_differ';

    public const UNLESS_SAID = [
        self::TELLS . '.' . SaleOfTheShop::OF_A_SELLER => true,
        self::TELLS . '.' . SaleOfTheShop::OF_A_TILL => true,
        self::TELLS . '.' . SaleOfTheShop::OF_A_MARKETPLACE => true,
        self::CONFIRM_WHEN => self::PLACED,
        self::CHANGE_CONFIRMED => self::AGAIN,
        self::CANCEL_CONFIRMED => self::CANCEL,
        self::UNRECORDED_TAX => self::HOLD,
    ];

    public function __construct(private readonly PolicyBook $policies, private readonly DocumentChoices $choices)
    {
    }

    /**
     * Whether a seller sells this through us. Then it is the seller's sale and no sales order of our company; the documents write its receipt.
     *
     * @throws WaitsForAChoice while nobody has said whose sale a seller's is
     */
    public function isSoldForASeller(OdooScope $scope, SaleOfTheShop $sale): bool
    {
        try {
            return $sale->sellerId !== null && $this->choices->ofSeller(scope: $scope, sellerId: $sale->sellerId) === DocumentChoices::AGENT;
        } catch (DocumentWaits $because) {
            throw new WaitsForAChoice(choice: OpenChoices::nameOf(reason: $because->reason), reason: $because->reason);
        }
    }

    public function tells(OdooScope $scope, SaleOfTheShop $sale): bool
    {
        return $sale->kind === SaleOfTheShop::OF_THE_SHOP || $this->setting($scope, self::TELLS . '.' . $sale->kind) === true;
    }

    /** A sale from before the first day is told by nobody, whatever moves it now. */
    public function began(OdooScope $scope, SaleOfTheShop $sale): bool
    {
        $startsOn = $this->policies->startsOn($scope, OdooDomain::Sales);

        return $startsOn !== null && $sale->placedAt !== null && substr($sale->placedAt, 0, 10) >= $startsOn;
    }

    public function confirms(OdooScope $scope, SaleOfTheShop $sale): bool
    {
        return match ($this->setting($scope, self::CONFIRM_WHEN)) {
            self::PLACED => true,
            self::PAID => $sale->isPaid,
            default => false,
        };
    }

    public function is(OdooScope $scope, string $name, string $choice): bool
    {
        return $this->setting($scope, $name) === $choice;
    }

    public function number(OdooScope $scope, string $name): ?int
    {
        $number = $this->setting($scope, $name);

        return is_numeric($number) && (int) $number > 0 ? (int) $number : null;
    }

    public function setting(OdooScope $scope, string $name): mixed
    {
        return $this->policies->setting($scope, OdooDomain::Sales, $name) ?? self::UNLESS_SAID[$name] ?? null;
    }
}
