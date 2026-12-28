<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmAssignmentRule extends Model
{
    use CompanyScoped;

    protected $table = 'crm_assignment_rules';

    protected $fillable = [
        'company_id', 'name', 'team_id', 'source_id', 'campaign_id',
        'medium_id', 'country', 'max_leads_per_user', 'priority',
        'assignment_mode', 'active',
    ];

    protected $casts = [
        'max_leads_per_user' => 'integer',
        'priority' => 'integer',
        'active' => 'boolean',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(CrmTeam::class, 'team_id');
    }
}
