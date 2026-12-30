<?php

namespace Modules\AI\app\Models;

use App\Services\Settings\StoredCredentials;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Class AISetting
 *
 * @property int $id
 * @property string $ai_name
 * @property string|null $base_url
 * @property string|null $api_key
 * @property string|null $organization_id
 * @property int|null $generate_limit
 * @property int|null $image_upload_limit
 * @property int|null $customer_generate_limit
 * @property int|null $customer_image_upload_limit
 * @property string|null $model
 * @property float|string|null $temperature
 * @property array|string|null $settings
 * @property int $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AISetting extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'ai_settings';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'ai_name',
        'base_url',
        'api_key',
        'organization_id',
        'generate_limit',
        'image_upload_limit',
        'customer_generate_limit',
        'customer_image_upload_limit',
        'model',
        'temperature',
        'settings',
        'status',
    ];

    protected $casts = ['temperature' => 'float'];

    /** The key of the provider, readable in whichever form the shop keeps it. */
    public function getApiKeyAttribute(?string $value): ?string
    {
        return $value === null ? null : app(StoredCredentials::class)->opened(text: $value, named: 'ai_settings');
    }

    public function setApiKeyAttribute(?string $value): void
    {
        $credentials = app(StoredCredentials::class);
        $kept = $value === null ? null : $credentials->sealed(text: $value, named: 'ai_settings');
        $stored = $this->getRawOriginal('api_key');
        $this->attributes['api_key'] = is_string($stored) && $kept !== null && $credentials->isTheSame(stored: $stored, asked: $kept) ? $stored : $kept;
    }
}
