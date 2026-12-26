<?php

namespace App\Models;

use App\Models\Concerns\HoldsShippedPictures;
use App\Services\Theme\PublishValidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A versioned snapshot of a theme's configuration. Lifecycle: draft -> published -> archived.
 */
class ThemeVersion extends Model
{
    use HoldsShippedPictures;

    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED  = 'archived';

    protected $fillable = [
        'theme_id', 'label', 'change_note', 'status', 'published_channel', 'settings', 'based_on_version_id', 'published_at',
        'publish_at', 'scheduled_channel', 'revision', 'checksum',
    ];

    protected $casts = [
        'settings'     => 'array',
        'published_at' => 'datetime',
        'publish_at'   => 'datetime',
        'revision'     => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(static fn (self $version) => PublishValidator::forget($version->id));
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(ThemeSection::class)->orderBy('sort_order');
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    /** The website, as a value of `published_channel` (F-02). Null on the column means BOTH, which is what every version means today. */
    public const CHANNEL_WEB = 'web';

    /** The apps. */
    public const CHANNEL_APP = 'app';

    public const CHANNELS = [self::CHANNEL_WEB, self::CHANNEL_APP];

    /**
     * The versions that are live for one channel: those published FOR it, and those published for both.
     *
     * Asked only where `gcc.theme.publish_per_channel` is on; with it off the column is ignored and `published()` is the whole answer, so
     * a platform that has never switched it on resolves exactly the version it resolves today.
     */
    public function scopeLiveFor(Builder $query, string $channel): Builder
    {
        return $query->published()->where(function (Builder $live) use ($channel): void {
            $live->whereNull('published_channel');

            if (in_array($channel, self::CHANNELS, true)) {
                $live->orWhere('published_channel', $channel);
            }
        })
            // A channel's own version wins over the one published for both: `order by published_channel is null` puts the specific first.
            ->orderByRaw('case when published_channel is null then 1 else 0 end');
    }

    /**
     * Drafts whose scheduled moment has arrived.
     *
     * Scoped to drafts on purpose: publishing archives the previous version, so a version that has
     * already gone live must never be picked up again by a schedule nobody cleared.
     */
    public function scopeDueToPublish(Builder $query): Builder
    {
        return $query->draft()
            ->whereNotNull('publish_at')
            ->where('publish_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /** Whether this version is waiting for a moment that has not come yet. */
    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_DRAFT && $this->publish_at !== null;
    }
}
