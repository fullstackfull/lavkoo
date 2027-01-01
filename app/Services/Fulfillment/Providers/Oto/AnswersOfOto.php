<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\SecretRedactor;

/** Reads what OTO answers: a question that failed throws, a request that failed says whether it may have been done all the same. */
class AnswersOfOto
{
    /** The plan, the module or the service behind a call is not the account's (https://docs.tryoto.com/api-reference/error-codes, read 2027-01-01). */
    private const HAS_NO_RIGHT = ['OTO1080', 'OTO1088', 'OTO1150', 'OTO1212'];

    public function __construct(private readonly AsksOto $oto)
    {
    }

    /**
     * @param array<string, mixed> $with
     * @param list<string> $nothing the error codes that say "there is none", which is an answer
     * @return array<string, mixed>
     *
     * @throws DeskDidNotAnswer
     */
    public function question(ProviderConfig $account, string $operation, string $method, string $path, array $with = [], array $nothing = []): array
    {
        $result = $this->oto->ask($account, $operation, $method, $path, $with);
        $code = (string) $result->get('otoErrorCode', '');
        if ($code !== '' && in_array($code, $nothing, true)) {
            return [];
        }
        if (!$result->ok() || $result->json === null || $result->get('success', true) === false) {
            throw new DeskDidNotAnswer($this->wordsOf($result), hasNoRight: in_array($code, self::HAS_NO_RIGHT, true));
        }

        // A bill number longer than a whole number of this machine keeps every digit.
        $exact = json_decode($result->body, true, 512, JSON_BIGINT_AS_STRING);

        return is_array($exact) ? $exact : $result->json;
    }

    /** @param array<string, mixed> $with */
    public function request(ProviderConfig $account, string $operation, string $path, array $with, ?string $referenceAt = null, ?string $alreadyThere = null): DeskAnswer
    {
        $result = $this->oto->ask($account, $operation, 'POST', $path, $with);
        $code = (string) $result->get('otoErrorCode', '');
        if ($alreadyThere !== null && $code === $alreadyThere) {
            return DeskAnswer::refused($this->wordsOf($result), isAlreadyThere: true);
        }
        // "Something went wrong" says nothing about what was done before it did.
        if ($code === 'OTO1009') {
            return DeskAnswer::unknown($this->wordsOf($result));
        }
        if (!$result->ok()) {
            return DeskAnswer::failed($result);
        }
        if ($result->json === null || !array_key_exists('success', $result->json)) {
            return DeskAnswer::unknown($this->wordsOf($result));
        }
        if ($result->get('success') !== true) {
            return DeskAnswer::refused($this->wordsOf($result));
        }
        $reference = $referenceAt === null ? null : $result->get($referenceAt);

        return DeskAnswer::done(reference: is_scalar($reference) ? (string) $reference : null, message: $this->warningsOf($result));
    }

    private function wordsOf(HttpResult $result): string
    {
        $said = trim(implode(' ', array_filter([$result->get('otoErrorCode'), $result->get('otoErrorMessage')], 'is_string')));

        return $said === '' ? $result->message() : SecretRedactor::redactString($said);
    }

    private function warningsOf(HttpResult $result): ?string
    {
        $warnings = (array) $result->get('warnings', []);

        return $warnings === [] ? null : SecretRedactor::redactString((string) json_encode($warnings, JSON_UNESCAPED_UNICODE));
    }
}
