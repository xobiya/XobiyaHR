<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmTeamTarget extends Model
{
    use CompanyScoped;

    protected $table = 'crm_team_targets';

    protected $fillable = [
        'company_id', 'team_id', 'period_start', 'period_end',
        'revenue_target', 'leads_target', 'won_target', 'notes',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'revenue_target' => 'decimal:2',
        'leads_target' => 'integer',
        'won_target' => 'integer',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(CrmTeam::class, 'team_id');
    }
}
