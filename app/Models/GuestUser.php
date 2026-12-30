<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class GuestUser
 *
 * @package App\Models
 *
 * @property int $id
 * @property string|null $ip_address
 * @property string|null $fcm_token
 * @property string|null $secret_hash SHA-256 of the secret that proves a caller is this guest; null for a guest who was given none
 * @property string|null $read_back what a guest known by its number alone has just written ({@see \App\Services\Identity\WhatAGuestReadsBack})
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class GuestUser extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'ip_address',
        'fcm_token',
    ];

    /**
     * What an array or an answer built from this model never carries.
     *
     * @var array
     */
    protected $hidden = [
        'secret_hash', 'read_back',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'id' => 'integer',
        'ip_address' => 'string',
        'fcm_token' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
