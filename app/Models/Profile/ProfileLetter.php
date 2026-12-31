<?php

namespace App\Models\Profile;

use Illuminate\Database\Eloquent\Model;

/**
 * That somebody who looks after a page was written to about something, once.
 *
 * @property int $id
 * @property int $member_id
 * @property string $kind
 * @property string $about
 */
class ProfileLetter extends Model
{
    protected $fillable = ['member_id', 'kind', 'about'];

    protected $casts = ['member_id' => 'integer'];
}
