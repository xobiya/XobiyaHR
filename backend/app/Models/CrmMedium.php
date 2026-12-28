<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmMedium extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'crm_mediums';

    protected $fillable = ['company_id', 'name', 'code', 'description', 'active'];

    protected $casts = ['active' => 'boolean'];
}
