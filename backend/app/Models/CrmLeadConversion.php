<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmLeadConversion extends Model
{
    use CompanyScoped;

    protected $table = 'crm_lead_conversions';

    protected $fillable = [
        'company_id', 'source_lead_id', 'opportunity_id', 'partner_id',
        'contact_id', 'from_user_id', 'to_user_id', 'from_team_id',
        'to_team_id', 'converted_by', 'notes', 'converted_at',
    ];

    protected $casts = [
        'converted_at' => 'datetime',
    ];

    public function sourceLead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'source_lead_id');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'opportunity_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(ResPartner::class, 'partner_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ResPartner::class, 'contact_id');
    }

    public function convertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by');
    }
}
