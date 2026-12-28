<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'code', 'currency_code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function modules(): HasMany
    {
        return $this->hasMany(CompanyModule::class);
    }
}
