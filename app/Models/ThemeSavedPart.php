<?php

namespace App\Models;

use App\Models\Concerns\HoldsShippedPictures;
use Illuminate\Database\Eloquent\Model;

/** Sections kept in Theme Studio to be used again. See the migration that creates the table. */
class ThemeSavedPart extends Model
{
    use HoldsShippedPictures;

    public const SECTION = 'section';

    public const PAGE = 'page';

    protected $fillable = ['kind', 'name', 'page', 'storefront_country', 'sections', 'created_by'];

    protected $casts = ['sections' => 'array', 'created_by' => 'integer'];
}
