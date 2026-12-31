<?php

namespace App\Models\Profile;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * The settings of another shop as a file brought them. Until somebody agrees nothing here has changed.
 *
 * @property int $id
 * @property string $called
 * @property array{holds: array<string, array<string, mixed>>, agreements: list<array<string, mixed>>, left_out: list<string>} $content
 * @property array<string, array<string, mixed>>|null $before
 * @property array<string, array<string, mixed>>|null $after
 * @property Carbon|null $agreed_at
 * @property Carbon|null $taken_back_at
 */
class ProfileSettingFile extends Model
{
    protected $fillable = ['called', 'content', 'before', 'after', 'brought_by', 'agreed_at', 'agreed_by', 'taken_back_at', 'taken_back_by'];

    protected $casts = ['content' => 'array', 'before' => 'array', 'after' => 'array', 'agreed_at' => 'datetime', 'taken_back_at' => 'datetime'];

    public function isWaiting(): bool
    {
        return $this->agreed_at === null;
    }

    public function isInForce(): bool
    {
        return $this->agreed_at !== null && $this->taken_back_at === null;
    }
}
