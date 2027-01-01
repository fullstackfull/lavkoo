<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\RuleFact;

/** What was typed on the page of a rule, turned into what a rule is read from. Nothing is judged here: an empty answer stays empty, and the rule refuses it. */
final class RuleAsWritten
{
    /**
     * @param array<string, mixed> $typed
     * @return array<string, mixed> as `OwnersRule::fromArray()` reads it
     */
    public static function from(array $typed, int $id): array
    {
        return [
            'id' => $id, 'title' => (string) ($typed['title'] ?? ''), 'kind' => (string) ($typed['kind'] ?? ''), 'on' => (bool) ($typed['on'] ?? false),
            'priority' => $typed['priority'] ?? 100, 'jobs' => array_values((array) ($typed['jobs'] ?? [])), 'ranks' => (string) ($typed['ranks'] ?? ''),
            'conditions' => self::conditions((array) ($typed['conditions'] ?? [])),
            'companies' => self::companies((array) ($typed['companies'] ?? [])),
            'banned' => array_values(array_filter(array_map(strval(...), (array) ($typed['banned'] ?? [])))),
            'excepted_by' => array_values((array) ($typed['excepted_by'] ?? [])),
        ];
    }

    /** What a chooser of a company and its service sends, apart. @return array{0: string, 1: string|null} */
    public static function accountAndService(mixed $chosen): array
    {
        [$account, $service] = array_pad(explode('|', (string) $chosen, 2), 2, '');

        return [$account, $service === '' ? null : $service];
    }

    /** The hour of a figure kept in minutes after midnight, and back. */
    public static function clockOf(?float $minutes): string
    {
        return $minutes === null ? '' : sprintf('%02d:%02d', intdiv((int) $minutes, 60), (int) $minutes % 60);
    }

    private static function conditions(array $typed): array
    {
        $conditions = [];
        foreach ($typed as $fact => $said) {
            $conditions[(string) $fact] = RuleFact::tryFrom((string) $fact) === RuleFact::TimeOfDay
                ? ['min' => self::minutes($said['min'] ?? null), 'max' => self::minutes($said['max'] ?? null)]
                : array_intersect_key((array) $said, ['in' => 1, 'not_in' => 1, 'min' => 1, 'max' => 1, 'currency' => 1]);
        }

        return $conditions;
    }

    private static function companies(array $typed): array
    {
        $companies = [];
        foreach (array_values($typed) as $at => $row) {
            [$account, $service] = self::accountAndService($row['account'] ?? '');
            [$preparedBy, $preparedByService] = self::accountAndService($row['prepared_by'] ?? '');
            if ($account === '') {
                continue;
            }
            $companies[] = [
                'account' => $account, 'service' => $service, 'place' => $row['place'] ?? $at + 1, 'booking' => $row['booking'] ?? null, 'shown' => (bool) ($row['shown'] ?? false),
                'prepared_by' => $preparedBy === '' ? null : $preparedBy, 'prepared_by_service' => $preparedByService, 'most_a_day' => $row['most_a_day'] ?? null,
            ];
        }

        return $companies;
    }

    private static function minutes(mixed $clock): ?int
    {
        return preg_match('/^(\d{1,2}):(\d{2})/', (string) $clock, $part) === 1 ? (int) $part[1] * 60 + (int) $part[2] : null;
    }
}
