<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['id', 'code', 'name', 'scope_level', 'is_system', 'description'];
}
