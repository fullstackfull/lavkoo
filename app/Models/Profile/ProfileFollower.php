<?php

namespace App\Models\Profile;

use Illuminate\Database\Eloquent\Model;

/**
 * A customer who follows a person without a shop.
 *
 * @property int $id
 * @property int $profile_id
 * @property int $user_id
 */
class ProfileFollower extends Model
{
    protected $fillable = ['profile_id', 'user_id'];

    protected $casts = ['profile_id' => 'integer', 'user_id' => 'integer'];
}
