<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\SoapBody;

/** What Aramex answered, and above all what it proves: that the thing was done, that it was not, or neither. */
final readonly class AramexAnswer
{
    public const DONE = 'done';
    /** Aramex read it and said no. */
    public const REFUSED = 'refused';
    /** It never arrived, or was turned away before it was read. It may be asked again. */
    public const NOT_DONE = 'not_done';
    /** It may have been done. It is looked for and never simply asked again. */
    public const UNKNOWN = 'unknown';

    /** @param array<string, mixed> $data the fields of the answer by their names in the contract */
    private function __construct(
        public string $kind,
        public array $data = [],
        public ?string $code = null,
        public ?string $message = null,
    ) {
    }

    public static function of(HttpResult $result): self
    {
        // The body of a message holds one element, the answer, and the fields are in it.
        $data = $result->json === null ? null : (array_values($result->json)[0] ?? null);
        if ($result->ok() && is_array($data) && array_key_exists('HasErrors', $data)) {
            [$code, $message] = self::firstNotice($data);

            return new self(kind: $data['HasErrors'] === 'true' ? self::REFUSED : self::DONE, data: $data, code: $code, message: $message);
        }

        return new self(
            kind: $result->certainlyNotProcessed() ? self::NOT_DONE : self::UNKNOWN,
            code: $result->kind,
            message: $result->error,
        );
    }

    public function ok(): bool
    {
        return $this->kind === self::DONE;
    }

    public function isUnknown(): bool
    {
        return $this->kind === self::UNKNOWN;
    }

    public function text(string $field): ?string
    {
        $value = data_get($this->data, $field);

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /** @return list<mixed> */
    public function listed(string $field): array
    {
        return SoapBody::listed(data_get($this->data, $field));
    }

    /**
     * The first thing Aramex said, of the whole request or of a shipment in it.
     *
     * @param array<string, mixed> $data
     * @return array{0: string|null, 1: string|null}
     */
    private static function firstNotice(array $data): array
    {
        $shipments = SoapBody::listed(data_get($data, 'Shipments.ProcessedShipment'));
        $notices = [...SoapBody::listed(data_get($data, 'Notifications.Notification')), ...SoapBody::listed(data_get($shipments[0] ?? [], 'Notifications.Notification'))];
        $first = is_array($notices[0] ?? null) ? $notices[0] : [];

        return [isset($first['Code']) ? (string) $first['Code'] : null, isset($first['Message']) ? mb_substr((string) $first['Message'], 0, 500) : null];
    }
}
