<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_recruitment_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 100);
            $table->unsignedInteger('sequence')->default(10);
            $table->boolean('is_hired')->default(false);
            $table->boolean('is_refused')->default(false);
            $table->boolean('is_folded')->default(false);
            $table->string('color', 30)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'sequence']);
        });

        Schema::create('hr_requisitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('code', 40);
            $table->string('title', 150);
            $table->foreignId('job_position_id')->nullable()->constrained('hr_job_positions')->onDelete('set null');
            $table->foreignId('department_id')->nullable()->constrained('hr_departments')->onDelete('set null');
            $table->unsignedBigInteger('hiring_manager_id')->nullable()->index();
            $table->unsignedInteger('headcount')->default(1);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft'); // draft, submitted, approved, published, closed, cancelled
            $table->date('target_date')->nullable();
            $table->date('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('hr_applicants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('requisition_id')->nullable()->constrained('hr_requisitions')->onDelete('set null');
            $table->foreignId('job_position_id')->nullable()->constrained('hr_job_positions')->onDelete('set null');
            $table->foreignId('stage_id')->nullable()->constrained('hr_recruitment_stages')->onDelete('set null');
            $table->foreignId('owner_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('partner_name', 150);
            $table->string('email', 200)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('source', 80)->nullable();
            $table->string('current_title', 150)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('cv_attachment_id')->nullable()->constrained('hr_attachments')->onDelete('set null');
            $table->unsignedTinyInteger('rating')->default(0);
            $table->foreignId('employee_id')->nullable()->constrained('hr_employees')->onDelete('set null');
            $table->timestamp('closed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['company_id', 'stage_id']);
            $table->index(['company_id', 'email']);
            $table->index(['company_id', 'requisition_id']);
        });

        Schema::create('hr_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('applicant_id')->constrained('hr_applicants')->onDelete('cascade');
            $table->foreignId('interviewer_id')->nullable()->constrained('users')->onDelete('set null');
            $table->dateTime('scheduled_at');
            $table->string('mode', 30)->default('onsite');
            $table->string('location', 200)->nullable();
            $table->string('status', 20)->default('scheduled'); // scheduled, completed, cancelled, no_show
            $table->unsignedTinyInteger('score')->nullable(); // 1-5
            $table->string('recommendation', 30)->nullable(); // hire, maybe, reject
            $table->text('feedback')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'applicant_id']);
        });

        Schema::create('hr_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('applicant_id')->constrained('hr_applicants')->onDelete('cascade');
            $table->decimal('offered_wage', 15, 2)->default(0);
            $table->string('currency_code', 10)->default('ETB');
            $table->date('proposed_start_date')->nullable();
            $table->string('status', 20)->default('draft'); // draft, sent, accepted, declined
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'applicant_id']);
        });
    }

    public function down(): void
    {
        foreach (['hr_offers', 'hr_interviews', 'hr_applicants', 'hr_requisitions', 'hr_recruitment_stages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
