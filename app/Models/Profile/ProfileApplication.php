<?php

namespace App\Models\Profile;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody who asks for a page of their own, until the shop has answered.
 *
 * @property int $id
 * @property int $type_id
 * @property string $f_name
 * @property string $l_name
 * @property string $email
 * @property array<string, string>|null $networks
 * @property string|null $says
 * @property Carbon $created_at
 * @property-read ProfileType $type
 */
class ProfileApplication extends Model
{
    protected $fillable = ['type_id', 'f_name', 'l_name', 'email', 'networks', 'says'];

    protected $casts = ['type_id' => 'integer', 'networks' => 'array'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(ProfileType::class, 'type_id');
    }

    public function name(): string
    {
        return trim("$this->f_name $this->l_name");
    }
}
