<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('account_code', 50)->nullable();
            $table->boolean('requires_receipt')->default(false);
            $table->decimal('max_amount', 15, 2)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hr_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('category_id')->constrained('hr_expense_categories')->onDelete('restrict');
            $table->string('description', 255);
            $table->decimal('amount', 15, 2);
            $table->string('currency_code', 10)->default('ETB');
            $table->date('expense_date');
            $table->string('merchant', 150)->nullable();
            $table->string('payment_mode', 20)->default('own_account'); // own_account, company_account
            $table->foreignId('receipt_attachment_id')->nullable()->constrained('hr_attachments')->onDelete('set null');
            $table->string('cost_center', 80)->nullable();
            $table->string('status', 20)->default('draft'); // draft, submitted, approved, posted, reimbursed, refused
            $table->text('refusal_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('reimbursed_at')->nullable();
            $table->foreignId('accounting_move_id')->nullable()->references('id')->on('account_move')->onDelete('set null');
            $table->softDeletes();
            $table->timestamps();
            $table->index(['company_id', 'employee_id', 'status']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('hr_appraisal_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 150);
            $table->date('date_start');
            $table->date('date_end');
            $table->string('status', 20)->default('draft'); // draft, active, closed
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hr_appraisal_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 150);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hr_appraisal_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('template_id')->constrained('hr_appraisal_templates')->onDelete('cascade');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('weight'); // 1-100, sum must be 100 per template
            $table->unsignedInteger('sequence')->default(10);
            $table->timestamps();
            $table->index(['company_id', 'template_id']);
        });

        Schema::create('hr_performance_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('cycle_id')->nullable()->constrained('hr_appraisal_cycles')->onDelete('set null');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft'); // draft, in_progress, achieved, missed, cancelled
            $table->unsignedTinyInteger('weight')->default(10);
            $table->date('due_date')->nullable();
            $table->decimal('progress_percent', 5, 2)->default(0);
            $table->timestamps();
            $table->index(['company_id', 'employee_id', 'status']);
        });

        Schema::create('hr_appraisals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('cycle_id')->constrained('hr_appraisal_cycles')->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('manager_id')->nullable()->constrained('hr_employees')->onDelete('set null');
            $table->foreignId('template_id')->nullable()->constrained('hr_appraisal_templates')->onDelete('set null');
            $table->string('status', 20)->default('draft'); // draft, self_review, manager_review, finalized
            $table->decimal('self_score', 5, 2)->nullable();
            $table->decimal('manager_score', 5, 2)->nullable();
            $table->decimal('final_score', 5, 2)->nullable();
            $table->text('self_comments')->nullable();
            $table->text('manager_feedback')->nullable();
            $table->json('scores')->nullable(); // {criteria_id: {self, manager}}
            $table->timestamp('self_submitted_at')->nullable();
            $table->timestamp('manager_submitted_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->unique(['cycle_id', 'employee_id']);
            $table->index(['company_id', 'employee_id', 'status']);
        });

        Schema::create('hr_training_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('code', 40);
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('instructor', 150)->nullable();
            $table->unsignedInteger('duration_hours')->default(0);
            $table->unsignedInteger('capacity')->nullable();
            $table->date('date_start')->nullable();
            $table->date('date_end')->nullable();
            $table->text('prerequisites')->nullable();
            $table->string('status', 20)->default('draft'); // draft, open, ongoing, completed, cancelled
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('hr_training_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('program_id')->constrained('hr_training_programs')->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->string('status', 20)->default('enrolled'); // enrolled, in_progress, completed, cancelled
            $table->decimal('score', 5, 2)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['program_id', 'employee_id']);
            $table->index(['company_id', 'employee_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach ([
            'hr_training_enrollments', 'hr_training_programs', 'hr_appraisals', 'hr_performance_goals',
            'hr_appraisal_criteria', 'hr_appraisal_templates', 'hr_appraisal_cycles',
            'hr_expenses', 'hr_expense_categories',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
