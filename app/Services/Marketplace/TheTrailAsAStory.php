<?php

namespace App\Services\Marketplace;

use App\Models\AuditLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The lines of the audit trail as they are told: a day, and in it who did what to which thing. What the same hand did several times one after the other is told once,
 * with the others behind it. Nothing is left out and nothing is added: a deed no word is known for is told by the name it was written under.
 */
final class TheTrailAsAStory
{
    /** The word a deed is told with, by what the last part of its name holds; the first that fits is taken. */
    private const DEEDS = [
        'could_not_sign_in' => ['sign_in_failed', 'login_failed', 'mfa_failed', 'locked'],
        'signed_in' => ['signed_in', 'login'],
        'signed_out' => ['signed_out', 'session_ended', 'evicted'],
        'cleared' => ['job_discarded'],
        'reordered' => ['reordered'],
        'unlinked' => ['unlinked'],
        'linked' => ['linked'],
        'escalated' => ['escalated'],
        'notified' => ['notified'],
        'approved' => ['approved'],
        'rejected' => ['rejected', 'refused'],
        'decided' => ['decided'],
        'requested' => ['requested', 'asked'],
        'submitted' => ['submitted'],
        'received' => ['received'],
        'paid' => ['paid'],
        'released' => ['released'],
        'canceled' => ['canceled', 'cancelled'],
        'failed' => ['failed', 'blocked'],
        'published' => ['published'],
        'drafted' => ['drafted'],
        'restored' => ['restored', 'reverted'],
        'copied' => ['copied'],
        'imported' => ['imported', 'loaded'],
        'installed' => ['installed'],
        'activated' => ['activated', 'enabled', 'resumed', 'ready'],
        'suspended' => ['suspended', 'paused', 'disabled', 'switched_off'],
        'hidden' => ['hidden'],
        'applied' => ['applied'],
        'opened' => ['opened'],
        'started' => ['started', 'queued'],
        'finished' => ['finished'],
        'issued' => ['issued'],
        'granted' => ['granted'],
        'revoked' => ['revoked', 'withdrawn', 'discarded'],
        'retired' => ['retired'],
        'confirmed' => ['confirmed', 'reconciled'],
        'recorded' => ['recorded', 'noted', 'credited'],
        'deleted' => ['deleted', 'pruned', 'emptied'],
        'removed' => ['removed', 'written_off'],
        'created' => ['created', 'made'],
        'added' => ['added', 'placed'],
        'taken_out' => ['downloaded'],
        'updated' => ['updated', 'changed', 'edited', 'adjusted', 'saved', 'toggled', 'set'],
    ];

    /** Deeds that are done to nobody but the one who does them. */
    private const WITHOUT_A_THING = ['signed_in', 'signed_out', 'could_not_sign_in'];

    /**
     * @param iterable<AuditLog> $lines the newest first
     * @return array<string, list<array{first: array<string, mixed>, more: list<array<string, mixed>>}>> by the day
     */
    public static function of(iterable $lines): array
    {
        $lines = collect($lines);
        $shops = ShopsByName::of(sellerIds: $lines->where('subject_type', 'seller')->pluck('subject_id')->merge($lines->where('actor_type', 'seller')->pluck('actor_id')));

        return $lines
            ->map(static fn (AuditLog $line): array => self::told(line: $line, shops: $shops))
            ->groupBy(static fn (array $told): string => $told['line']->created_at?->toDateString() ?? '')
            ->map(static fn (Collection $day): array => $day
                ->chunkWhile(static fn (array $told, int $key, Collection $before): bool => $told['alike'] === $before->last()['alike'])
                ->map(static fn (Collection $alike): array => ['first' => $alike->first(), 'more' => $alike->slice(1)->values()->all()])
                ->values()->all())
            ->all();
    }

