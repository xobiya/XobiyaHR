<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmActivityType extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'crm_activity_types';

    protected $fillable = [
        'company_id', 'name', 'category', 'color', 'default_duration_minutes', 'active',
    ];

    protected $casts = [
        'default_duration_minutes' => 'integer',
        'active' => 'boolean',
    ];
}
