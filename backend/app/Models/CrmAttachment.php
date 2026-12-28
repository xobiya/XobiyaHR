<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmAttachment extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'crm_attachments';

    protected $fillable = [
        'company_id', 'lead_id', 'partner_id', 'note_id',
        'original_name', 'stored_name', 'mime_type', 'size_bytes', 'uploaded_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(ResPartner::class, 'partner_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
