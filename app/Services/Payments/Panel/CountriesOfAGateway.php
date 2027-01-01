<?php

namespace App\Services\Payments\Panel;

use App\Models\PaymentCountryProposal;
use App\Services\Approvals\AnotherPerson;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\Abilities\GatewayAbilities;
use App\Services\Payments\Engine\Data\GatewayAbility;
use App\Services\Payments\Engine\EngineTables;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The countries a provider is proved to serve. One person writes a country with its source, another one agrees, and only then does it count. Taking a country
 * back closes and opens nothing, so either of them does it at once.
 */
final class CountriesOfAGateway
{
    public function __construct(private readonly GatewayAbilities $abilities, private readonly EngineTables $tables, private readonly AuditLogger $audit)
    {
    }

    public function isInstalled(): bool
    {
        return $this->tables->has('payment_gateway_abilities', 'payment_country_proposals');
    }

    /** @return list<GatewayAbility> */
    public function known(string $gateway): array
    {
        return $this->abilities->inForce(gateways: [$gateway]);
    }

    public function isSpoken(GatewayAbility $ability): bool
    {
        return $this->abilities->isSpoken(ability: $ability);
    }

    /** @return list<PaymentCountryProposal> */
    public function waiting(string $gateway): array
    {
        return $this->isInstalled() ? PaymentCountryProposal::query()->thatWait()->where('gateway', $gateway)->orderBy('id')->get()->all() : [];
    }

    /** What is not right is said to whoever wrote it, before anybody else is asked. @throws DomainException */
    public function propose(GatewayAbility $ability, int $adminId): void
    {
        if (!$this->isInstalled()) {
            throw new DomainException('the_tables_of_payments_are_not_installed_yet');
        }
        $clean = $this->asItWouldBeWritten(ability: $ability);
        $proposal = PaymentCountryProposal::query()->create([
            'gateway' => $clean->gateway,
            'country_code' => $clean->country,
            'region' => (string) $clean->region,
            'based_on' => $this->versionInForce(ability: $clean),
            'said' => array_diff_key(get_object_vars($clean), array_flip(['gateway', 'country', 'region', 'isWithdrawn', 'version', 'id'])),
            'written_by' => $adminId,
        ]);
        $this->record(action: 'payments.country_proposed', ability: $clean, id: $proposal->id);
    }

    /** @throws DomainException */
    public function approve(int $id, int $adminId): void
    {
        $written = $this->decided(id: $id, adminId: $adminId, isApproved: true, do: function (PaymentCountryProposal $proposal) use ($adminId): GatewayAbility {
            if (!AnotherPerson::mayApprove(writtenBy: $proposal->written_by, approvedBy: $adminId)) {
                throw new DomainException(AnotherPerson::REFUSED);
            }
            if ($proposal->based_on !== $this->versionInForce(ability: $proposal->toAbility())) {
                throw new DomainException('somebody_changed_this_country_just_now_so_look_at_it_again');
            }

            return $this->abilities->write(ability: $proposal->toAbility(), by: $proposal->written_by, approvedBy: $adminId);
        });
        $this->record(action: 'payments.country_approved', ability: $written, id: $id, more: AnotherPerson::inTheAudit(writtenBy: PaymentCountryProposal::query()->whereKey($id)->value('written_by'), approvedBy: $adminId));
    }

    /** @throws DomainException */
    public function drop(int $id, int $adminId): void
    {
        $dropped = $this->decided(id: $id, adminId: $adminId, isApproved: false, do: static fn (PaymentCountryProposal $proposal): GatewayAbility => $proposal->toAbility());
        $this->record(action: 'payments.country_dropped', ability: $dropped, id: $id);
    }

    /** @throws DomainException */
    public function takeBack(string $gateway, string $country, ?string $region, int $adminId): void
    {
        $inForce = $this->abilities->versions(gateway: $gateway, country: $country, region: $region)[0] ?? throw new DomainException('somebody_changed_this_country_just_now_so_look_at_it_again');
        if (!$inForce->isWithdrawn) {
            $written = $this->abilities->write(ability: new GatewayAbility(...['isWithdrawn' => true] + get_object_vars($inForce)), by: $adminId);
            $this->record(action: 'payments.country_taken_back', ability: $written, id: $written->id);
        }
    }

    /** @param callable(PaymentCountryProposal): GatewayAbility $do */
    private function decided(int $id, int $adminId, bool $isApproved, callable $do): GatewayAbility
    {
        return DB::transaction(static function () use ($id, $adminId, $isApproved, $do): GatewayAbility {
            $proposal = PaymentCountryProposal::query()->lockForUpdate()->findOrFail($id);
            if ($proposal->decided_at !== null) {
                throw new DomainException('this_was_decided_already');
            }
            $ability = $do($proposal);
            $proposal->update(['decided_by' => $adminId, 'decided_at' => now(), 'is_approved' => $isApproved]);

            return $ability;
        });
    }

    /** As the engine would write it. @throws DomainException */
    private function asItWouldBeWritten(GatewayAbility $ability): GatewayAbility
    {
        if ($ability->provedOn === null) {
            throw new DomainException('the_day_it_was_proved_is_not_right');
        }
        $clean = $this->abilities->checked(ability: $ability);

        return $this->abilities->isSpoken(ability: $clean) ? $clean : throw new DomainException('the_connector_needs_an_update');
    }

    private function versionInForce(GatewayAbility $ability): int
    {
        return $this->abilities->versions(gateway: $ability->gateway, country: $ability->country, region: $ability->region)[0]->version ?? 0;
    }

    /** @param array<string, mixed> $more */
    private function record(string $action, GatewayAbility $ability, ?int $id, array $more = []): void
    {
        $this->audit->record(
            action: $action,
            subject: ['type' => 'payment_gateway_ability', 'id' => $id],
            after: ['gateway' => $ability->gateway, 'country' => $ability->country, 'region' => $ability->region, 'source' => $ability->source, 'proved_on' => $ability->provedOn, ...$more],
            country: $ability->country,
        );
    }
}
