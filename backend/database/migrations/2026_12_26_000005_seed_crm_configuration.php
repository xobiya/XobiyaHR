<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seed idempotent default CRM stages, activity types, lost reasons, UTM
 * sources/mediums, and assignment rules for every existing company.
 */
return new class extends Migration {
    public function up(): void
    {
        $companyIds = DB::table('companies')->pluck('id');
        if ($companyIds->isEmpty()) {
            return;
        }

        $now = now();

        foreach ($companyIds as $companyId) {
            $this->seedForCompany((int) $companyId, $now);
        }
    }

    public function down(): void
    {
        // Idempotent configuration seed; intentionally non-destructive on rollback.
    }

    private function seedForCompany(int $companyId, $now): void
    {
        $stages = [
            ['name' => 'New', 'sequence' => 10, 'probability' => 10, 'is_won' => false, 'fold' => false],
            ['name' => 'Qualified', 'sequence' => 20, 'probability' => 25, 'is_won' => false, 'fold' => false],
            ['name' => 'Proposition', 'sequence' => 30, 'probability' => 50, 'is_won' => false, 'fold' => false],
            ['name' => 'Negotiation', 'sequence' => 40, 'probability' => 75, 'is_won' => false, 'fold' => false],
            ['name' => 'Won', 'sequence' => 50, 'probability' => 100, 'is_won' => true, 'fold' => false],
            ['name' => 'Lost', 'sequence' => 60, 'probability' => 0, 'is_won' => false, 'fold' => true],
        ];

        foreach ($stages as $stage) {
            $exists = DB::table('crm_stages')
                ->where('company_id', $companyId)
                ->where('name', $stage['name'])
                ->exists();

            if (! $exists) {
                DB::table('crm_stages')->insert([
                    'company_id' => $companyId,
                    'name' => $stage['name'],
                    'sequence' => $stage['sequence'],
                    'probability' => $stage['probability'],
                    'is_won' => $stage['is_won'],
                    'fold' => $stage['fold'],
                    'fold_opportunities' => $stage['fold'],
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $activityTypes = [
            ['name' => 'Call', 'category' => 'call', 'color' => 'blue', 'default_duration_minutes' => 15],
            ['name' => 'Email', 'category' => 'email', 'color' => 'indigo', 'default_duration_minutes' => 15],
            ['name' => 'Meeting', 'category' => 'meeting', 'color' => 'emerald', 'default_duration_minutes' => 45],
            ['name' => 'To-Do', 'category' => 'todo', 'color' => 'amber', 'default_duration_minutes' => 30],
            ['name' => 'Follow-Up', 'category' => 'followup', 'color' => 'orange', 'default_duration_minutes' => 20],
        ];

        foreach ($activityTypes as $type) {
            $exists = DB::table('crm_activity_types')
                ->where('company_id', $companyId)
                ->where('name', $type['name'])
                ->exists();

            if (! $exists) {
                DB::table('crm_activity_types')->insert([
                    'company_id' => $companyId,
                    'name' => $type['name'],
                    'category' => $type['category'],
                    'color' => $type['color'],
                    'default_duration_minutes' => $type['default_duration_minutes'],
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $lostReasons = [
            'Price / Budget',
            'Lost to Competitor',
            'No Decision / Stalled',
            'Missing Required Feature',
            'Timing Not Right',
        ];

        foreach ($lostReasons as $reason) {
            $exists = DB::table('crm_lost_reasons')
                ->where('company_id', $companyId)
                ->where('name', $reason)
                ->exists();

            if (! $exists) {
                DB::table('crm_lost_reasons')->insert([
                    'company_id' => $companyId,
                    'name' => $reason,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $sources = [
            ['name' => 'Website', 'code' => 'website'],
            ['name' => 'Referral', 'code' => 'referral'],
            ['name' => 'Outbound', 'code' => 'outbound'],
            ['name' => 'Partner', 'code' => 'partner'],
            ['name' => 'Event', 'code' => 'event'],
        ];

        foreach ($sources as $source) {
            $exists = DB::table('crm_sources')
                ->where('company_id', $companyId)
                ->where('code', $source['code'])
                ->exists();

            if (! $exists) {
                DB::table('crm_sources')->insert([
                    'company_id' => $companyId,
                    'name' => $source['name'],
                    'code' => $source['code'],
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $mediums = [
            ['name' => 'Organic Search', 'code' => 'organic'],
            ['name' => 'Paid Search', 'code' => 'cpc'],
            ['name' => 'Email', 'code' => 'email'],
            ['name' => 'Phone', 'code' => 'phone'],
            ['name' => 'Social', 'code' => 'social'],
        ];

        foreach ($mediums as $medium) {
            $exists = DB::table('crm_mediums')
                ->where('company_id', $companyId)
                ->where('code', $medium['code'])
                ->exists();

            if (! $exists) {
                DB::table('crm_mediums')->insert([
                    'company_id' => $companyId,
                    'name' => $medium['name'],
                    'code' => $medium['code'],
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
};
