<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmTeam extends Model
{
    use CompanyScoped, HasFactory, SoftDeletes;

    protected $table = 'crm_teams';

    protected $fillable = [
        'company_id', 'name', 'alias_name', 'leader_id', 'use_leads', 'use_opportunities',
        'assignment_max', 'assignment_domain', 'assignment_domain_preferred',
        'assignment_optout', 'assignment_enabled', 'active',
    ];

    protected $casts = [
        'use_leads' => 'boolean',
        'use_opportunities' => 'boolean',
        'assignment_optout' => 'boolean',
        'assignment_enabled' => 'boolean',
        'active' => 'boolean',
        'assignment_max' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CrmTeamMember::class, 'team_id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(CrmTeamTarget::class, 'team_id');
    }

    public function stageTeamRelations(): HasMany
    {
        return $this->hasMany(CrmStageTeam::class, 'team_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(CrmLead::class, 'team_id');
    }
}
