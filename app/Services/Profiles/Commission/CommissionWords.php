<?php

namespace App\Services\Profiles\Commission;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileCommissionLine as Line;
use App\Models\Profile\ProfileCommissionMovement as Movement;
use App\Models\Profile\ProfileCommissionRule as Rule;
use App\Models\Profile\ProfileLedgerEntry as Entry;
use App\Models\Profile\ProfileStatement as Statement;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileNames;
use Illuminate\Support\Collection;

/** What the pages of the commission call things. */
class CommissionWords
{
    public function __construct(private readonly ProfileNames $names)
    {
    }

    public static function stage(string $stage): string
    {
        return match ($stage) {
            CommissionStage::OFF => translate('commission_is_off'),
            CommissionStage::TRIAL => translate('commission_on_trial'),
            CommissionStage::REAL => translate('commission_for_real'),
        };
    }

    /** What the shop does at this step, in one sentence. */
    public static function whatItDoes(string $stage): string
    {
        return match ($stage) {
            CommissionStage::OFF => translate('nothing_is_worked_out_and_orders_are_as_they_always_were'),
            CommissionStage::TRIAL => translate('the_shop_works_out_what_they_would_earn_and_owes_nobody_anything'),
            CommissionStage::REAL => translate('orders_from_that_moment_on_count_for_real_and_the_shop_owes_what_you_approve_it_still_pays_nobody_by_itself'),
        };
    }

    public static function state(string $state): string
    {
        return match ($state) {
            Line::WAITING => translate('line_waits_for_its_days'),
            Line::HELD => translate('line_is_held'),
            Line::READY => translate('line_can_be_approved'),
            Line::APPROVED => translate('line_is_approved'),
            Line::ON_A_STATEMENT => translate('line_is_on_a_statement'),
            Line::PAID => translate('line_is_paid'),
            Line::REVERSED => translate('line_was_taken_back'),
            Line::REFUSED => translate('line_was_refused'),
            Line::NOTHING => translate('line_earns_nothing'),
        };
    }

    /** The few states a person is told of about what they earn. */
    public static function stateForThem(string $state): string
    {
        return match ($state) {
            Line::WAITING, Line::HELD, Line::READY => translate('expected'),
            Line::APPROVED, Line::ON_A_STATEMENT => translate('line_is_approved'),
            Line::PAID => translate('line_is_paid'),
            default => translate('not_counted'),
        };
    }

    /** Why a line is held, or earns nothing. */
    public static function why(Line $line): ?string
    {
        return match ($line->held_for ?? $line->notice) {
            Line::BY_HAND => translate('somebody_here_holds_it'),
            Line::PERSON_STOPPED => translate('this_person_is_stopped'),
            Line::REFUND_OPEN => translate('the_customer_asks_to_give_it_back'),
            Line::OTHER_CURRENCY => translate('the_agreement_is_in_another_currency'),
            default => null,
        };
    }

    public static function kind(string $kind): string
    {
        return match ($kind) {
            Rule::PERCENT => translate('a_part_in_percent'),
            Rule::EACH => translate('an_amount_for_each_piece'),
            Rule::ORDER => translate('an_amount_for_an_order'),
            Rule::MIXED => translate('a_part_and_an_amount_for_the_order'),
            Rule::STEPS => translate('a_part_that_grows_with_what_they_sell'),
            Rule::NONE => translate('nothing_is_earned_by_it'),
        };
    }

    public static function base(string $base): string
    {
        return match ($base) {
            Rule::PAID_GOODS => translate('what_was_paid_for_the_goods'),
            Rule::BEFORE_COUPON => translate('the_goods_before_the_coupon'),
            Rule::WITH_TAX => translate('what_was_paid_for_the_goods_with_the_tax'),
        };
    }

    public static function scope(string $scope): string
    {
        return match ($scope) {
            'product' => translate('one_product'),
            'list' => translate('one_list_of_theirs'),
            'brand' => translate('one_brand'),
            'category' => translate('one_category'),
            'profile' => translate('everything_one_person_brings'),
            'type' => translate('everybody_of_one_type'),
            'shop' => translate('everybody_and_everything'),
        };
    }

    public static function entry(string $type): string
    {
        return match ($type) {
            Entry::COMMISSION => translate('earned_by_an_order'),
            Entry::REVERSAL => translate('taken_back_because_goods_came_back'),
            Entry::CAMPAIGN_FEE => translate('agreed_for_a_campaign'),
            Entry::BONUS => translate('something_extra'),
            Entry::CORRECTION => translate('a_correction'),
            Entry::PAID => translate('paid_outside_the_shop'),
        };
    }

