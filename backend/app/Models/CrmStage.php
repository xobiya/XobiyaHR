<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrmStage extends Model
{
    use CompanyScoped, HasFactory;

    protected $table = 'crm_stages';

    protected $fillable = [
        'company_id', 'name', 'sequence', 'probability', 'is_won',
        'rotting_threshold_days', 'fold', 'fold_opportunities', 'requirements', 'active',
    ];

    protected $casts = [
        'sequence' => 'integer',
        'probability' => 'decimal:2',
        'is_won' => 'boolean',
        'fold' => 'boolean',
        'fold_opportunities' => 'boolean',
        'active' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function teamRelations(): HasMany
    {
        return $this->hasMany(CrmStageTeam::class, 'stage_id');
    }

    public function teams()
    {
        return $this->belongsToMany(CrmTeam::class, 'crm_stage_team', 'stage_id', 'team_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(CrmLead::class, 'stage_id');
    }
}
