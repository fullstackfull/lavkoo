<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Models\ChannelStatement;
use App\Models\Odoo\OdooLink;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\SourceKind;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ProposesTies;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\TieProposal;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;

/**
 * Statements whose bill of fees was written in Odoo by hand, before this part was there or beside it. Once one is tied no second bill is written for it.
 * The number of the statement alone is a proposal; with the chosen partner and the same currency it is certain.
 */
final class StatementTies implements ProposesTies
{
    public function __construct(private readonly Container $container, private readonly ChannelMoney $switches)
    {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Settlements;
    }

    public function type(): string
    {
        return 'channel_settlement';
    }

    public function model(): string
    {
        return DraftBillOfFees::MODEL;
    }

    public function untied(OdooScope $scope, string $search, int $limit): array
    {
        if (!$this->switches->keepsStatements()) {
            return [];
        }
        $statements = $this->of($scope)->with('source')->whereNotIn('id', $this->tied($scope)->pluck('local_id'))
            ->when($search !== '', static fn (Builder $query) => $query->where('number', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->orderByDesc('id')->limit($limit)->get();
        if ($statements->isEmpty()) {
            return [];
        }

        $taken = array_flip($this->tied($scope)->pluck('remote_id')->all());
        $bills = [];
        foreach ($this->container->make(ReadsOdoo::class)->all(
            scope: $scope,
            model: $this->model(),
            where: [['company_id', '=', $scope->companyId], ['ref', 'in', $statements->pluck('number')->unique()->values()->all()], ['move_type', 'in', ['in_invoice', 'in_refund']], ['state', '!=', 'cancel']],
            fields: ['ref', 'name', 'partner_id', 'currency_id'],
        ) as $bill) {
            if (!isset($taken[$bill->ref->id])) {
                $bills[(string) $bill->values['ref']][] = $bill;
            }
        }
        $partners = (array) $this->container->make(PolicyBook::class)->setting(scope: $scope, domain: OdooDomain::Settlements, name: 'partners');

        $proposals = $statements->map(fn (ChannelStatement $statement): TieProposal => $this->proposalFor(
            statement: $statement,
            bills: $bills[$statement->number] ?? [],
            partner: (int) ($partners[$statement->source->provider] ?? 0),
        ));

        return $proposals->sortBy(static fn (TieProposal $proposal): int => $proposal->remote === null ? 1 : 0)->values()->all();
    }

    public function mayTie(OdooScope $scope, string $localId, string $localLine): bool
    {
        return $this->switches->keepsStatements() && $localLine === '' && ctype_digit($localId) && $this->of($scope)->whereKey((int) $localId)->exists();
    }

    /** @param list<RemoteRecord> $bills */
    private function proposalFor(ChannelStatement $statement, array $bills, int $partner): TieProposal
    {
        $ours = array_values(array_filter($bills, static fn (RemoteRecord $bill): bool => $partner > 0 && (int) ($bill->values['partner_id'][0] ?? 0) === $partner));
        $fit = $ours === [] ? $bills : $ours;
        $local = new LocalRef(type: $this->type(), id: (string) $statement->id);
        $name = sideBySide([$statement->source->name, $statement->number]);
        if (count($fit) !== 1) {
            return new TieProposal(local: $local, localName: $name, because: $fit === [] ? 'none' : 'more_than_one');
        }

        return new TieProposal(
            local: $local,
            localName: $name,
            remote: $fit[0]->ref,
            remoteName: sideBySide(array_values(array_filter([is_string($fit[0]->values['name'] ?? null) ? $fit[0]->values['name'] : null, $fit[0]->values['partner_id'][1] ?? null]))),
            because: 'same_reference',
            isCertain: $ours !== [] && ($fit[0]->values['currency_id'][1] ?? null) === $statement->currency,
        );
    }

    /** @return Builder<ChannelStatement> a gateway and a shipping company are settled elsewhere */
    private function of(OdooScope $scope): Builder
    {
        return ChannelStatement::query()->inForce()->whereNotNull('approved_at')->whereHas('source', static fn (Builder $source) => $source->where('kind', SourceKind::Marketplace->value)->where('legal_entity_id', $scope->legalEntityId)
            ->when($scope->storefrontCountry !== '', static fn (Builder $query) => $query->where('storefront_country', $scope->storefrontCountry))
            ->when($scope->channel !== '', static fn (Builder $query) => $query->where('provider', $scope->channel)));
    }

    /** @return Builder<OdooLink> */
    private function tied(OdooScope $scope): Builder
    {
        return OdooLink::query()->where(['scope_id' => $scope->id, 'local_type' => $this->type(), 'model' => $this->model()]);
    }
}
