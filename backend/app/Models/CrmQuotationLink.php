<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmQuotationLink extends Model
{
    use CompanyScoped;

    protected $table = 'crm_quotation_links';

    protected $fillable = [
        'company_id', 'opportunity_id', 'partner_id', 'sales_order_id',
        'quotation_number', 'amount', 'status', 'linked_by', 'linked_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'linked_at' => 'datetime',
    ];

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'opportunity_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(ResPartner::class, 'partner_id');
    }

    public function linkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }
}
