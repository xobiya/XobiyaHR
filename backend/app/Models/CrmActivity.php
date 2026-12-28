<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmActivity extends Model
{
    use CompanyScoped, HasFactory, SoftDeletes;

    protected $table = 'crm_activities';

    protected $fillable = [
        'company_id', 'lead_id', 'partner_id', 'activity_type_id',
        'activity_type', 'summary', 'description', 'status', 'priority',
        'scheduled_start', 'scheduled_end', 'due_at', 'reminder_at',
        'completed_at', 'completed_by', 'outcome', 'rescheduled_from',
        'is_all_day', 'location', 'attendees', 'reminder', 'is_private',
        'user_id', 'created_by',
    ];

    protected $casts = [
        'is_all_day' => 'boolean',
        'is_private' => 'boolean',
        'scheduled_start' => 'datetime',
        'scheduled_end' => 'datetime',
        'due_at' => 'datetime',
        'reminder_at' => 'datetime',
        'completed_at' => 'datetime',
        'rescheduled_from' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(ResPartner::class, 'partner_id');
    }

    public function activityType(): BelongsTo
    {
        return $this->belongsTo(CrmActivityType::class, 'activity_type_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
