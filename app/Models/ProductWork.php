<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One piece of work on many products at once: what was asked, how far it is, and whose it is. */
class ProductWork extends Model
{
    public const PRICE = 'price';
    public const STOCK = 'stock';
    public const SHEET = 'sheet';

    /** A sheet that was read and shows what it would do; nothing is done before a person says so. */
    public const SEEN = 'seen';

    public const WAITING = 'waiting';
    public const WORKING = 'working';
    public const FINISHED = 'finished';
    public const TAKING_BACK = 'taking_back';
    public const TAKEN_BACK = 'taken_back';

    /** While it is one of these there is something left to do. */
    public const OPEN = [self::WAITING, self::WORKING, self::TAKING_BACK];

    /** Among the settings: why nothing more was done of it before its end. */
    public const STOPPED_BECAUSE = 'stopped_because';

    protected $fillable = ['kind', 'state', 'admin_id', 'seller_id', 'by_name', 'settings', 'total', 'done', 'refused', 'finished_at'];

    protected $casts = [
        'admin_id' => 'integer', 'seller_id' => 'integer', 'settings' => 'array',
        'total' => 'integer', 'done' => 'integer', 'refused' => 'integer', 'finished_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(ProductWorkLine::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function whyItStopped(): ?string
    {
        return $this->settings[self::STOPPED_BECAUSE] ?? null;
    }

    public function canBeTakenBack(): bool
    {
        return $this->state === self::FINISHED && $this->kind !== self::SHEET && $this->done > 0;
    }

    /** How much of a hundred is behind it. */
    public function progress(): int
    {
        $isBack = $this->state === self::TAKING_BACK;
        $all = $isBack ? $this->done : $this->total;
        $behind = $isBack ? $this->lines()->whereIn('state', [ProductWorkLine::TAKEN_BACK, ProductWorkLine::KEPT])->count() : $this->done + $this->refused;

        return $all === 0 ? 100 : (int) floor($behind / $all * 100);
    }
}
