<?php

namespace App\Services\Crm;

use App\Models\CrmLead;
use App\Models\ResPartner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manages the shared res_partners customer/company and individual contact hierarchy,
 * including duplicate prevention and cross-module related records.
 */
class CrmPartnerService
{
    public static function normalizeEmail(?string $email): ?string
    {
        if (! $email) {
            return null;
        }

        $trimmed = strtolower(trim($email));

        return $trimmed !== '' ? $trimmed : null;
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        $digits = preg_replace('/[^0-9+]/', '', $phone);

        return $digits !== '' ? $digits : null;
    }

    public static function normalizeName(?string $name): ?string
    {
        if (! $name) {
            return null;
        }

        $clean = strtolower(trim((string) preg_replace('/\s+/', ' ', $name)));

        return $clean !== '' ? $clean : null;
    }

    public function findDuplicate(int $companyId, ?string $email, ?string $phone, ?string $name = null, ?bool $isCompany = null, ?int $excludeId = null): ?ResPartner
    {
        $emailNorm = self::normalizeEmail($email);
        $phoneNorm = self::normalizePhone($phone);
        $nameNorm = self::normalizeName($name);

        if (! $emailNorm && ! $phoneNorm && ! $nameNorm) {
            return null;
        }

        $query = ResPartner::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->when($isCompany !== null, fn ($q) => $q->where('is_company', $isCompany));

        return $query->where(function ($q) use ($emailNorm, $phoneNorm, $nameNorm, $isCompany): void {
            if ($emailNorm) {
                $q->orWhere('email_normalized', $emailNorm);
            }
            if ($phoneNorm) {
                $q->orWhere('phone_normalized', $phoneNorm);
            }
            if ($nameNorm && $isCompany === true) {
                $q->orWhere('name_normalized', $nameNorm);
            }
        })->first();
    }

    /**
     * Resolve an existing customer/contact or create a company + contact hierarchy
     * during lead conversion, preventing duplicate partners.
     *
     * @return array{partner: ?ResPartner, contact: ?ResPartner}
     */
    public function resolveOrCreateForLead(CrmLead $lead, array $payload = [], ?int $actorId = null): array
    {
        $companyId = (int) $lead->company_id;

        if (! empty($payload['partner_id'])) {
            $existing = ResPartner::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->findOrFail((int) $payload['partner_id']);

            if ($existing->is_company) {
                $contact = $this->resolveOrCreateIndividual($companyId, $existing->id, $lead, $payload, $actorId);
                self::syncLegacyContact($existing);
                if ($contact) {
                    self::syncLegacyContact($contact);
                }

                return ['partner' => $existing, 'contact' => $contact];
            }

            $parent = $existing->parent_id
                ? ResPartner::withoutGlobalScopes()->where('company_id', $companyId)->find($existing->parent_id)
                : null;

            return ['partner' => $parent ?? $existing, 'contact' => $existing];
        }

        if ($lead->partner_id) {
            $existing = ResPartner::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->find($lead->partner_id);
            if ($existing) {
                self::syncLegacyContact($existing);

                return ['partner' => $existing, 'contact' => $existing->is_company ? null : $existing];
            }
        }

        $companyName = $payload['partner_name'] ?? $lead->partner_name;
        $companyPartner = null;

        if ($companyName) {
            $companyPartner = $this->findDuplicate($companyId, $lead->email, $lead->phone, $companyName, true);
            if (! $companyPartner) {
                $companyPartner = ResPartner::withoutGlobalScopes()->create([
                    'company_id' => $companyId,
                    'name' => $companyName,
                    'email' => $lead->email,
                    'phone' => $lead->phone,
                    'website' => $lead->website,
                    'industry' => $lead->industry,
                    'billing_address' => $lead->address_line1,
                    'city' => $lead->city,
                    'state_region' => $lead->state_region,
                    'postal_code' => $lead->postal_code,
                    'country' => $lead->country ?? 'Ethiopia',
                    'currency_code' => $lead->currency_code ?? 'ETB',
                    'type' => 'customer',
                    'is_company' => true,
                    'is_customer' => true,
                    'salesperson_id' => $payload['user_id'] ?? $lead->user_id,
                    'active' => true,
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]);
            }
        }

        $contact = $this->resolveOrCreateIndividual($companyId, $companyPartner?->id, $lead, $payload, $actorId);

        if ($companyPartner) {
            self::syncLegacyContact($companyPartner);
        }
        if ($contact) {
            self::syncLegacyContact($contact);
        }

        return [
            'partner' => $companyPartner ?? $contact,
            'contact' => $contact,
        ];
    }

