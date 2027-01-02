<?php

namespace App\Services\Fulfillment\Centre;

/**
 * What somebody may do with the shipping companies, each given to a role by name and held by nobody until then. To look at the pages takes the module they
 * have always stood behind, `3rd_party_setup`; none of these brings another with it, so whoever writes a rule does not thereby put it into force.
 */
enum LogisticsRight: string
{
    case Accounts = 'logistics_accounts';
    case Secrets = 'logistics_secrets';
    case WritePolicy = 'logistics_policy_write';
    case ApprovePolicy = 'logistics_policy_approve';
    case Book = 'logistics_book';
    case Cancel = 'logistics_cancel';
    case Return = 'logistics_return';
    case Cash = 'logistics_cash';

    public function labelKey(): string
    {
        return match ($this) {
            self::Accounts => 'may_manage_accounts_of_shipping_companies',
            self::Secrets => 'may_see_which_shipping_keys_are_stored_and_write_new_ones',
            self::WritePolicy => 'may_write_rules_of_who_ships_for_whom',
            self::ApprovePolicy => 'may_put_shipping_rules_into_force',
            self::Book => 'may_book_a_parcel_with_a_shipping_company',
            self::Cancel => 'may_cancel_a_booked_parcel',
            self::Return => 'may_ask_for_goods_to_come_back',
            self::Cash => 'may_settle_the_cash_of_shipping_companies',
        };
    }

    /** @return array<string, string> the keys a role may hold, each with the word it is called by */
    public static function all(): array
    {
        return array_column(array_map(static fn (self $right): array => [$right->value, $right->labelKey()], self::cases()), 1, 0);
    }
}
