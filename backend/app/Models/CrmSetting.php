<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CrmSetting extends Model
{
    use CompanyScoped, HasFactory;

    protected $table = 'crm_settings';
    protected $fillable = [
        'company_id', 'key', 'value', 'is_config',
    ];

    protected $casts = [
        'is_config' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo('App\Models\Company');
    }
}