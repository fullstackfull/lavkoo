<?php

namespace App\Services\Odoo\Trade\Questions;

use App\Enums\Odoo\OdooDomain;
use App\Models\Category;
use App\Models\Odoo\TradeQuestion;
use App\Models\Odoo\TradeUnit;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\AlreadyTied;
use App\Services\Odoo\Engine\Trail;
use App\Services\Odoo\Trade\Catalogue\Line;
use App\Services\Odoo\Trade\Catalogue\LinesOfAProduct;
use App\Services\Odoo\Trade\Catalogue\OdooTemplates;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\Catalogue\TiesProducts;
use App\Services\Odoo\Trade\HeardAgain;
use App\Services\Odoo\Trade\RecordsTradeEvents;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;
use App\Services\Staff\StaffCountryScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Carries out what a person decides on something that waited. The answer holds for what they saw: where the question has changed since, or somebody answered first, it is refused.
 *
 * A tie writes the pair and no value. What the two sides hold is compared afterwards by the same rules as ever, and a difference comes back as a question of its own.
 */
final readonly class AnswersTradeQuestions
{
    public const APART = 'apart';

    public const CREATE = 'create';

    private const TIED = 'tie';

    private const UNIT = 'uom.uom';

    private const CATEGORY = 'product.category';

    private const PARTNER = 'res.partner';

    /** What may be made here of a record there. A category and a single variant are made in the shop by hand. */
    private const MAY_BE_MADE = [OdooTemplates::TEMPLATE, self::PARTNER];

    public function __construct(
        private TradeDoor $door,
        private OdooTemplates $templates,
        private LinesOfAProduct $lines,
        private TiesProducts $ties,
        private HeardAgain $again,
        private RecordsTradeEvents $events,
        private Trail $trail,
        private TellsCatalogue $catalogue,
        private StaffCountryScope $staff,
    ) {
    }

    /** They are not one: make a new one, or leave it where it is. @throws AnswerRefused */
    public function decide(OdooScope $scope, TradeQuestion $question, string $seen, string $answer, int $adminId): void
    {
        $isPossible = $question->kind === TradeQuestion::KIND_TIE && match ($answer) {
            self::APART => true,
            self::CREATE => $question->remote() === null || in_array($question->model, self::MAY_BE_MADE, true),
            default => false,
        };
        if (!$isPossible) {
            throw new AnswerRefused('this_answer_does_not_fit_the_question');
        }
        $this->answer(scope: $scope, question: $question, seen: $seen, adminId: $adminId, decision: ['do' => $answer]);
    }

    /** @param array<string, mixed> $sides field => `shop` or `odoo`, one for every field that was asked @throws AnswerRefused */
    public function choose(OdooScope $scope, TradeQuestion $question, string $seen, array $sides, int $adminId): void
    {
        $asked = array_keys((array) ($question->details['fields'] ?? []));
        $sides = array_intersect_key($sides, array_flip($asked));
        if ($question->kind !== TradeQuestion::KIND_CONFLICT || $asked === [] || count($sides) !== count($asked) || array_diff($sides, ['shop', 'odoo']) !== []) {
            throw new AnswerRefused('a_side_is_missing');
        }
        $this->answer(scope: $scope, question: $question, seen: $seen, adminId: $adminId, decision: ['sides' => $sides]);
    }

    /**
     * They are one and the same.
     *
     * @param int $target ours for a record of Odoo, and the article of Odoo for a product of ours
     * @param array<int, string|null> $pairs the variant there => the line here, null for none; left out while nobody was asked
     * @return array{variants: array<int, string>, lines: list<string>}|null what has still to be paired by hand, or null where it is done
     * @throws AnswerRefused
     */
    public function tie(OdooScope $scope, TradeQuestion $question, string $seen, int $target, int $adminId, array $pairs = []): ?array
    {
        if ($question->kind !== TradeQuestion::KIND_TIE) {
            throw new AnswerRefused('this_answer_does_not_fit_the_question');
        }
        $remote = $question->remote();
        if ($remote === null || $remote->model === OdooTemplates::TEMPLATE) {
            $template = $remote ?? new RemoteRef(model: OdooTemplates::TEMPLATE, id: $this->oneOfTheProposed(question: $question, target: $target));

            return $this->tieProduct(scope: $scope, question: $question, seen: $seen, product: $this->product(scope: $scope, id: $remote === null ? (int) $question->local_id : $target), template: $template, adminId: $adminId, pairs: $pairs);
        }
        if ($remote->model === OdooTemplates::VARIANT && !array_key_exists($remote->id, $pairs)) {
            return ['variants' => [$remote->id => $question->label], 'lines' => $this->freeLines(scope: $scope, product: $this->product(scope: $scope, id: (int) ($question->details['product_id'] ?? 0)))];
        }
        [$local, $after] = match ($remote->model) {
            OdooTemplates::VARIANT => [$this->lineOf(scope: $scope, question: $question, pairs: $pairs), null],
            self::CATEGORY => [new LocalRef(type: 'category', id: (string) $this->category($target)->id), 'its_category_is_not_tied'],
            self::PARTNER => [new LocalRef(type: 'supplier', id: (string) $this->supplier($target)->id), null],
            default => throw new AnswerRefused('this_answer_does_not_fit_the_question'),
        };
        $this->answer(scope: $scope, question: $question, seen: $seen, adminId: $adminId, decision: ['do' => self::TIED, 'with' => $local->id, 'line' => $local->line], tie: function () use ($scope, $local, $remote): void {
            $this->door->links->tie(scope: $scope, local: $local, remote: $remote);
        });
        if ($after !== null) {
            $this->lookAgainAt(scope: $scope, reason: $after);
        }

        return null;
    }

    /** A unit of the shop is a unit of Odoo. @throws AnswerRefused */
    public function tieUnit(OdooScope $scope, string $unit, int $remoteId, int $adminId): void
    {
        $isThere = TradeUnit::where(['scope_id' => $scope->id, 'remote_id' => $remoteId, 'is_active' => true])->exists();
        if (!$isThere || !in_array($unit, units(), true)) {
            throw new AnswerRefused('it_is_not_there');
        }
        $this->oneToOne(function () use ($scope, $unit, $remoteId, $adminId): void {
            $this->door->links->tie(scope: $scope, local: new LocalRef(type: 'unit', id: $unit), remote: new RemoteRef(model: self::UNIT, id: $remoteId));
            $this->trail->write(what: 'unit_tied', of: $unit, after: ['remote_id' => $remoteId], adminId: $adminId, scopeId: $scope->id);
        });
        $this->lookAgainAt(scope: $scope, reason: 'its_unit_is_not_tied');
    }

    /** Ties those of the given questions where one product and one article have the same codes, each by itself. @param list<int> $questionIds @return array{tied: int, left: int} */
    public function tieTheSureOnes(OdooScope $scope, array $questionIds, int $adminId): array
    {
        $count = ['tied' => 0, 'left' => 0];
        foreach ($this->sure($scope)->whereIn('id', $questionIds)->get() as $question) {
            try {
                $left = $this->tie(scope: $scope, question: $question, seen: $question->fingerprint, target: (int) $question->details['sure']['product_id'], adminId: $adminId);
                $count[$left === null ? 'tied' : 'left']++;
            } catch (AnswerRefused) {
                $count['left']++;
            }
        }

        return $count;
    }

    /** The cause was put right, here or there: what was refused is tried again, and comes back where it is refused still. @throws AnswerRefused */
    public function lookAgain(OdooScope $scope, TradeQuestion $question, string $seen, int $adminId): void
    {
        DB::transaction(function () use ($scope, $question, $seen, $adminId): void {
            $this->lock(scope: $scope, question: $question, seen: $seen)->update(['state' => TradeQuestion::CLOSED, 'decided_by' => $adminId, 'decided_at' => Date::now()]);
            $this->tryAgain(scope: $scope, question: $question);
        });
    }

    /** @return Builder<TradeQuestion> */
    public function sure(OdooScope $scope): Builder
    {
        return TradeQuestion::where(['scope_id' => $scope->id, 'kind' => TradeQuestion::KIND_TIE, 'state' => TradeQuestion::OPEN, 'reason' => 'one_here_has_its_code']);
    }

    /**
     * @param array<int, string|null> $pairs
     * @return array{variants: array<int, string>, lines: list<string>}|null
     */
    private function tieProduct(OdooScope $scope, TradeQuestion $question, string $seen, Product $product, RemoteRef $template, int $adminId, array $pairs): ?array
    {
        $lines = $this->lines->of($product) ?? throw new AnswerRefused('a_variant_cannot_be_read');
        $variants = array_values(array_filter($this->templates->variants(scope: $scope, template: $template->id), static fn (RemoteRecord $variant): bool => RemoteValue::yes(record: $variant, field: 'active')));
        if ($variants === []) {
            throw new AnswerRefused('it_has_no_variant_in_use');
        }
        $keys = array_map(static fn (Line $line): string => $line->key, $lines);
        $names = [];
        foreach ($variants as $variant) {
            $names[$variant->ref->id] = trim(RemoteValue::text(record: $variant, field: 'display_name') . ' ' . RemoteValue::text(record: $variant, field: 'default_code'));
        }
        if ($pairs === []) {
            $pairs = $this->pairsByCode(variants: $variants, lines: $lines);
        }
        if (array_diff_key($names, $pairs) !== []) {
            return ['variants' => $names, 'lines' => $keys];
        }
        $chosen = array_filter(array_intersect_key($pairs, $names), static fn (?string $line): bool => $line !== null);
        if ($chosen === [] || array_diff($chosen, $keys) !== [] || count(array_unique($chosen)) !== count($chosen)) {
            throw new AnswerRefused('two_variants_cannot_be_one');
        }
        $this->answer(
            scope: $scope, question: $question, seen: $seen, adminId: $adminId, decision: ['do' => self::TIED, 'with' => (string) $product->id, 'remote' => $template->id, 'pairs' => $chosen],
            tie: function () use ($scope, $product, $template, $variants, $chosen): void {
                $this->ties->tie(scope: $scope, productId: $product->id, template: $template, variants: $variants, lines: $chosen);
                $this->door->questions->close(scope: $scope, remote: $template, kinds: [TradeQuestion::KIND_TIE]);
                $this->door->questions->close(scope: $scope, remote: null, local: TellsCatalogue::ref($product->id), kinds: [TradeQuestion::KIND_TIE]);
                $this->events->tellAgain(domain: OdooDomain::Catalogue, of: TellsCatalogue::ref($product->id));
                $this->events->tellAgain(domain: OdooDomain::Prices, of: TellsCatalogue::ref($product->id));
            },
        );

        return null;
    }

    /** @param list<RemoteRecord> $variants @param list<Line> $lines @return array<int, string> only those that one code names */
    private function pairsByCode(array $variants, array $lines): array
    {
        if (count($variants) === 1 && count($lines) === 1) {
            return [$variants[0]->ref->id => $lines[0]->key];
        }
        $pairs = [];
        foreach ($variants as $variant) {
            $code = RemoteValue::text(record: $variant, field: 'default_code');
            $fits = array_values(array_filter($lines, static fn (Line $line): bool => $code !== null && $line->sku === $code));
            if (count($fits) === 1 && !in_array($fits[0]->key, $pairs, true)) {
                $pairs[$variant->ref->id] = $fits[0]->key;
            }
        }

        return $pairs;
    }

    private function product(OdooScope $scope, int $id): Product
    {
        $product = Product::withoutGlobalScopes()->find($id);

        return $product !== null && $this->catalogue->isTold(scope: $scope, product: $product) && $this->staff->coversEveryProduct([$id]) ? $product : throw new AnswerRefused('it_is_not_there');
    }

    /** @return list<string> */
    private function freeLines(OdooScope $scope, Product $product): array
    {
        $keys = array_map(static fn (Line $line): string => $line->key, $this->lines->of($product) ?? throw new AnswerRefused('a_variant_cannot_be_read'));

        return array_values(array_filter($keys, fn (string $key): bool => $this->door->links->remoteOf(scope: $scope, local: TellsCatalogue::ref(productId: $product->id, line: $key), model: OdooTemplates::VARIANT) === null));
    }

    private function category(int $id): Category
    {
        return Category::withoutGlobalScopes()->find($id) ?? throw new AnswerRefused('it_is_not_there');
    }

    private function supplier(int $id): Supplier
    {
        return Supplier::whereNull('seller_id')->find($id) ?? throw new AnswerRefused('it_is_not_there');
    }

    /** @param array<int, string|null> $pairs */
    private function lineOf(OdooScope $scope, TradeQuestion $question, array $pairs): LocalRef
    {
        $product = $this->product(scope: $scope, id: (int) ($question->details['product_id'] ?? 0));
        $line = $pairs[$question->remote_id] ?? null;
        $keys = array_map(static fn (Line $line): string => $line->key, $this->lines->of($product) ?? []);

        return $line !== null && in_array($line, $keys, true) ? TellsCatalogue::ref(productId: $product->id, line: $line) : throw new AnswerRefused('it_is_not_there');
    }

    private function oneOfTheProposed(TradeQuestion $question, int $target): int
    {
        return in_array($target, array_map(intval(...), array_column((array) ($question->details['remote'] ?? []), 'id')), true) ? $target : throw new AnswerRefused('it_is_not_there');
    }

    /** @param array<string, mixed> $decision @throws AnswerRefused */
    private function answer(OdooScope $scope, TradeQuestion $question, string $seen, int $adminId, array $decision, ?Closure $tie = null): void
    {
        $this->oneToOne(function () use ($scope, $question, $seen, $adminId, $decision, $tie): void {
            $this->lock(scope: $scope, question: $question, seen: $seen)
                ->update(['state' => TradeQuestion::DECIDED, 'decision' => $decision, 'decided_by' => $adminId, 'decided_at' => Date::now()]);
            if ($tie !== null) {
                $tie();
            }
            $this->trail->write(what: 'trade_answered', of: $question->model . ':' . ($question->remote_id ?: $question->local_id), after: $decision, adminId: $adminId, scopeId: $scope->id, reason: $question->reason);
            $this->tryAgain(scope: $scope, question: $question);
        });
    }

    private function lock(OdooScope $scope, TradeQuestion $question, string $seen): TradeQuestion
    {
        $now = TradeQuestion::where('scope_id', $scope->id)->lockForUpdate()->find($question->id);

        return $now !== null && $now->state === TradeQuestion::OPEN && hash_equals($now->fingerprint, $seen) ? $now : throw new AnswerRefused('it_has_changed_since');
    }

    private function oneToOne(Closure $work): void
    {
        try {
            DB::transaction($work);
        } catch (AlreadyTied) {
            throw new AnswerRefused('one_of_them_is_tied_already');
        }
    }

    private function lookAgainAt(OdooScope $scope, string $reason): void
    {
        foreach (TradeQuestion::where(['scope_id' => $scope->id, 'kind' => TradeQuestion::KIND_REFUSED, 'state' => TradeQuestion::OPEN, 'reason' => $reason])->lazyById(200) as $question) {
            $this->tryAgain(scope: $scope, question: $question);
        }
    }

    /** Both sides are looked at again: a record that did not change is otherwise not read twice, and not told twice. */
    private function tryAgain(OdooScope $scope, TradeQuestion $question): void
    {
        $domain = OdooDomain::from($question->domain);
        $remote = $question->remote();
        $of = (array) ($question->details['local'] ?? []);
        $local = $question->local() ?? (isset($of['type'], $of['id']) ? new LocalRef(type: $of['type'], id: (string) $of['id'], line: (string) ($of['line'] ?? '')) : null);
        if ($remote !== null) {
            $this->again->records(scope: $scope, domain: $domain, model: $remote->model, remoteIds: [$remote->id]);
        }
        if ($domain === OdooDomain::Prices && $local !== null) {
            $this->again->pricesOf(scope: $scope, productId: (int) $local->id, variants: $remote === null ? [] : [$remote->id]);
        }
        if ($local !== null) {
            $this->events->tellAgain(domain: $domain, of: $local);
        }
    }
}
