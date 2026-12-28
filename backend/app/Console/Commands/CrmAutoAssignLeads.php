<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\User;
use App\Services\Crm\CrmAssignmentService;
use Illuminate\Console\Command;

/** Batch rule/quota-based assignment of unassigned leads (scheduled daily). */
class CrmAutoAssignLeads extends Command
{
    protected $signature = 'crm:auto-assign {--company= : Limit to a single company ID}';

    protected $description = 'Automatically assign unassigned CRM leads using active assignment rules and member quotas';

    public function handle(CrmAssignmentService $service): int
    {
        $companies = $this->option('company')
            ? Company::whereKey((int) $this->option('company'))->get()
            : Company::where('is_active', true)->get();

        $total = 0;
        foreach ($companies as $company) {
            $actor = User::where('company_id', $company->id)
                ->orderByDesc('is_super_admin')
                ->orderBy('id')
                ->first();
            if (! $actor) {
                continue;
            }
            $total += $service->runAutoAssignmentForCompany((int) $company->id, $actor);
        }

        $this->info("CRM leads auto-assigned: {$total}");

        return self::SUCCESS;
    }
}
