<?php

namespace App\Modules\Identity\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'organization_id', 'full_name', 'email', 'password',
        'status', 'mfa_enabled', 'last_login_at', 'deactivated_at',
    ];

    protected $hidden = ['password', 'mfa_secret_encrypted'];

    protected $casts = [
        'mfa_enabled' => 'boolean',
        'last_login_at' => 'datetime',
        'deactivated_at' => 'datetime',
    ];
}
