<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create CRM configuration, history, communication, assignment and integration
 * tables, and add structured UTM foreign keys to crm_leads.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('crm_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 60);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'active']);
        });

        Schema::create('crm_mediums', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 60);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'active']);
        });

        Schema::create('crm_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 60);
            $table->foreignId('source_id')->nullable()->constrained('crm_sources')->nullOnDelete();
            $table->decimal('budget', 15, 2)->default(0);
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'active']);
        });

        Schema::create('crm_activity_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('category', 30)->default('todo'); // call,email,meeting,todo,followup,custom
            $table->string('color', 30)->default('blue');
            $table->unsignedInteger('default_duration_minutes')->default(30);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('crm_stage_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('from_stage_id')->nullable()->constrained('crm_stages')->nullOnDelete();
            $table->foreignId('to_stage_id')->nullable()->constrained('crm_stages')->nullOnDelete();
            $table->decimal('from_probability', 5, 2)->default(0);
            $table->decimal('to_probability', 5, 2)->default(0);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['company_id', 'lead_id', 'occurred_at']);
        });

        Schema::create('crm_assignment_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('from_team_id')->nullable()->constrained('crm_teams')->nullOnDelete();
            $table->foreignId('to_team_id')->nullable()->constrained('crm_teams')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignment_type', 30)->default('manual'); // manual,bulk,auto,conversion
            $table->string('note', 255)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['company_id', 'lead_id', 'occurred_at']);
            $table->index(['company_id', 'to_user_id']);
        });

        Schema::create('crm_lead_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_lead_id')->unique()->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('res_partners')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('res_partners')->nullOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('from_team_id')->nullable()->constrained('crm_teams')->nullOnDelete();
            $table->foreignId('to_team_id')->nullable()->constrained('crm_teams')->nullOnDelete();
            $table->foreignId('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('converted_at');
            $table->timestamps();
            $table->index(['company_id', 'converted_at']);
        });

        Schema::create('crm_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->string('entity_type', 80);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'entity_type', 'entity_id']);
            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'action']);
        });

        Schema::create('crm_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('res_partners')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30)->default('internal_note'); // internal_note,call,email,meeting,system
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'lead_id']);
            $table->index(['company_id', 'partner_id']);
        });

        Schema::create('crm_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('res_partners')->cascadeOnDelete();
            $table->foreignId('note_id')->nullable()->constrained('crm_notes')->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('stored_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'lead_id']);
            $table->index(['company_id', 'partner_id']);
        });

        Schema::create('crm_followers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('res_type', 20); // lead | partner
            $table->unsignedBigInteger('res_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 40)->default('manual');
            $table->timestamps();
            $table->unique(['company_id', 'res_type', 'res_id', 'user_id']);
        });

        Schema::create('crm_assignment_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->foreignId('team_id')->nullable()->constrained('crm_teams')->nullOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('crm_sources')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('crm_campaigns')->nullOnDelete();
            $table->foreignId('medium_id')->nullable()->constrained('crm_mediums')->nullOnDelete();
            $table->string('country', 100)->nullable();
            $table->string('assignment_mode', 30)->default('round_robin'); // round_robin,least_loaded,manual
            $table->unsignedInteger('max_leads_per_user')->default(30);
            $table->unsignedInteger('priority')->default(10);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'active', 'priority']);
        });

        Schema::create('crm_team_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained('crm_teams')->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('revenue_target', 15, 2)->default(0);
            $table->unsignedInteger('leads_target')->default(0);
            $table->unsignedInteger('won_target')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'team_id', 'period_start']);
        });

        Schema::create('crm_quotation_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('res_partners')->nullOnDelete();
            $table->unsignedBigInteger('sales_order_id')->nullable();
            $table->string('quotation_number', 60);
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('status', 30)->default('draft');
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('linked_at');
            $table->timestamps();
            $table->unique(['company_id', 'opportunity_id', 'quotation_number']);
            $table->index(['company_id', 'partner_id']);
        });

        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->foreignId('source_id')->nullable()->constrained('crm_sources')->nullOnDelete();
            $table->foreignId('medium_id')->nullable()->constrained('crm_mediums')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('crm_campaigns')->nullOnDelete();
            $table->index(['company_id', 'source_id']);
            $table->index(['company_id', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->dropIndex(['company_id', 'source_id']);
            $table->dropIndex(['company_id', 'campaign_id']);
            $table->dropConstrainedForeignId('source_id');
            $table->dropConstrainedForeignId('medium_id');
            $table->dropConstrainedForeignId('campaign_id');
        });

        foreach ([
            'crm_quotation_links', 'crm_team_targets', 'crm_assignment_rules',
            'crm_followers', 'crm_attachments', 'crm_notes', 'crm_audit_logs',
            'crm_lead_conversions', 'crm_assignment_histories', 'crm_stage_histories',
            'crm_activity_types', 'crm_campaigns', 'crm_mediums', 'crm_sources',
        ] as $tableName) {
            Schema::dropIfExists($tableName);
        }
    }
};
