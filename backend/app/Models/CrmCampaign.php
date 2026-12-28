<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmCampaign extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'crm_campaigns';

    protected $fillable = [
        'company_id', 'name', 'code', 'source_id', 'budget',
        'starts_at', 'ends_at', 'description', 'active',
    ];

    protected $casts = [
        'budget' => 'decimal:2',
        'starts_at' => 'date',
        'ends_at' => 'date',
        'active' => 'boolean',
    ];

    public function source(): BelongsTo
    {
        return $this->belongsTo(CrmSource::class, 'source_id');
    }
}
