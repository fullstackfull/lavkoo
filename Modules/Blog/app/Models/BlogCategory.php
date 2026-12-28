<?php

namespace Modules\Blog\app\Models;

use App\Utils\RequestArea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\App;

class BlogCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'status',
        'click_count',
        'created_at',
        'updated_at',
    ];

    public function blogs(): HasMany
    {
        return $this->hasMany(Blog::class, 'category_id', 'id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    public function translations(): MorphMany
    {
        return $this->morphMany('Modules\Blog\app\Models\BlogTranslation', 'translation');
    }

    public function getNameAttribute($name): string|null
    {
        if (RequestArea::isPanel()) {
            return $name;
        }
        $translation = $this->translations()->where(['key' => 'name'])
            ->when(RequestArea::isApi(), function ($query) {
                return $query->where('locale', App::getLocale());
            })
            ->when(!RequestArea::isApi(), function ($query) {
                return $query->where('locale', getDefaultLanguage());
            })
            ->first();

        return $translation?->value ?? $name;
    }

    /** The panel edits the name as it is kept; a list of categories calls each as the person who reads it does. */
    public function nameForItsReaders(): string
    {
        $language = getDefaultLanguage();
        $translated = $language === 'en' ? null : $this->translations->where('key', 'name')->firstWhere('locale', $language)?->value;

        return (string) ($translated ?: $this->name);
    }

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('translate', function (Builder $builder) {
            $builder->with(['translations' => function ($query) {
                if (RequestArea::isApi()) {
                    return $query->where('locale', App::getLocale());
                } else {
                    return $query->where('locale', getDefaultLanguage());
                }
            }]);
        });
    }
}
