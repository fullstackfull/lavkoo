<?php

namespace App\Services\PlatformAdmin;

use App\Enums\PlatformAdmin\MfaMethod;
use Illuminate\Http\Request;

/**
 * What a request to the second step sent in its body, reduced to strings of a bounded size and a known shape. Whatever was sent, the lookups and the
 * check of a code that follow run on these, and whether the attempt was well formed is decided only at the end, so a malformed attempt does the work of
 * any other and costs the caller as much. A challenge that is not the shape of one is not looked at for its shape: it is looked up like any other and
 * finds nothing.
 *
 * Only the body counts, a form or JSON. The attempt is for a code or for a recovery code, never both and never neither: a field that is there at all, of
 * whatever kind, counts as sent. If it is neither or both, or the one it is for is not the shape of one, it has no method and carries a placeholder code to be
 * checked in place of it.
 */
final readonly class MfaAttempt
{
    private const CHALLENGE_LIMIT = 64;

    private const CODE_LIMIT = 32;

    private const RECOVERY_CODE_LIMIT = 64;

    private const CODE_SHAPE = '/^[0-9]{6}\z/';

    /** What an attempt that is not for a code is checked as in place of one: the work is done, and the verifier then refuses it as malformed whatever it found. */
    private const PLACEHOLDER_CODE = '000000';

    private function __construct(
        public string $challenge,
        public ?MfaMethod $method,
        public string $code,
        public string $recoveryCode,
        public string $ip,
        public ?string $userAgent,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $body = $request->request->all();
        $code = $body['code'] ?? null;
        $recoveryCode = $body['recovery_code'] ?? null;

        return self::of(
            request: $request,
            challenge: $body['challenge'] ?? null,
            digits: $recoveryCode === null ? self::digitsOf(typed: $code) : null,
            recoveryCode: $code === null ? self::recoveryCodeOf(typed: $recoveryCode) : null,
        );
    }

    /** The attempt of a form with one field for both, which the password came with and no challenge did: six digits are a code, and what else has the shape of a recovery code is one. */
    public static function fromOneField(Request $request, string $field): self
    {
        $typed = $request->request->all()[$field] ?? null;

        return self::of(request: $request, challenge: null, digits: self::digitsOf(typed: $typed), recoveryCode: self::recoveryCodeOf(typed: $typed));
    }

    private static function of(Request $request, mixed $challenge, ?string $digits, ?string $recoveryCode): self
    {
        return new self(
            challenge: is_string($challenge) ? substr($challenge, 0, self::CHALLENGE_LIMIT) : '',
            method: match (true) {
                $digits !== null => MfaMethod::Totp,
                $recoveryCode !== null => MfaMethod::RecoveryCode,
                default => null,
            },
            code: $digits ?? self::PLACEHOLDER_CODE,
            recoveryCode: (string) $recoveryCode,
            ip: (string) ($request->ip() ?? 'unknown'),
            userAgent: $request->userAgent(),
        );
    }

    /** The six digits of what was typed, however they were spaced, or null when it is not six digits. */
    private static function digitsOf(mixed $typed): ?string
    {
        $digits = is_string($typed) ? (string) preg_replace('/\s+/', '', substr($typed, 0, self::CODE_LIMIT)) : '';

        return preg_match(self::CODE_SHAPE, $digits) === 1 ? $digits : null;
    }

    private static function recoveryCodeOf(mixed $typed): ?string
    {
        return is_string($typed) ? RecoveryCodes::normalized(typed: substr($typed, 0, self::RECOVERY_CODE_LIMIT)) : null;
    }

    /** A short fingerprint of the challenge, for a log line that must not hold it. */
    public function challengeFingerprint(): string
    {
        return substr(hash('sha256', $this->challenge), 0, 12);
    }
}
