<?php

namespace App\Services\Crm;

use App\Models\CrmLead;
use App\Models\CrmStage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Lead lifecycle, CRM-YYYY-#### reference generation, weighted revenue
 * calculation, duplicate detection, and CSV import/export.
 */
class CrmLeadService
{
    public function generateReference(int $companyId): string
    {
        $year = now()->format('Y');
        $prefix = "CRM-{$year}-";

        $latest = CrmLead::withoutGlobalScopes()
            ->withTrashed()
            ->where('company_id', $companyId)
            ->where('reference', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('reference');

        $nextNum = 1;
        if ($latest && preg_match('/CRM-\d{4}-(\d+)/', (string) $latest, $m)) {
            $nextNum = ((int) $m[1]) + 1;
        }

        do {
            $candidate = $prefix.str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $exists = CrmLead::withoutGlobalScopes()
                ->withTrashed()
                ->where('company_id', $companyId)
                ->where('reference', $candidate)
                ->exists();
            $nextNum++;
        } while ($exists);

        return $candidate;
    }

    /**
     * Recompute weighted_revenue = round(expected_revenue * probability / 100, 2)
     * and keep probability synced with stage unless manually overridden.
     */
    public function recalculate(CrmLead $lead, ?CrmStage $stage = null): CrmLead
    {
        if (! $lead->probability_manual && $lead->stage_id) {
            $stage = $stage ?? CrmStage::withoutGlobalScopes()
                ->where('company_id', $lead->company_id)
                ->find($lead->stage_id);
            if ($stage) {
                $lead->probability = (float) $stage->probability;
            }
        }

        $probability = max(0.0, min(100.0, (float) ($lead->probability ?? 0)));
        $expected = max(0.0, (float) ($lead->expected_revenue ?? 0));

        $lead->probability = round($probability, 2);
        $lead->weighted_revenue = round($expected * $probability / 100, 2);
        $lead->prorated_revenue = $lead->weighted_revenue;

        return $lead;
    }

    public function create(array $data, User $actor): CrmLead
    {
        $companyId = ($actor->is_super_admin && ! empty($data['company_id']))
            ? (int) $data['company_id']
            : (int) $actor->company_id;

        return DB::transaction(function () use ($data, $actor, $companyId): CrmLead {
            $tagIds = $data['tag_ids'] ?? null;
            unset($data['tag_ids']);

            $lead = new CrmLead($data);
            $lead->company_id = $companyId;
            $lead->reference = $data['reference'] ?? $this->generateReference($companyId);
            $lead->type = $data['type'] ?? 'lead';
            $lead->status = $data['status'] ?? 'new';
            $lead->active = $data['active'] ?? true;
            $lead->date_open = $data['date_open'] ?? now();
            $lead->created_by = $actor->id;
            $lead->updated_by = $actor->id;

            if (array_key_exists('probability', $data) && $data['probability'] !== null) {
                $lead->probability_manual = (bool) ($data['probability_manual'] ?? true);
            }

            if ($lead->stage_id) {
                $lead->date_last_stage_update = now();
            }

            $this->recalculate($lead);
            $lead->save();

            if (is_array($tagIds)) {
                $lead->tags()->sync($tagIds);
            }

            CrmAudit::log('lead_created', 'crm_lead', $lead->id, null, CrmAudit::snapshot($lead), $actor->id, $companyId);

            return $lead->fresh(['company', 'user', 'team', 'stage', 'partner', 'lostReason', 'recurringPlan', 'tags']);
        });
    }

    public function update(CrmLead $lead, array $data, User $actor): CrmLead
    {
        return DB::transaction(function () use ($lead, $data, $actor): CrmLead {
            $before = CrmAudit::snapshot($lead);
            $tagIds = $data['tag_ids'] ?? null;
            unset($data['tag_ids'], $data['company_id'], $data['reference']);

            if (array_key_exists('probability', $data) && $data['probability'] !== null && ! array_key_exists('stage_id', $data)) {
                $data['probability_manual'] = $data['probability_manual'] ?? true;
            }

            if (array_key_exists('stage_id', $data) && (int) $data['stage_id'] !== (int) $lead->stage_id) {
                $data['date_last_stage_update'] = now();
            }

            $lead->fill($data);
            $lead->updated_by = $actor->id;
            $this->recalculate($lead);
            $lead->save();

            if (is_array($tagIds)) {
                $lead->tags()->sync($tagIds);
            }

            CrmAudit::log('lead_updated', 'crm_lead', $lead->id, $before, CrmAudit::snapshot($lead), $actor->id, $lead->company_id);

            return $lead->fresh(['company', 'user', 'team', 'stage', 'partner', 'lostReason', 'recurringPlan', 'tags']);
        });
    }

    public function findDuplicates(int $companyId, ?string $email, ?string $phone, ?string $partnerName, ?int $excludeId = null)
    {
        $emailNorm = CrmPartnerService::normalizeEmail($email);
        $phoneNorm = CrmPartnerService::normalizePhone($phone);
        $nameNorm = CrmPartnerService::normalizeName($partnerName);

        if (! $emailNorm && ! $phoneNorm && ! $nameNorm) {
            return collect();
        }

        return CrmLead::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->where(function ($q) use ($emailNorm, $phoneNorm, $nameNorm): void {
                if ($emailNorm) {
                    $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$emailNorm]);
                }
                if ($phoneNorm) {
                    $q->orWhere('phone', 'like', '%'.substr($phoneNorm, -7).'%');
                }
                if ($nameNorm) {
                    $q->orWhereRaw('LOWER(TRIM(partner_name)) = ?', [$nameNorm]);
                }
            })
            ->with(['stage', 'user', 'team'])
            ->limit(20)
            ->get();
    }

    public function importCsv(UploadedFile $file, User $actor): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if (! $handle) {
            return ['created' => 0, 'skipped' => 0, 'errors' => ['Unable to read uploaded CSV file.']];
        }

        $headers = fgetcsv($handle);
        if (! is_array($headers)) {
            fclose($handle);

            return ['created' => 0, 'skipped' => 0, 'errors' => ['CSV file is empty.']];
        }

        $headers = array_map(static fn ($h) => strtolower(trim((string) $h)), $headers);
        $created = 0;
        $skipped = 0;
        $errors = [];
        $rowNum = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $rowNum++;
            if (count($row) !== count($headers)) {
                $skipped++;
                $errors[] = "Row {$rowNum}: column count mismatch.";
                continue;
            }
            $assoc = array_combine($headers, $row);
            $name = trim((string) ($assoc['name'] ?? ''));
            if ($name === '') {
                $skipped++;
                $errors[] = "Row {$rowNum}: missing lead name.";
                continue;
            }

            $this->create([
                'name' => $name,
                'type' => in_array($assoc['type'] ?? 'lead', ['lead', 'opportunity'], true) ? ($assoc['type'] ?? 'lead') : 'lead',
                'partner_name' => $assoc['partner_name'] ?? $assoc['company'] ?? null,
                'contact_name' => $assoc['contact_name'] ?? null,
                'email' => ($assoc['email'] ?? null) ?: null,
                'phone' => ($assoc['phone'] ?? null) ?: null,
                'expected_revenue' => is_numeric($assoc['expected_revenue'] ?? null) ? (float) $assoc['expected_revenue'] : 0,
                'source' => $assoc['source'] ?? null,
                'country' => ($assoc['country'] ?? null) ?: 'Ethiopia',
                'description' => $assoc['description'] ?? null,
            ], $actor);
            $created++;
        }

        fclose($handle);

        return ['created' => $created, 'skipped' => $skipped, 'errors' => $errors];
    }
}
