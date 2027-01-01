<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooWriteRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Where the papers of a record are already. Ties, references and fences belong to one stream, so a record that is told in one and then in another, opened later or narrower,
 * would have its papers there twice.
 */
class ToldAlready
{
    /** These are kept in every stream that wants them. Everything else is a paper, of which there is one. */
    private const KEPT_IN_EVERY_STREAM = [OdooDomain::Catalogue, OdooDomain::Prices, OdooDomain::Partners, OdooDomain::Stock, OdooDomain::Taxes];

    /**
     * @param list<OdooScope> $open the streams that fit the event and take it now
     * @param list<string> $names of all events that are told
     * @return OdooScope|null the one of them that keeps the record
     * @throws OdooStoppedHere when its papers are in a stream that does not take it any more
     */
    public function keeperOf(ShopEvent $event, OdooDomain $domain, array $open, array $names): ?OdooScope
    {
        if ($open === [] || in_array($domain, self::KEPT_IN_EVERY_STREAM, true)) {
            return null;
        }
        $told = $this->streamsOf($event, $names);
        $inThisDomain = $told->where('domain', $domain->value);
        $keeper = self::among($inThisDomain, $open);
        if ($keeper === null && $this->areInTheOdooOf($inThisDomain, $open)) {
            throw new OdooStoppedHere('told_in_another_stream');
        }

        return $keeper ?? self::among($told, $open);
    }

    /** @param Collection<int, OdooEvent> $streams @param list<OdooScope> $open */
    private static function among(Collection $streams, array $open): ?OdooScope
    {
        return collect($open)->first(static fn (OdooScope $scope): bool => $streams->contains('scope_id', $scope->id));
    }

    /**
     * @param list<string> $names the names of the events that are told, for the key of the events begins with the domain and the name
     * @return Collection<int, OdooEvent> where something of the record was written, may have been, or is still to be
     */
    private function streamsOf(ShopEvent $event, array $names): Collection
    {
        $papers = array_values(array_filter(OdooDomain::cases(), static fn (OdooDomain $domain): bool => !in_array($domain, self::KEPT_IN_EVERY_STREAM, true)));
        $ofTheRecord = [static fn (Builder $query): Builder => $query->whereIn('name', $names)->where(['local_type' => $event->of->type, 'local_id' => $event->of->id])];
        if ($event->orderedBy !== '') {
            $ofTheRecord[] = static fn (Builder $query): Builder => $query->where('ordered_by', $event->orderedBy);
        }

        return collect($ofTheRecord)->flatMap(static fn (Closure $narrowed): Collection => $narrowed(OdooEvent::query()->whereIn('domain', $papers)->whereNotNull('scope_id'))
            // The day of a till is named by its day and currency alone, so that of another market or company is another record.
            ->tap(static fn (Builder $query) => self::ofTheSame($query, 'storefront_country', $event->storefrontCountry))
            ->tap(static fn (Builder $query) => self::ofTheSame($query, 'legal_entity_id', $event->legalEntityId))
            ->where(static fn (Builder $query) => $query->whereNotIn('state', [OdooEvent::TOLD, OdooEvent::LEFT_OUT])->orWhereExists(
                static fn (QueryBuilder $write) => $write->selectRaw('1')->from('odoo_writes')->whereColumn('odoo_writes.event_id', 'odoo_events.id')
                    ->whereIn('odoo_writes.state', [OdooWriteRow::DONE, OdooWriteRow::FOUND, ...OdooWriteRow::MAY_BE_THERE]),
            ))->distinct()->orderBy('scope_id')->get(['scope_id', 'domain']));
    }

    /** What one of the two does not say does not part them. */
    private static function ofTheSame(Builder $query, string $column, int|string|null $value): void
    {
        if ($value !== null) {
            $query->where(static fn (Builder $one) => $one->whereNull($column)->orWhere($column, $value));
        }
    }

    /** @param Collection<int, OdooEvent> $streams @param list<OdooScope> $open */
    private function areInTheOdooOf(Collection $streams, array $open): bool
    {
        return $streams->isNotEmpty() && OdooScopeRow::query()->whereKey($streams->pluck('scope_id'))
            ->whereIn('database_id', OdooScopeRow::query()->select('database_id')->whereKey(array_column($open, 'id')))->exists();
    }
}