    private function resolveOrCreateIndividual(
        int $companyId,
        ?int $parentId,
        CrmLead $lead,
        array $payload,
        ?int $actorId
    ): ?ResPartner {
        $contactName = $payload['contact_name'] ?? $lead->contact_name;
        if (! $contactName && ! $lead->email && ! $lead->phone) {
            return null;
        }

        $existing = $this->findDuplicate($companyId, $lead->email, $lead->phone, $contactName, false);
        if ($existing) {
            if ($parentId && ! $existing->parent_id) {
                $existing->update(['parent_id' => $parentId, 'updated_by' => $actorId]);
            }

            return $existing;
        }

        return ResPartner::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'parent_id' => $parentId,
            'name' => $contactName ?: ($lead->partner_name ?: $lead->name),
            'email' => $lead->email,
            'phone' => $lead->phone,
            'function' => $lead->function,
            'city' => $lead->city,
            'country' => $lead->country ?? 'Ethiopia',
            'type' => 'contact',
            'is_company' => false,
            'is_customer' => true,
            'salesperson_id' => $payload['user_id'] ?? $lead->user_id,
            'active' => true,
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);
    }

    /**
     * Sync a CRM partner to the legacy contacts.contacts table so Sales,
     * Purchase and Accounting modules can reference the same customer record.
     * Only partners with an email can be synced (contacts.email is NOT NULL UNIQUE).
     */
    public static function syncLegacyContact(ResPartner $partner): ?int
    {
        if (! Schema::hasTable('contacts') || ! $partner->email) {
            return null;
        }

        $existing = DB::table('contacts')->where('email', $partner->email)->first();
        if ($existing) {
            $updates = [];
            foreach (['phone' => 'phone', 'city' => 'city', 'state_region' => 'state_region',
                      'postal_code' => 'postal_code', 'country' => 'country',
                      'address_line1' => 'billing_address'] as $contactCol => $partnerCol) {
                if (empty($existing->{$contactCol}) && ! empty($partner->{$partnerCol})) {
                    $updates[$contactCol] = $partner->{$partnerCol};
                }
            }
            if ($updates) {
                DB::table('contacts')->where('id', $existing->id)->update($updates);
            }
            return (int) $existing->id;
        }

        return (int) DB::table('contacts')->insertGetId([
            'full_name' => $partner->name,
            'email' => $partner->email,
            'phone' => $partner->phone,
            'type' => $partner->is_company ? 'customer' : 'contact',
            'status' => 'active',
            'address_line1' => $partner->billing_address,
            'city' => $partner->city,
            'state_region' => $partner->state_region,
            'postal_code' => $partner->postal_code,
            'country' => $partner->country ?? 'Ethiopia',
            'notes' => $partner->notes,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Aggregate related CRM, Sales, and Invoice records for a customer.
     */
    public function relatedRecords(ResPartner $partner): array
    {
        $companyId = (int) $partner->company_id;
        $childIds = ResPartner::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('parent_id', $partner->id)
            ->pluck('id')
            ->all();

        $partnerIds = array_values(array_unique(array_merge([$partner->id], $childIds)));

        $leads = CrmLead::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereIn('partner_id', $partnerIds)
            ->with(['stage', 'user'])
            ->latest()
            ->get();

        // Legacy Sales/Invoices tables link to contacts.contacts by email; resolve
        // shared customer IDs through that bridge without assuming company columns.
        $contactIds = Schema::hasTable('contacts')
            ? DB::table('contacts')
                ->whereIn('email', array_filter(array_unique(array_map(
                    fn (ResPartner $p) => $p->email,
                    ResPartner::withoutGlobalScopes()->whereIn('id', $partnerIds)->get()->all()
                ))))
                ->pluck('id')->all()
            : [];

        $salesOrders = (Schema::hasTable('sales') && Schema::hasColumn('sales', 'contact_id') && $contactIds)
            ? DB::table('sales')->whereIn('contact_id', $contactIds)->orderByDesc('id')->limit(25)->get()
            : collect();

        $invoices = (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'contact_id') && $contactIds)
            ? DB::table('invoices')->whereIn('contact_id', $contactIds)->orderByDesc('id')->limit(25)->get()
            : collect();

        return [
            'contacts' => $partner->contacts()->get(),
            'leads' => $leads->where('type', 'lead')->values(),
            'opportunities' => $leads->where('type', 'opportunity')->values(),
            'activities' => $partner->activities()->with(['user', 'activityType'])->latest()->limit(25)->get(),
            'notes' => $partner->notes()->with('author')->latest()->limit(25)->get(),
            'sales_orders' => $salesOrders,
            'invoices' => $invoices,
        ];
    }
}
