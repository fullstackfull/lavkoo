<?php

namespace App\Models;

use App\Services\Localization\WordsInLanguages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing a shop tells of its products in a field of its own, such as the ingredients or the skin type.
 *
 * @property int $id
 * @property array<string, string> $names by language
 * @property string $kind
 * @property list<int>|null $category_ids the departments it is asked for in; null for all
 * @property bool $may_narrow
 * @property bool $is_on
 * @property int $place
 */
class ProductFact extends Model
{
    public const WORDS = 'words';
    public const CHOICES = 'choices';

    protected $fillable = ['names', 'kind', 'category_ids', 'may_narrow', 'is_on', 'place'];

    protected $casts = [
        'names' => 'array',
        'category_ids' => 'array',
        'may_narrow' => 'boolean',
        'is_on' => 'boolean',
        'place' => 'integer',
    ];

    public function choices(): HasMany
    {
        return $this->hasMany(ProductFactChoice::class)->orderBy('place')->orderBy('id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProductFactValue::class);
    }

    public function hasChoices(): bool
    {
        return $this->kind === self::CHOICES;
    }

    public function isToldIn(int|string|null $categoryId): bool
    {
        return empty($this->category_ids) || in_array((int) $categoryId, $this->category_ids, true);
    }

    public function told(): string
    {
        return WordsInLanguages::told(words: $this->names);
    }
}
