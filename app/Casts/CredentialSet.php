<?php

namespace App\Casts;

use App\Services\Settings\StoredCredentials;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\Model;

/**
 * A gateway's or an SMS provider's stored configuration, as the array its readers have always been given, with its credentials at rest in the
 * form {@see StoredCredentials} decides (G-16).
 *
 * It answers what the framework's `array` cast answered on these two columns: null for null and for an empty text, whatever the JSON holds
 * otherwise, and the same bytes written while the encryption is off. What it adds is that an encrypted credential is readable to every caller
 * of the model, and that a save encrypts while the encryption is on.
 *
 * A statement of the query builder does not pass through a cast. {@see \App\Models\Builders\AuditedBuilder} asks the same service for those.
 */
final class CredentialSet implements CastsAttributes, ComparesCastableAttributes
{
    /** @param array<string, mixed> $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return app(StoredCredentials::class)->decode(text: $value, gateway: $this->gatewayOf(attributes: $attributes));
    }

    /** @param array<string, mixed> $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = is_array($value)
            ? app(StoredCredentials::class)->encode(set: $value, gateway: $this->gatewayOf(attributes: $attributes), stored: $model->getRawOriginal($key))
            : Json::encode($value);

        return $text !== false ? $text : throw JsonEncodingException::forAttribute($model, $key, json_last_error_msg());
    }

    /**
     * Two stored texts are one value when they hold the same set in the same form. The same credential encrypted twice is two texts and no
     * change; a plain credential about to be encrypted is a change, or a save would leave it in plain text.
     */
    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        $credentials = app(StoredCredentials::class);

        return $credentials->decode(text: $firstValue) === $credentials->decode(text: $secondValue)
            && $credentials->stateOf(set: $credentials->asStored(text: $firstValue)) === $credentials->stateOf(set: $credentials->asStored(text: $secondValue));
    }

    /** @param array<string, mixed> $attributes */
    private function gatewayOf(array $attributes): ?string
    {
        return is_string($attributes['key_name'] ?? null) ? $attributes['key_name'] : null;
    }
}