    private static function told(AuditLog $line, array $shops): array
    {
        $name = Str::afterLast((string) $line->action, '.');
        $deed = self::deedIn(name: $name);
        $kind = $line->subject_type ? Str::snake(class_basename($line->subject_type)) : null;
        $isAShop = $kind === 'seller' && isset($shops[(int) $line->subject_id]);

        return [
            'line' => $line,
            'alike' => implode('|', [$line->actor_type, $line->actor_id, $line->action]),
            'who' => in_array($who = trim((string) $line->actor_name), ['', 'System'], true) ? null : $who,
            'shop' => $line->actor_type === 'seller' ? $shops[(int) $line->actor_id]['name'] ?? null : null,
            'deed' => $deed === null ? translateIfKnown(str_replace('.', '_', (string) $line->action)) : translateIfKnown('trail_' . $deed),
            'kind' => $deed !== null && in_array($deed, self::WITHOUT_A_THING, true) ? null : ($kind === null
                ? ($deed === null ? null : translateIfKnown(Str::beforeLast((string) $line->action, '.')))
                : translateIfKnown($kind)),
            'thing' => $isAShop ? $shops[(int) $line->subject_id]['name'] : ($line->subject_id ? '#' . $line->subject_id : null),
            'changes' => self::changesOf(line: $line),
        ];
    }

    private static function deedIn(string $name): ?string
    {
        foreach (self::DEEDS as $deed => $spellings) {
            if (Str::contains($name, $spellings)) {
                return $deed;
            }
        }

        return null;
    }

    /** @return array<string, array{before: mixed, after: mixed}> what the line says was one thing and became another */
    private static function changesOf(AuditLog $line): array
    {
        $before = self::fieldsOf(kept: $line->before);
        $after = self::fieldsOf(kept: $line->after);

        return collect(array_keys($before + $after))
            ->mapWithKeys(static fn (int|string $field): array => [$field => ['before' => $before[$field] ?? null, 'after' => $after[$field] ?? null]])
            ->reject(static fn (array $change): bool => $change['before'] === $change['after'])
            ->all();
    }

    /**
     * The fields of what was kept, those of a setting that is itself a list of fields each on its own: whoever reads the trail looks for the one that changed.
     *
     * @return array<string, mixed>
     */
    private static function fieldsOf(mixed $kept, string $of = ''): array
    {
        $fields = [];
        foreach (is_array($kept) ? $kept : [] as $name => $value) {
            $isWritten = is_string($value) && Str::startsWith(ltrim($value), ['{', '[{']);
            // The logger strikes a secret out without quotation marks, which leaves a text no reader of JSON takes.
            $inside = $isWritten ? json_decode(str_replace(':[redacted]', ':"[redacted]"', $value), true) : $value;
            $hasFields = is_array($inside) && $inside !== [] && array_filter($inside, 'is_scalar') !== array_values($inside);
            $hasFields ? $fields += self::fieldsOf(kept: $inside, of: $of . $name . '.') : $fields[$of . $name] = $value;
        }

        return $fields;
    }

    /** What a field is called: its own name, with the place in the list it stands in. A state is said in the reader's language, everything else as it was written. */
    public static function nameOf(string $field): string
    {
        $parts = explode('.', $field);
        $names = array_filter($parts, static fn (string $part): bool => !ctype_digit($part));
        $place = array_filter($parts, 'ctype_digit');

        return str_replace('_', ' ', translateIfKnown($names === [] ? $field : end($names))) . ($place === [] ? '' : ' ' . (end($place) + 1));
    }

    public static function valueOf(string $field, mixed $value): string
    {
        return match (true) {
            $value === null => '—',
            is_bool($value) => $value ? translate('yes') : translate('no'),
            is_array($value) && array_is_list($value) && array_filter($value, 'is_scalar') === $value => implode(' / ', $value),
            is_array($value) => Str::limit(json_encode($value, JSON_UNESCAPED_UNICODE), 120),
            is_string($value) && Str::endsWith($field, ['status', 'state', 'severity', 'guard']) => translateIfKnown($value),
            default => Str::limit((string) $value, 120),
        };
    }
}
