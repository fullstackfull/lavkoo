<?php

namespace App\Services\Fulfillment\Decision\Rules;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\HowItIsPaid;
use App\Enums\Fulfillment\RuleFact;
use App\Enums\Fulfillment\RuleKind;
use App\Enums\GlobalConstant;
use App\Services\Address\AddressCountry;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Facades\DB;

/** A rule as the owner reads it before saving: of which parcels it speaks, who ships them, in which order and who starts the booking. */
final readonly class RuleInWords
{
    /** Where the name of a number stands. Places have two, one for who reads Arabic; a number without a name is shown as it is. */
    private const NAMES = [
        'seller' => ['shops', 'seller_id', ['name']],
        'brand' => ['brands', 'id', ['name']],
        'category' => ['categories', 'id', ['name']],
        'product' => ['products', 'id', ['name']],
        'warehouse' => ['warehouses', 'id', ['name']],
        'governorate' => ['address_regions', 'id', ['name_ar', 'name_en']],
        'city' => ['address_cities', 'id', ['name_ar', 'name_en']],
    ];

    public function __construct(private StandingOfAccounts $standing, private TablesOfTheShop $tables)
    {
    }

    /** @return list<string> one sentence for each thing the rule says */
    public function of(OwnersRule $rule): array
    {
        $jobs = self::listed(array_map(static fn ($job): string => translate($job->labelKey()), $rule->jobs));
        $conditions = $rule->conditions === []
            ? self::say('the_rule_speaks_of_every_parcel', ['jobs' => $jobs])
            : self::say('the_rule_speaks_of_parcels_where', ['jobs' => $jobs, 'conditions' => self::listed(array_map($this->condition(...), $rule->conditions))]);

        return [$conditions, ...($rule->kind === RuleKind::Ban ? $this->ban($rule) : $this->companies($rule))];
    }

    /** What holds for returns and exchanges no rule speaks of, to be shown beside the rules. */
    public static function ofReturnsWithoutARule(): string
    {
        return translate('without_a_rule_goods_go_back_with_whoever_brought_them');
    }

    /** @return list<string> */
    private function ban(OwnersRule $rule): array
    {
        return array_values(array_filter([
            $rule->banned === [] ? translate('no_company_may_carry_them') : self::say('these_companies_may_not_carry_them', ['companies' => self::listed(array_map($this->nameOf(...), $rule->banned))]),
            $rule->exceptedBy === [] ? translate('nobody_may_pass_this_ban') : translate('roles_you_named_may_pass_this_ban_for_one_parcel'),
        ]));
    }

    /** @return list<string> */
    private function companies(OwnersRule $rule): array
    {
        $companies = $rule->companies;
        usort($companies, static fn (CompanyOfARule $one, CompanyOfARule $other): int => $one->place <=> $other->place);

        return [
            ...array_map(fn (CompanyOfARule $one): string => implode(' ', array_filter([
                self::say('place_of_a_company_in_the_rule', ['place' => $one->place, 'company' => $this->nameOf($one->account->key(), $one->service), 'booking' => translate($one->booking->labelKey())]),
                $one->preparedBy === null ? null : self::say('the_goods_are_prepared_by', ['company' => $this->nameOf($one->preparedBy->key(), $one->preparedByService)]),
                $one->mostADay === null ? null : self::say('not_more_than_so_many_a_day', ['number' => $one->mostADay]),
                translate($one->isShownToCustomer ? 'the_customer_sees_the_company' : 'the_customer_does_not_see_the_company'),
            ])), $companies),
            self::say('companies_of_a_rule_are_ranked', ['how' => translate($rule->ranks->labelKey()), 'priority' => $rule->priority]),
        ];
    }

    private function condition(Condition $condition): string
    {
        $fact = translate($condition->fact->labelKey());
        if ($condition->fact->isAFigure()) {
            $figure = fn (?float $value): string => $value === null ? '' : self::figure($condition, $value);

            return match (true) {
                $condition->min === null => self::say('the_fact_is_at_most', ['fact' => $fact, 'max' => $figure($condition->max)]),
                $condition->max === null => self::say('the_fact_is_at_least', ['fact' => $fact, 'min' => $figure($condition->min)]),
                default => self::say('the_fact_lies_between', ['fact' => $fact, 'min' => $figure($condition->min), 'max' => $figure($condition->max)]),
            };
        }
        $in = self::listed($this->names($condition->fact, $condition->in));
        $notIn = self::listed($this->names($condition->fact, $condition->notIn));

        return match (true) {
            $notIn === '' => self::say('the_fact_is_one_of', ['fact' => $fact, 'choices' => $in]),
            $in === '' => self::say('the_fact_is_none_of', ['fact' => $fact, 'exceptions' => $notIn]),
            default => self::say('the_fact_is_one_of_except', ['fact' => $fact, 'choices' => $in, 'exceptions' => $notIn]),
        };
    }

    /** @param list<string> $values @return list<string> */
    private function names(RuleFact $fact, array $values): array
    {
        $known = [];
        if (isset(self::NAMES[$fact->value])) {
            [$table, $key, $columns] = self::NAMES[$fact->value];
            if ($this->tables->has($table)) {
                // The name in the reader's own writing where both are kept.
                $column = $columns[isset($columns[1]) && !LanguageOfAFolder::isArabic(app()->getLocale()) ? 1 : 0];
                $known = DB::table($table)->whereIn($key, $values)->pluck($column, $key)->all();
            }
        }

        return array_map(fn (string $value): string => (string) ($known[$value] ?? match ($fact) {
            RuleFact::HeldBy => $value === ConditionsOfARule::OF_THE_SHOP ? translate('a_place_of_the_shop') : $this->nameOf($value),
            RuleFact::IsAbroad, RuleFact::IsMixed => translate($value === '1' ? 'yes' : 'no'),
            RuleFact::Payment => translate(HowItIsPaid::tryFrom($value)?->labelKey() ?? $value),
            RuleFact::Weekday => dateForItsReaders(date: now()->isoWeekday((int) $value), format: 'l'),
            RuleFact::Market, RuleFact::FromCountry, RuleFact::ToCountry, RuleFact::SuppliedFrom => AddressCountry::readable(array_column(GlobalConstant::COUNTRIES, 'name', 'code')[$value] ?? $value),
            default => $value,
        }), $values);
    }

    private function nameOf(string $key, ?string $service = null): string
    {
        $account = AccountOfACompany::ofKey($key);
        if ($account === null) {
            return translate(config("fulfillment.providers.{$key}.label") ?? $key);
        }
        $standing = $this->standing->of($account);
        $label = $standing->describes?->service($service)?->labelKey;

        return $standing->name() . ($standing->row?->environment === CarrierEnvironment::Test ? translate('list_comma') . translate('trial_account') : '') . ($label === null ? '' : translate('list_comma') . translate($label));
    }

    private static function figure(Condition $condition, float $value): string
    {
        return match ($condition->fact) {
            RuleFact::TimeOfDay => sprintf('%02d:%02d', intdiv((int) $value, 60), (int) $value % 60),
            RuleFact::Weight => self::say('so_many_grams', ['number' => (int) $value]),
            RuleFact::LongestSide => self::say('so_many_millimetres', ['number' => (int) $value]),
            default => trim(round($value, 3) . ' ' . $condition->currency),
        };
    }

    /** @param list<string> $words */
    private static function listed(array $words): string
    {
        return implode(translate('list_comma'), $words);
    }

    /** @param array<string, string|int|float> $with */
    private static function say(string $key, array $with): string
    {
        return strtr(translate($key), array_combine(array_map(static fn (string $name): string => ':' . $name, array_keys($with)), array_map(strval(...), $with)));
    }
}
