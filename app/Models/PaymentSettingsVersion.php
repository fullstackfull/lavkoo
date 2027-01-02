<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One version of the settings payments are chosen by. It holds no secret: an account is named by its number.
 *
 * @property int|null $number given when it is published
 * @property string $state
 * @property int $based_on the version in force when it was written
 * @property int $revision counts the saves of a draft
 * @property array{assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>} $document
 */
class PaymentSettingsVersion extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const DISCARDED = 'discarded';

    protected $table = 'payment_settings_versions';

    protected $guarded = ['id'];

    protected $casts = ['number' => 'integer', 'based_on' => 'integer', 'revision' => 'integer', 'document' => 'array', 'back_to' => 'integer', 'published_at' => 'datetime'];
}
