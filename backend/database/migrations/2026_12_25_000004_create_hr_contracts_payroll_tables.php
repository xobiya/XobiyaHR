<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_contract_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('code', 30);
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hr_employment_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('contract_type_id')->nullable()->constrained('hr_contract_types')->onDelete('set null');
            $table->string('code', 50);
            $table->date('date_start');
            $table->date('date_end')->nullable();
            $table->date('trial_date_end')->nullable();
            $table->decimal('wage', 15, 2)->default(0);
            $table->string('currency_code', 10)->default('ETB');
            $table->foreignId('schedule_id')->nullable()->constrained('hr_work_schedules')->onDelete('set null');
            $table->string('status', 20)->default('draft'); // draft, active, expired, terminated, renewed
            $table->unsignedBigInteger('renewed_from_id')->nullable()->index();
            $table->foreignId('document_attachment_id')->nullable()->constrained('hr_attachments')->onDelete('set null');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'employee_id', 'status']);
            $table->index(['company_id', 'date_end']);
        });

        Schema::create('hr_salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('code', 40);
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->boolean('active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hr_salary_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('structure_id')->constrained('hr_salary_structures')->onDelete('cascade');
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('kind', 15); // earning, deduction, employer_cost
            $table->string('computation_type', 15)->default('fixed'); // fixed, percent
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('percent', 8, 4)->default(0);
            $table->string('formula_input', 30)->default('basic'); // basic, gross, worked_hours, approved_overtime_hours
            $table->boolean('is_statutory')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['structure_id', 'code']);
            $table->index(['company_id', 'structure_id']);
        });

        Schema::create('hr_statutory_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('kind', 20)->default('deduction'); // deduction, employer_contribution
            $table->decimal('rate_percent', 8, 4)->default(0);
            $table->decimal('fixed_amount', 15, 2)->default(0);
            $table->string('basis', 20)->default('gross'); // gross, basic, taxable
            $table->date('effective_from')->nullable();
            $table->boolean('requires_verification')->default(true);
            $table->string('legal_reference', 255)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hr_payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 80);
            $table->string('period_type', 15)->default('month'); // month, biweekly, weekly
            $table->date('date_start');
            $table->date('date_end');
            $table->string('status', 20)->default('draft'); // draft, open, locked, posted
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('hr_payroll_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('period_id')->constrained('hr_payroll_periods')->onDelete('cascade');
            $table->foreignId('structure_id')->nullable()->constrained('hr_salary_structures')->onDelete('set null');
            $table->string('name', 120);
            $table->string('status', 20)->default('draft'); // draft, calculated, validated, posted
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->index(['company_id', 'period_id']);
        });

        Schema::create('hr_payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('period_id')->constrained('hr_payroll_periods')->onDelete('cascade');
            $table->foreignId('batch_id')->nullable()->constrained('hr_payroll_batches')->onDelete('set null');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('contract_id')->nullable()->constrained('hr_employment_contracts')->onDelete('set null');
            $table->decimal('basic_wage', 15, 2)->default(0);
            $table->decimal('gross_pay', 15, 2)->default(0);
            $table->decimal('total_deductions', 15, 2)->default(0);
            $table->decimal('net_pay', 15, 2)->default(0);
            $table->decimal('worked_days', 8, 2)->default(0);
            $table->decimal('unpaid_leave_days', 8, 2)->default(0);
            $table->decimal('overtime_hours', 8, 2)->default(0);
            $table->string('currency_code', 10)->default('ETB');
            $table->string('status', 20)->default('draft'); // draft, validated, approved, posted, cancelled
            $table->foreignId('accounting_move_id')->nullable()->references('id')->on('account_move')->onDelete('set null');
            $table->text('notes')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['period_id', 'employee_id']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('hr_payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('payslip_id')->constrained('hr_payslips')->onDelete('cascade');
            $table->string('code', 40)->nullable();
            $table->string('name', 150);
            $table->string('kind', 20); // earning, deduction, employer_contribution
            $table->string('source', 20)->default('component'); // component, statutory, overtime, leave, manual
            $table->foreignId('component_id')->nullable()->constrained('hr_salary_components')->onDelete('set null');
            $table->foreignId('statutory_rule_id')->nullable()->constrained('hr_statutory_rules')->onDelete('set null');
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('quantity', 12, 2)->nullable();
            $table->decimal('rate', 12, 4)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'payslip_id']);
        });
    }

    public function down(): void
    {
        foreach ([
            'hr_payslip_lines', 'hr_payslips', 'hr_payroll_batches', 'hr_payroll_periods',
            'hr_statutory_rules', 'hr_salary_components', 'hr_salary_structures',
            'hr_employment_contracts', 'hr_contract_types',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
