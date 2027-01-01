<?php

namespace App\Services\Fulfillment\Decision\Rules;

use App\Enums\Fulfillment\RuleFact;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\Reason;

/** A ban that speaks of a parcel, or may speak of it because something about the parcel is not known. */
final readonly class BanOnAParcel
{
    /** @param list<RuleFact> $missing empty where the ban surely speaks of it */
    public function __construct(private OwnersRule $rule, private array $missing)
    {
    }

    public function isOnEverybody(): bool
    {
        return $this->rule->banned === [];
    }

    public function isOn(AccountOfACompany $account): bool
    {
        return $this->isOnEverybody() || in_array($account->key(), $this->rule->banned, true) || in_array($account->provider, $this->rule->banned, true);
    }

    /** A person may pass it for one parcel only where the owner named their role in this very ban. */
    public function isPassedBy(?ManualChoice $choice): bool
    {
        return $choice?->roleOfWhoChose !== null && in_array($choice->roleOfWhoChose, $this->rule->exceptedBy, true);
    }

    public function reason(): Reason
    {
        return $this->missing === []
            ? new Reason(key: 'your_ban_speaks_of_this_parcel', with: ['rule' => $this->rule->title], repairKey: 'change_the_ban_or_choose_another_company')
            : new Reason(key: 'your_ban_may_speak_of_this_parcel_and_something_is_not_known', with: ['rule' => $this->rule->title, 'facts' => self::named($this->missing)], repairKey: 'fill_in_what_is_missing');
    }

    /** @param list<RuleFact> $facts */
    public static function named(array $facts): string
    {
        return implode(', ', array_map(static fn (RuleFact $fact): string => translate($fact->labelKey()), $facts));
    }
}
