<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmFollower extends Model
{
    use CompanyScoped;

    protected $table = 'crm_followers';

    protected $fillable = ['company_id', 'res_type', 'res_id', 'user_id', 'reason'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
