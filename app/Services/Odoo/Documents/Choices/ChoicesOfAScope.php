<?php

namespace App\Services\Odoo\Documents\Choices;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooPolicy;
use App\Services\AuditLogger;
use App\Services\Odoo\Contracts\AsksAgain;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Keeps what was chosen about the documents of a scope. Choosing opens nothing: whether anything is written is decided with the connection. */
class ChoicesOfAScope
{
    private const DOMAINS = [OdooDomain::Invoicing, OdooDomain::Returns, OdooDomain::Payments, OdooDomain::Commissions];

    public function __construct(private readonly AuditLogger $audit, private readonly AsksAgain $asks)
    {
    }

    /** @return array<string, mixed> the dotted name of a setting after its domain: `payments.points` */
    public function of(OdooScope $scope): array
    {
        return Arr::dot($this->policies(scope: $scope)->map(static fn (OdooPolicy $policy): array => $policy->settings ?? [])->all());
    }

    /** @return array<int, string> by the number of the seller */
    public function sellersOfTheirOwn(OdooScope $scope): array
    {
        $own = $this->policies(scope: $scope)->get(OdooDomain::Invoicing->value)?->settings[DocumentChoices::SELLER_SALES_OF] ?? [];
        ksort($own);

        return $own;
    }

    /** One word for the state of all of them, so that a page that was opened earlier does not undo what was saved since. */
    public function version(OdooScope $scope): string
    {
        return self::versionOf(policies: $this->policies(scope: $scope));
    }

    /**
     * @param array<string, mixed> $chosen by the same names as {@see of()}; null takes a choice back
     * @return bool false when somebody else changed it since the page was opened
     */
    public function save(OdooScope $scope, array $chosen, string $version): bool
    {
        return DB::transaction(function () use ($scope, $chosen, $version): bool {
            $policies = $this->policies(scope: $scope, isLocked: true);
            if (self::versionOf(policies: $policies) !== $version) {
                return false;
            }
            foreach (Arr::undot($chosen) as $domain => $ignored) {
                $this->keep(
                    policy: $policies->get($domain) ?? new OdooPolicy(['scope_id' => $scope->id, 'domain' => $domain]),
                    chosen: collect($chosen)->filter(static fn (mixed $choice, string $name): bool => str_starts_with($name, "{$domain}."))
                        ->mapWithKeys(static fn (mixed $choice, string $name): array => [substr($name, strlen($domain) + 1) => $choice])->all(),
                );
            }
            foreach (OpenChoices::SETTLED_ON_THE_PAGE as $reason) {
                $this->asks->choiceWasMade(choice: OpenChoices::nameOf(reason: $reason), scope: $scope);
            }

            return true;
        });
    }

    /** @param array<string, mixed> $chosen */
    private function keep(OdooPolicy $policy, array $chosen): void
    {
        $before = $policy->settings ?? [];
        $after = $before;
        foreach ($chosen as $name => $choice) {
            $choice === null ? Arr::forget($after, $name) : Arr::set($after, $name, $choice);
        }
        if ($after == $before) {
            return;
        }
        $policy->fill(['settings' => $after, 'version' => ($policy->version ?? 0) + 1])->save();
        $this->audit->record(action: 'odoo.document_choices_saved', subject: $policy, before: $before, after: $after);
    }

    /** @return Collection<string, OdooPolicy> by domain */
    private function policies(OdooScope $scope, bool $isLocked = false): Collection
    {
        return OdooPolicy::query()->where('scope_id', $scope->id)->whereIn('domain', array_column(self::DOMAINS, 'value'))->orderBy('id')
            ->when($isLocked, static fn ($policies) => $policies->lockForUpdate())->get()->keyBy(static fn (OdooPolicy $policy): string => $policy->getRawOriginal('domain'));
    }

    /** @param Collection<string, OdooPolicy> $policies */
    private static function versionOf(Collection $policies): string
    {
        return implode('.', array_map(static fn (OdooDomain $domain): int => $policies->get($domain->value)?->version ?? 0, self::DOMAINS));
    }
}