    /** What a second person is asked for. */
    public static function asked(string $workflow): string
    {
        return match ($workflow) {
            CommissionRules::WORKFLOW => translate('creator_rule'),
            CommissionStatements::WORKFLOW => translate('creator_statement'),
            CommissionStatements::WORKFLOW_PAID => translate('creator_statement_paid'),
            CommissionStatements::WORKFLOW_ENTRY => translate('creator_entry'),
        };
    }

    /** What has happened to a line. */
    public static function movement(string $kind): string
    {
        return match ($kind) {
            Movement::WRITTEN => translate('commission_written'),
            Movement::REFUND => translate('commission_refund'),
            Movement::EDIT => translate('commission_edit'),
            Movement::CANCEL => translate('commission_cancel'),
            Movement::REOPEN => translate('commission_reopen'),
            Movement::APPROVE => translate('commission_approve'),
            Movement::REFUSE => translate('commission_refuse'),
            Movement::HOLD => translate('commission_hold'),
            Movement::RELEASE => translate('commission_release'),
        };
    }

    public static function statement(Statement $statement): string
    {
        return match (true) {
            $statement->waitsForTheSecondWord() => translate('paid_and_waits_for_a_second_person'),
            $statement->status === Statement::DRAFT => translate('waits_for_a_second_person'),
            $statement->status === Statement::APPROVED => translate('approved_and_not_paid'),
            $statement->status === Statement::PAID => translate('line_is_paid'),
            default => translate('cancelled_statement'),
        };
    }

    /** What somebody earns by an agreement, as one says it. */
    public static function sentence(Rule $rule): string
    {
        $money = static fn (float $amount): string => amountWithCode(amount: $amount, currencyCode: $rule->currency);
        $percent = static fn (float $part): string => (float) $part . '%';

        return match ($rule->kind) {
            Rule::PERCENT => $percent($rule->percent),
            Rule::EACH => $money($rule->fixed_amount) . ' ' . translate('for_each_piece'),
            Rule::ORDER => $money($rule->fixed_amount) . ' ' . translate('for_each_order'),
            Rule::MIXED => $percent($rule->percent) . ' + ' . $money($rule->fixed_amount) . ' ' . translate('for_each_order'),
            Rule::STEPS => sideBySide(array_map(static fn (array $step): string => $percent($step['percent']) . ' ' . translate('from_sales_of') . ' ' . $money($step['from']), $rule->steps ?? [])),
            Rule::NONE => translate('nothing_is_earned_by_it'),
        };
    }

    /**
     * What each agreement is about, in names.
     *
     * @param Collection<int, Rule> $rules
     * @return array<int, string>
     */
    public function whatFor(Collection $rules): array
    {
        $ids = static fn (string $scope): array => $rules->where('scope', $scope)->pluck('scope_id')->unique()->all();
        $goods = Product::query()->withoutGlobalScopes()->findMany($ids('product'))->keyBy('id');
        $lists = ProfileCollection::query()->with('translations')->findMany($ids('list'))->keyBy('id');
        $brands = Brand::query()->withoutGlobalScopes()->findMany($ids('brand'))->keyBy('id');
        $categories = Category::query()->withoutGlobalScopes()->findMany($ids('category'))->keyBy('id');
        $types = ProfileType::query()->findMany($ids('type'))->keyBy('id');

        return $rules->mapWithKeys(fn (Rule $rule): array => [$rule->id => (string) match ($rule->scope) {
            'product' => $goods->get($rule->scope_id)?->nameForItsReader() ?? translate('a_product_that_is_gone'),
            'list' => $lists->get($rule->scope_id)?->heading() ?? translate('a_list_that_is_gone'),
            'brand' => translate('one_brand') . ': ' . ($brands->get($rule->scope_id)?->defaultname ?? $brands->get($rule->scope_id)?->name),
            'category' => translate('one_category') . ': ' . ($categories->get($rule->scope_id)?->defaultname ?? $categories->get($rule->scope_id)?->name),
            'type' => $types->has($rule->scope_id) ? $this->names->of($types->get($rule->scope_id), 'many') : '',
            default => translate('all_products'),
        }])->all();
    }

    /**
     * @param iterable<int> $ids
     * @return array<int, string>
     */
    public static function people(iterable $ids): array
    {
        return PublicProfile::query()->with(['translations', 'shop'])->findMany(collect($ids)->filter()->unique()->values())
            ->mapWithKeys(static fn (PublicProfile $profile): array => [$profile->id => ($profile->said('name') ?: $profile->shop?->name) ?: $profile->slug])->all();
    }
}
