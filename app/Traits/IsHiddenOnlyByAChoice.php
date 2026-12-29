<?php

namespace App\Traits;

use App\Services\Seo\RulesForSearchEngines;
use Illuminate\Database\Eloquent\Builder;

/**
 * Until December 2026 every save that did not carry the word "index" was kept as "noindex", so the word alone does not tell that somebody asked for it.
 * Whoever hides a page sets the further rules with it, because the form of the panel and the seller app tick them all, and the misreading left them
 * empty. A row counts as hidden where none of them is empty; {@see RulesForSearchEngines::sentIn()} leaves none empty on a page that is hidden since.
 */
trait IsHiddenOnlyByAChoice
{
    private const SET_BY_WHOEVER_HIDES = ['no_follow', 'no_image_index', 'no_archive'];

    public function getIndexAttribute(?string $kept): ?string
    {
        $empty = array_filter(self::SET_BY_WHOEVER_HIDES, fn (string $rule): bool => ($this->attributes[$rule] ?? '') === '');

        return $kept === RulesForSearchEngines::HIDDEN && $empty !== [] ? '' : $kept;
    }

    public function scopeHiddenByAChoice(Builder $query): Builder
    {
        return $query->where('index', RulesForSearchEngines::HIDDEN)->where(static function (Builder $rules): void {
            foreach (self::SET_BY_WHOEVER_HIDES as $rule) {
                $rules->where($rule, '!=', '');
            }
        });
    }
}
