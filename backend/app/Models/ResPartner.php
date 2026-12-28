<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ResPartner extends Model
{
    use CompanyScoped, HasFactory, SoftDeletes;

    protected $table = 'res_partners';

    protected $fillable = [
        'company_id', 'parent_id', 'name', 'email', 'phone', 'type',
        'is_company', 'contact_type', 'is_customer', 'is_vendor',
        'email_normalized', 'phone_normalized', 'name_normalized',
        'industry', 'customer_category', 'function', 'website',
        'currency_code', 'salesperson_id', 'billing_address',
        'shipping_address', 'city', 'state_region', 'postal_code',
        'country', 'notes', 'active', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'is_company' => 'boolean',
        'is_customer' => 'boolean',
        'is_vendor' => 'boolean',
        'active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (ResPartner $partner): void {
            $partner->email_normalized = $partner->email ? strtolower(trim($partner->email)) : null;
            $partner->phone_normalized = $partner->phone ? preg_replace('/[^0-9+]/', '', $partner->phone) : null;
            $partner->name_normalized = $partner->name ? strtolower(trim(preg_replace('/\s+/', ' ', $partner->name))) : null;
            $partner->contact_type = $partner->is_company ? 'company' : 'individual';
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(CrmLead::class, 'partner_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class, 'partner_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CrmNote::class, 'partner_id');
    }
}
