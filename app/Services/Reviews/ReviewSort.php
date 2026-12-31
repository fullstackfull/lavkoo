<?php

namespace App\Services\Reviews;

use Illuminate\Database\Eloquent\Builder;

/** In which order the reviews of a product are read. */
enum ReviewSort: string
{
    case Newest = 'newest';
    case MostStars = 'most_stars';
    case FewestStars = 'fewest_stars';
    case WithPhotos = 'with_photos';

    public static function asked(mixed $sort): self
    {
        return self::tryFrom(is_string($sort) ? $sort : '') ?? self::Newest;
    }

    public function name(): string
    {
        return translate(match ($this) {
            self::Newest => 'newest_first',
            self::MostStars => 'most_stars_first',
            self::FewestStars => 'fewest_stars_first',
            self::WithPhotos => 'with_photos_first',
        });
    }

    /** Puts its order before whatever order the list has; the newest first where two are alike. */
    public function applyTo(Builder $reviews): Builder
    {
        return match ($this) {
            self::Newest => $reviews,
            self::MostStars => $reviews->orderByDesc('rating'),
            self::FewestStars => $reviews->orderBy('rating'),
            self::WithPhotos => $reviews->orderByRaw("CASE WHEN attachment IS NULL OR attachment IN ('', '[]', 'null') THEN 1 ELSE 0 END"),
        };
    }
}
