<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

/**
 * A department or a brand of an old list may have no word for its address, and no address can be made of nothing: the menu names every department, so
 * one such row stopped every page of the shop. It is led to by its number, written with a sign that no word made of a name can hold.
 */
trait LedToByItsWordOrItsNumber
{
    private const BEFORE_A_NUMBER = 'id_';

    /** What stands for the row in the address of its page. */
    public function wordInItsAddress(): string
    {
        return filled($this->slug) ? (string) $this->slug : self::BEFORE_A_NUMBER . $this->getKey();
    }

    /** The row an address leads to. A number goes on leading there after the row was given a word. */
    public function scopeLedToBy(Builder $query, string $word): Builder
    {
        $number = str_starts_with($word, self::BEFORE_A_NUMBER) ? substr($word, strlen(self::BEFORE_A_NUMBER)) : '';

        return ctype_digit($number) ? $query->whereKey((int) $number) : $query->where($this->qualifyColumn('slug'), $word);
    }
}
