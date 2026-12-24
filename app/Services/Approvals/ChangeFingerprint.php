<?php

namespace App\Services\Approvals;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * What an approval is tied to: a digest of the change, so that what was approved and what is then done are the same thing.
 *
 * It is KEYED, with a key of its own purpose derived from the application key, because a change may carry a credential. A plain digest of a
 * short secret can be guessed offline by hashing candidates, so a copy of the table must hold nothing that can be tried against. The
 * employee who asked and the operation are part of what is digested: the same change asked by somebody else, or through another screen, is
 * another change.
 */
final class ChangeFingerprint
{
    private const KEY_PURPOSE = 'gcc.panel.second-approver.change';

    public static function of(GuardedChange $change, int $askerId): string
    {
        $made = json_encode(
            [$change->action->value, $change->operation, $askerId, self::plain($change->content)],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );

        return hash_hmac(algo: 'sha256', data: $made, key: self::key());
    }

    /**
     * The same change however it was sent: a form posts text where a script posts numbers, and neither the order of its fields nor that
     * difference makes it another change. A file is what it holds and what it is called.
     */
    private static function plain(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return ['file' => $value->getClientOriginalName(), 'sha256' => (string) hash_file('sha256', $value->getRealPath())];
        }

        if (is_array($value)) {
            ksort($value);

            return array_map(self::plain(...), $value);
        }

        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    private static function key(): string
    {
        $configured = (string) config('app.key');

        if ($configured === '') {
            throw new RuntimeException('The application key is not set, so a change cannot be fingerprinted.');
        }

        return hash_hmac(algo: 'sha256', data: self::KEY_PURPOSE, key: $configured, binary: true);
    }
}
