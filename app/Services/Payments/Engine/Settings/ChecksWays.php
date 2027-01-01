<?php

namespace App\Services\Payments\Engine\Settings;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAccountAssignment;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Routing\WaysOfAnAssignment;
use App\Services\Payments\Engine\Routing\WhatIsKnown;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

/** Says why the ways and the places of a document cannot be settings: a way of no account, a name that is none, and a promise the provider's page would break. */
#[Singleton]
final class ChecksWays
{
    public function __construct(private readonly PaymentConnectors $connectors, private readonly SettingsDocument $documents)
    {
    }

    /**
     * @param array{ways: list<array<string, mixed>>, places: list<array<string, mixed>>} $document
     * @param Collection<int, PaymentAccountAssignment> $assignments by their place in the document
     * @return list<SettingsProblem>
     */
    public function problems(array $document, Collection $assignments): array
    {
        $named = $assignments->keyBy(static fn (PaymentAccountAssignment $one): string => SettingsDocument::nameOf(row: $one->getAttributes(), key: SettingsDocument::ASSIGNMENT_KEY));
        $problems = [];
        foreach ($document['ways'] as $at => $row) {
            $assignment = $named->get(SettingsDocument::nameOf(row: $row, key: SettingsDocument::ASSIGNMENT_KEY));
            $words = $this->whyNoWay(row: $row, assignment: $assignment);
            if ($words !== null) {
                $problems[] = new SettingsProblem(words: $words, rows: ["ways.$at"], gateway: $assignment?->gateway, market: $row['market']);
            }
        }
        foreach ($document['places'] as $at => $row) {
            if (!self::isNamed(row: $row)) {
                $problems[] = new SettingsProblem(words: 'choose_a_way_to_pay_and_write_its_programme_rightly', rows: ["places.$at"], market: $row['market']);
            }
        }

        return [...$problems, ...$this->promisesThePageBreaks(document: $document, assignments: $assignments)];
    }

    /** @param array<string, mixed> $row */
    private function whyNoWay(array $row, ?PaymentAccountAssignment $assignment): ?string
    {
        return match (true) {
            $assignment === null => 'this_way_belongs_to_no_account_of_this_shop',
            !self::isNamed(row: $row) => 'choose_a_way_to_pay_and_write_its_programme_rightly',
            $row['pays'] && !in_array($row['kind'], $assignment->methods ?? [], true) => 'open_this_way_for_the_account_first',
            !ChecksSettings::isABand(from: $row['min_amount'], to: $row['max_amount']) => 'the_amounts_from_and_to_are_not_right',
            default => null,
        };
    }

    /** @param array<string, mixed> $row */
    private static function isNamed(array $row): bool
    {
        return PaymentMethodKind::tryFrom($row['kind']) !== null && ($row['programme'] === '' || ChosenWay::isAProgramme(name: $row['programme']));
    }

    /**
     * A provider's page that opens a way whatever it is asked would take money in a way the shop closed. A page the provider set up for the shop has a
     * number of its own, and that number on the way is what says so.
     *
     * @return list<SettingsProblem>
     */
    private function promisesThePageBreaks(array $document, Collection $assignments): array
    {
        $known = new WhatIsKnown(mandated: [], ask: static fn (): array => [], askWays: fn (): Collection => $this->documents->waysOf(document: $document), at: now());

        return $assignments->filter(function (PaymentAccountAssignment $assignment) use ($known): bool {
            $gateway = $this->connectors->describe($assignment->gateway);

            return $assignment->is_on && $gateway !== null && $gateway->pageOpens !== []
                && $this->breaks(gateway: $gateway, assignment: $assignment, ways: $known->waysOf(assignment: $assignment));
        })->map(static fn (PaymentAccountAssignment $one, int $at): SettingsProblem => new SettingsProblem(
            words: 'the_page_of_this_gateway_opens_a_way_this_shop_closed',
            rows: ["assignments.$at"],
            gateway: $one->gateway,
            market: $one->market,
        ))->values()->all();
    }

    private function breaks(GatewayDescription $gateway, PaymentAccountAssignment $assignment, WaysOfAnAssignment $ways): bool
    {
        $onThePage = array_filter(array_map(self::wayOf(...), [PaymentMethodKind::HOSTED_PAGE->value, ...$gateway->pageOpens]));
        $isOpen = static fn (ChosenWay $way): bool => in_array($way->kind->value, $assignment->methods ?? [], true) && (!$ways->isDivided() || $ways->whyNot(way: $way) === null);
        $usesThePage = array_filter($onThePage, static fn (ChosenWay $way): bool => $isOpen($way) && $ways->integrationOf(way: $way) === null) !== [];
        $closed = array_filter($onThePage, static fn (ChosenWay $way): bool => $way->kind !== PaymentMethodKind::HOSTED_PAGE && !$isOpen($way));

        return $usesThePage && $closed !== [];
    }

    private static function wayOf(string $name): ?ChosenWay
    {
        [$kind, $programme] = [...explode(':', $name, 2), null];

        return ChosenWay::named(['kind' => $kind, 'programme' => $programme]);
    }
}
