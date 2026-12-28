<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Create company_modules table to separate organization-level module activation
 * from user-level RBAC permissions, and seed defaults for existing companies.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('company_modules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('module_id', 60);
            $table->string('status', 30)->default('active'); // active | pending_config | disabled
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'module_id']);
            $table->index(['company_id', 'status']);
        });

        $defaultModules = [
            'dashboard', 'documents', 'employees', 'recruitment', 'attendance',
            'time-off', 'calendar', 'performance', 'payroll', 'crm', 'contacts',
            'sales', 'purchase', 'accounting', 'expense', 'products', 'inventory',
            'logistics', 'projects', 'assets', 'operations', 'settings',
        ];

        $companyIds = DB::table('companies')->pluck('id');
        $now = now();
        foreach ($companyIds as $companyId) {
            foreach ($defaultModules as $moduleId) {
                DB::table('company_modules')->insertOrIgnore([
                    'company_id' => $companyId,
                    'module_id' => $moduleId,
                    'status' => 'active',
                    'activated_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('company_modules');
    }
};
