<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the administration wrote to a group of customers.
 *
 * @property int $id
 * @property string $title
 * @property string $text
 * @property string|null $link
 * @property string $audience
 * @property string|null $market
 * @property list<string> $channels
 * @property string $status
 * @property Carbon|null $leaves_at
 * @property int $gathered_to
 * @property int|null $admin_id
 * @property Carbon $created_at
 */
class GroupMessage extends Model
{
    public const DRAFT = 'draft';
    public const SCHEDULED = 'scheduled';
    public const LEAVING = 'leaving';
    public const LEFT = 'left';
    public const STOPPED = 'stopped';

    protected $fillable = ['title', 'text', 'link', 'audience', 'market', 'channels', 'status', 'leaves_at', 'gathered_to', 'admin_id'];

    protected $attributes = ['status' => self::DRAFT, 'gathered_to' => 0];

    protected $casts = [
        'channels' => 'array',
        'leaves_at' => 'datetime',
        'gathered_to' => 'integer',
        'admin_id' => 'integer',
    ];

    public function isStillWritten(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function mayBeStopped(): bool
    {
        return in_array($this->status, [self::SCHEDULED, self::LEAVING, self::LEFT], true);
    }
}
