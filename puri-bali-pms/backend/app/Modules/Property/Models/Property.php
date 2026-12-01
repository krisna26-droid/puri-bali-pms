<?php

namespace App\Modules\Property\Models;

use Illuminate\Database\Eloquent\Model;

class Property extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'organization_id', 'code', 'slug', 'name', 'timezone',
        'default_currency', 'current_business_date', 'check_in_time', 'check_out_time', 'status',
    ];
}
