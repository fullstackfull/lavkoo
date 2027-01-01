<?php

namespace App\Services\Odoo\Documents\Choices;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\DocumentWaits;

/** What the owner chose of the questions the books leave open. Nothing is chosen for them: what is not chosen waits. */
class DocumentChoices
{
    /** Whose goods a seller's are: sold by the company, or by the seller through it. */
    public const SELLER_SALES = 'seller_sales';

    /** The same for one seller, by number. It comes before the rule for all. */
    public const SELLER_SALES_OF = 'seller_sales_of';

    public const PRINCIPAL = 'principal';

    public const AGENT = 'agent';

    public const POINTS = 'points';

    public const WHEN_USED = 'when_used';

    public const WHEN_EARNED = 'when_earned';

    public const POINT_WORTH = 'point_worth';

    /** The bonus on a top-up and the reward for a referral. */
    public const GIFTS = 'gifts';

    public const MARKETING = 'marketing';

    public const DISCOUNT = 'discount';

    public const RIDERS = 'riders';

    public const SERVICE = 'service';

    public const WAGE = 'wage';

    public const COST_OF_GOODS = 'cost_of_goods';

    public const BY_THE_STOCK = 'stock';

    public const BY_THE_COSTS = 'costs';

    public const ENTRY_JOURNAL = 'entry_journal';

    public const ACCOUNT = 'account';

    /** @var array<string, list<string>> what may be answered to each question */
    public const ANSWERS = [
        self::SELLER_SALES => [self::PRINCIPAL, self::AGENT],
        self::POINTS => [self::WHEN_USED, self::WHEN_EARNED],
        self::GIFTS => [self::MARKETING, self::DISCOUNT],
        self::RIDERS => [self::SERVICE, self::WAGE],
        self::COST_OF_GOODS => [self::BY_THE_STOCK, self::BY_THE_COSTS],
    ];

    /** The questions about a sale are asked of the policy of invoices, those about balances of the one of payments. */
    public const DOMAIN_OF = [
        self::SELLER_SALES => OdooDomain::Invoicing,
        self::COST_OF_GOODS => OdooDomain::Invoicing,
        self::POINTS => OdooDomain::Payments,
        self::GIFTS => OdooDomain::Payments,
        self::RIDERS => OdooDomain::Payments,
    ];

    public function __construct(private readonly PolicyBook $policies)
    {
    }

    public function of(OdooScope $scope, string $question): string
    {
        $answer = $this->policies->setting($scope, self::DOMAIN_OF[$question], $question);

        return in_array($answer, self::ANSWERS[$question], true) ? $answer : throw new DocumentWaits(reason: DocumentWaits::CHOICE_NOT_MADE, about: $question);
    }

    public function ofSeller(OdooScope $scope, ?int $sellerId): string
    {
        $own = $sellerId === null ? null : $this->policies->setting($scope, OdooDomain::Invoicing, self::SELLER_SALES_OF . ".{$sellerId}");
        $answer = $own ?? $this->policies->setting($scope, OdooDomain::Invoicing, self::SELLER_SALES);

        return in_array($answer, self::ANSWERS[self::SELLER_SALES], true) ? $answer : throw new DocumentWaits(reason: DocumentWaits::SELLER_POLICY_NOT_SET, about: (string) $sellerId);
    }

    /** The number of an account in Odoo. */
    public function account(OdooScope $scope, string $name): int
    {
        $account = (int) $this->policies->setting($scope, OdooDomain::Payments, self::ACCOUNT . ".{$name}");

        return $account > 0 ? $account : throw new DocumentWaits(reason: DocumentWaits::ACCOUNT_NOT_SET, about: $name);
    }

    public function worthOfAPoint(OdooScope $scope): string
    {
        $worth = $this->policies->setting($scope, OdooDomain::Payments, self::POINT_WORTH);

        return is_numeric($worth) && (float) $worth > 0 ? (string) $worth : throw new DocumentWaits(reason: DocumentWaits::CHOICE_NOT_MADE, about: self::POINT_WORTH);
    }
}
