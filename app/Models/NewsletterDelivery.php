<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One person, one issue of one shop's newsletter: written before the message leaves, and completed when the mail server has taken it or has not.
 *
 * `sent_at` is a message the server took. `failed_at` is one that raised an error, which may be before the server had it or after. A row with
 * neither was begun by a run that is still going or that died, and nobody can say which side of the send it died on.
 */
class NewsletterDelivery extends Model
{
    public const TABLE = 'newsletter_deliveries';

    protected $table = self::TABLE;

    public $timestamps = false;

    protected $fillable = [
        'market',
        'issue',
        'subject_hash',
        'claimed_at',
        'sent_at',
        'failed_at',
    ];

    protected $casts = [
        'claimed_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];
}
