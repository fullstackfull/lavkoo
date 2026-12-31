<?php

namespace App\Models;

use App\Services\Localization\WordsInLanguages;
use Illuminate\Database\Eloquent\Model;

/**
 * One answer a fact of the products can have, such as "dry" for the skin type.
 *
 * @property int $id
 * @property int $product_fact_id
 * @property array<string, string> $names by language
 * @property int $place
 */
class ProductFactChoice extends Model
{
    protected $fillable = ['product_fact_id', 'names', 'place'];

    protected $casts = [
        'product_fact_id' => 'integer',
        'names' => 'array',
        'place' => 'integer',
    ];

    public function told(): string
    {
        return WordsInLanguages::told(words: $this->names);
    }
}
