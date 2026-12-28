<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmLead extends Model
{
    use CompanyScoped, HasFactory, SoftDeletes;

    protected $table = 'crm_leads';

    protected $fillable = [
        'company_id', 'reference', 'user_id', 'team_id', 'partner_id', 'partner_name',
        'industry', 'currency_code', 'name', 'type', 'status', 'stage_id',
        'expected_revenue', 'weighted_revenue', 'prorated_revenue', 'recurring_revenue',
        'recurring_plan_id', 'probability', 'probability_manual',
        'automated_probability', 'is_automated_probability', 'won_status',
        'lost_reason_id', 'priority', 'source', 'medium', 'campaign',
        'source_id', 'medium_id', 'campaign_id', 'referrer', 'phone', 'email',
        'phone_state', 'email_state', 'description', 'contact_name', 'function',
        'website', 'lang_id', 'address_line1', 'address_line2', 'city',
        'state_region', 'postal_code', 'country', 'day_open', 'day_close',
        'date_open', 'date_closed', 'date_conversion', 'date_deadline',
        'date_last_stage_update', 'last_contact_at', 'next_activity_at',
        'archived_at', 'active', 'created_by', 'updated_by', 'converted_from_id',
    ];

    protected $casts = [
        'is_automated_probability' => 'boolean',
        'probability_manual' => 'boolean',
        'active' => 'boolean',
        'probability' => 'decimal:2',
        'automated_probability' => 'decimal:2',
        'expected_revenue' => 'decimal:2',
        'weighted_revenue' => 'decimal:2',
        'prorated_revenue' => 'decimal:2',
        'recurring_revenue' => 'decimal:2',
        'date_open' => 'datetime',
        'date_closed' => 'datetime',
        'date_conversion' => 'datetime',
        'date_deadline' => 'date',
        'date_last_stage_update' => 'datetime',
        'last_contact_at' => 'datetime',
        'next_activity_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(CrmTeam::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(CrmStage::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(ResPartner::class, 'partner_id');
    }

    public function lostReason(): BelongsTo
    {
        return $this->belongsTo(CrmLostReason::class, 'lost_reason_id');
    }

    public function recurringPlan(): BelongsTo
    {
        return $this->belongsTo(CrmRecurringPlan::class, 'recurring_plan_id');
    }

    public function utmSource(): BelongsTo
    {
        return $this->belongsTo(CrmSource::class, 'source_id');
    }

    public function utmMedium(): BelongsTo
    {
        return $this->belongsTo(CrmMedium::class, 'medium_id');
    }

    public function utmCampaign(): BelongsTo
    {
        return $this->belongsTo(CrmCampaign::class, 'campaign_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class, 'lead_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CrmNote::class, 'lead_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(CrmAttachment::class, 'lead_id');
    }

    public function stageHistories(): HasMany
    {
        return $this->hasMany(CrmStageHistory::class, 'lead_id');
    }

    public function assignmentHistories(): HasMany
    {
        return $this->hasMany(CrmAssignmentHistory::class, 'lead_id');
    }

    public function conversion(): HasOne
    {
        return $this->hasOne(CrmLeadConversion::class, 'source_lead_id');
    }

    public function quotationLinks(): HasMany
    {
        return $this->hasMany(CrmQuotationLink::class, 'opportunity_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(CrmTag::class, 'crm_lead_tag', 'lead_id', 'tag_id');
    }
}
