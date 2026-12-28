<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmStageHistory extends Model
{
    use CompanyScoped;

    protected $table = 'crm_stage_histories';

    protected $fillable = [
        'company_id', 'lead_id', 'from_stage_id', 'to_stage_id',
        'from_probability', 'to_probability', 'changed_by', 'reason', 'occurred_at',
    ];

    protected $casts = [
        'from_probability' => 'decimal:2',
        'to_probability' => 'decimal:2',
        'occurred_at' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }

    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(CrmStage::class, 'from_stage_id');
    }

    public function toStage(): BelongsTo
    {
        return $this->belongsTo(CrmStage::class, 'to_stage_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
