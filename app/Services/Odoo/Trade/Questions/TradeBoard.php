<?php

namespace App\Services\Odoo\Trade\Questions;

use App\Enums\Odoo\OdooDomain;
use App\Models\Category;
use App\Models\Odoo\OdooLink;
use App\Models\Odoo\TradeQuestion;
use App\Models\Odoo\TradeUnit;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Trade\Catalogue\HearsUnits;
use App\Services\Odoo\Trade\Catalogue\OdooTemplates;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\TradeDoor;
use App\Services\Staff\StaffCompanyScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What the pages of the trade show. It asks nothing of Odoo but the units, and those only when a person presses for them. */
final readonly class TradeBoard
{
    private const DOMAINS = [OdooDomain::Catalogue, OdooDomain::Prices, OdooDomain::Partners];

    private const ON_A_PAGE = 20;

    public function __construct(private Scopes $scopes, private TradeDoor $door, private NamesReferences $names, private HearsUnits $units, private StaffCompanyScope $staff)
    {
    }

    /** @return array<int, OdooScope> those where a domain of the trade was opened and the employee may work; none while the connection is off */
    public function scopes(): array
    {
        $open = [];
        foreach (self::DOMAINS as $domain) {
            foreach ($this->scopes->openFor($domain) as $scope) {
                if ($this->staff->allows($scope->legalEntityId)) {
                    $open[$scope->id] = $scope;
                }
            }
        }
        ksort($open);

        return $open;
    }

    /** @return LengthAwarePaginator<int, TradeQuestion> */
    public function waiting(OdooScope $scope, string $kind): LengthAwarePaginator
    {
        return TradeQuestion::where(['scope_id' => $scope->id, 'state' => TradeQuestion::OPEN])->when($kind !== '', static fn ($questions) => $questions->where('kind', $kind))->orderBy('id')->paginate(self::ON_A_PAGE)->withQueryString();
    }

    /** @return array<string, int> */
    public function counts(OdooScope $scope): array
    {
        $found = TradeQuestion::where(['scope_id' => $scope->id, 'state' => TradeQuestion::OPEN])->groupBy('kind')->selectRaw('kind, count(*) as many')->pluck('many', 'kind');

        return array_map(static fn (string $kind): int => (int) ($found[$kind] ?? 0), [
            TradeQuestion::KIND_TIE => TradeQuestion::KIND_TIE, TradeQuestion::KIND_CONFLICT => TradeQuestion::KIND_CONFLICT, TradeQuestion::KIND_REFUSED => TradeQuestion::KIND_REFUSED,
        ]);
    }

    /** A category stands in a question by its number in Odoo, which says nothing to a person. @param iterable<TradeQuestion> $questions @return array<string, string> number there => name here */
    public function namesOfCategories(OdooScope $scope, iterable $questions): array
    {
        $numbers = [];
        foreach ($questions as $question) {
            $seen = (array) ($question->details['fields']['category'] ?? []);
            array_push($numbers, ...array_filter([$seen['shop'] ?? null, $seen['odoo'] ?? null]));
        }
        if ($numbers === []) {
            return [];
        }
        $here = OdooLink::where(['scope_id' => $scope->id, 'local_type' => 'category', 'model' => 'product.category'])->whereIn('remote_id', $numbers)->pluck('local_id', 'remote_id');
        $names = Category::withoutGlobalScopes()->whereKey($here->values())->pluck('name', 'id');

        return $here->map(static fn (string $id): string => (string) ($names[$id] ?? ''))->filter()->all();
    }

    /** @return list<array{unit: string, remote: int|null, name: string}> */
    public function unitsOfTheShop(OdooScope $scope): array
    {
        $tied = OdooLink::where(['scope_id' => $scope->id, 'local_type' => 'unit', 'model' => HearsUnits::MODEL])->pluck('remote_id', 'local_id');
        $names = TradeUnit::where('scope_id', $scope->id)->whereIn('remote_id', $tied->values())->pluck('name', 'remote_id');

        return array_map(static fn (string $unit): array => ['unit' => $unit, 'remote' => $tied[$unit] ?? null, 'name' => (string) ($names[$tied[$unit] ?? 0] ?? '')], units());
    }

    /** @return Collection<int, string> */
    public function unitsOfOdoo(OdooScope $scope): Collection
    {
        return TradeUnit::where(['scope_id' => $scope->id, 'is_active' => true])->orderBy('name')->pluck('name', 'remote_id');
    }

    public function readTheUnits(OdooScope $scope): void
    {
        foreach ($this->door->odoo->all(scope: $scope, model: $this->units->model(), where: $this->units->where($scope), fields: $this->units->fields($scope)) as $record) {
            $this->units->take(scope: $scope, record: $record);
        }
    }

    /** How a product stands in each Odoo it may be told to. @return list<array{scope: OdooScope, reference: string, remote: int|null, agreed_at: Carbon|null, question: TradeQuestion|null}> */
    public function standingOf(int $productId, string $country): array
    {
        $standing = [];
        foreach ($this->scopes->openFor(OdooDomain::Catalogue) as $scope) {
            if (!$this->staff->allows($scope->legalEntityId) || ($scope->storefrontCountry !== '' && $country !== '' && $scope->storefrontCountry !== $country)) {
                continue;
            }
            $links = OdooLink::where(['scope_id' => $scope->id, 'local_type' => 'product', 'local_id' => (string) $productId])->get();
            $template = $links->firstWhere('model', OdooTemplates::TEMPLATE);
            $standing[] = [
                'scope' => $scope,
                'reference' => $this->names->referenceOf(scope: $scope, local: TellsCatalogue::ref($productId)),
                'remote' => $template?->remote_id,
                'agreed_at' => $links->max('agreed_at'),
                'question' => $this->questionAbout(scope: $scope, productId: $productId, links: $links),
            ];
        }

        return $standing;
    }

    /** @param Collection<int, OdooLink> $links */
    private function questionAbout(OdooScope $scope, int $productId, Collection $links): ?TradeQuestion
    {
        return TradeQuestion::where(['scope_id' => $scope->id, 'state' => TradeQuestion::OPEN])->where(static function ($of) use ($productId, $links): void {
            $of->where(['local_type' => 'product', 'local_id' => (string) $productId]);
            foreach ($links->groupBy('model') as $model => $some) {
                $of->orWhere(static fn ($there) => $there->where('model', $model)->whereIn('remote_id', $some->pluck('remote_id')));
            }
        })->orderBy('id')->first();
    }
}
