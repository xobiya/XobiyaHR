<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repair NOT NULL foreign keys and boolean state columns on crm_leads, and add
 * the commercial, attribution, archival and weighted-revenue columns required
 * by the CRM specification.
 *
 * SQLite cannot drop a foreign key in place, and Laravel's multi-blueprint
 * rebuild duplicates constraints when dropping and re-adding FKs on the same
 * columns. A single explicit rebuild on SQLite is deterministic; other drivers
 * use standard Schema::table alterations.
 */
return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildSqlite();
        } else {
            $this->alterGeneric();
        }

        Schema::table('crm_stages', function (Blueprint $table): void {
            if (! Schema::hasColumn('crm_stages', 'probability')) {
                $table->decimal('probability', 5, 2)->default(0)->after('is_won');
            }
            if (! Schema::hasColumn('crm_stages', 'fold_opportunities')) {
                $table->boolean('fold_opportunities')->default(false);
            }
            $table->index(['company_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::table('crm_stages', function (Blueprint $table): void {
            $table->dropIndex(['company_id', 'sequence']);
            $table->dropColumn(['probability', 'fold_opportunities']);
        });

        if (DB::getDriverName() === 'sqlite') {
            $this->revertSqlite();
        } else {
            Schema::table('crm_leads', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('created_by');
                $table->dropConstrainedForeignId('updated_by');
                $table->dropConstrainedForeignId('converted_from_id');
                $table->dropSoftDeletes();
                $table->dropColumn([
                    'reference', 'partner_name', 'industry', 'currency_code',
                    'weighted_revenue', 'probability_manual', 'date_last_stage_update',
                    'last_contact_at', 'next_activity_at', 'archived_at',
                ]);
                foreach (['user_id', 'team_id', 'partner_id', 'stage_id', 'recurring_plan_id', 'lost_reason_id'] as $fk) {
                    $table->dropForeign([$fk]);
                    $table->unsignedBigInteger($fk)->nullable(false)->change();
                }
                $table->boolean('phone_state')->default(0)->change();
                $table->boolean('email_state')->default(0)->change();
            });
        }
    }

    private function alterGeneric(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $fks = ['user_id', 'team_id', 'partner_id', 'stage_id', 'recurring_plan_id', 'lost_reason_id'];
            $table->dropForeign($fks);
            foreach ($fks as $fk) {
                $table->unsignedBigInteger($fk)->nullable()->change();
            }
            $table->string('phone_state', 20)->default('normal')->change();
            $table->string('email_state', 20)->default('normal')->change();
        });

        Schema::table('crm_leads', function (Blueprint $table): void {
            $refs = [
                'user_id' => 'users', 'team_id' => 'crm_teams',
                'partner_id' => 'res_partners', 'stage_id' => 'crm_stages',
                'recurring_plan_id' => 'crm_recurring_plans', 'lost_reason_id' => 'crm_lost_reasons',
            ];
            foreach ($refs as $column => $tableName) {
                $table->foreign($column)->references('id')->on($tableName)->nullOnDelete();
            }
        });

        $this->addNewColumnsAndIndexes();
    }

    private function addNewColumnsAndIndexes(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->string('reference', 40)->nullable()->after('id');
            $table->string('partner_name', 200)->nullable();
            $table->string('industry', 100)->nullable();
            $table->string('currency_code', 10)->default('ETB');
            $table->decimal('weighted_revenue', 15, 2)->default(0);
            $table->boolean('probability_manual')->default(false);
            $table->timestamp('date_last_stage_update')->nullable();
            $table->timestamp('last_contact_at')->nullable();
            $table->timestamp('next_activity_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('converted_from_id')->nullable()->constrained('crm_leads')->nullOnDelete();

            $table->unique(['company_id', 'reference']);
            $table->index(['company_id', 'type', 'status']);
            $table->index(['company_id', 'stage_id']);
            $table->index(['company_id', 'user_id']);
            $table->index(['company_id', 'team_id']);
            $table->index(['company_id', 'partner_id']);
            $table->index(['company_id', 'expected_revenue']);
            $table->index(['company_id', 'date_conversion']);
            $table->index(['company_id', 'archived_at']);
        });
    }

    /** Explicit, idempotent SQLite table rebuild preserving every existing row. */
    private function rebuildSqlite(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = OFF');

        try {
            $pdo->exec(<<<'SQL'
                CREATE TABLE __crm_leads_rebuild (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE,
                    reference VARCHAR(40) NULL,
                    user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
                    team_id INTEGER NULL REFERENCES crm_teams(id) ON DELETE SET NULL,
                    partner_id INTEGER NULL REFERENCES res_partners(id) ON DELETE SET NULL,
                    name VARCHAR(200) NOT NULL,
                    type VARCHAR(50) NOT NULL DEFAULT 'lead',
                    status VARCHAR NOT NULL DEFAULT 'new',
                    stage_id INTEGER NULL REFERENCES crm_stages(id) ON DELETE SET NULL,
                    expected_revenue NUMERIC NOT NULL DEFAULT 0,
                    prorated_revenue NUMERIC NOT NULL DEFAULT 0,
                    weighted_revenue NUMERIC NOT NULL DEFAULT 0,
                    recurring_revenue NUMERIC NOT NULL DEFAULT 0,
                    recurring_plan_id INTEGER NULL REFERENCES crm_recurring_plans(id) ON DELETE SET NULL,
                    probability INTEGER NOT NULL DEFAULT 0,
                    automated_probability INTEGER NOT NULL DEFAULT 0,
                    is_automated_probability TINYINT(1) NOT NULL DEFAULT 0,
                    probability_manual TINYINT(1) NOT NULL DEFAULT 0,
                    won_status VARCHAR NOT NULL DEFAULT 'pending',
                    lost_reason_id INTEGER NULL REFERENCES crm_lost_reasons(id) ON DELETE SET NULL,
                    priority VARCHAR(50) NOT NULL DEFAULT 'normal',
                    source VARCHAR(100) NULL,
                    medium VARCHAR(100) NULL,
                    campaign VARCHAR(100) NULL,
                    referrer VARCHAR(255) NULL,
                    partner_name VARCHAR(200) NULL,
                    industry VARCHAR(100) NULL,
                    currency_code VARCHAR(10) NOT NULL DEFAULT 'ETB',
                    phone VARCHAR(50) NULL,
                    email VARCHAR(200) NULL,
                    phone_state VARCHAR(20) NOT NULL DEFAULT 'normal',
                    email_state VARCHAR(20) NOT NULL DEFAULT 'normal',
                    description TEXT NULL,
                    contact_name VARCHAR(150) NULL,
                    function VARCHAR(100) NULL,
                    website VARCHAR(200) NULL,
                    lang_id VARCHAR(50) NULL,
                    address_line1 VARCHAR(300) NULL,
                    address_line2 VARCHAR(300) NULL,
                    city VARCHAR(100) NULL,
                    state_region VARCHAR(100) NULL,
                    postal_code VARCHAR(20) NULL,
                    country VARCHAR(100) NOT NULL DEFAULT 'Ethiopia',
                    day_open INTEGER NOT NULL DEFAULT 0,
                    day_close INTEGER NOT NULL DEFAULT 0,
                    date_open DATE NULL,
                    date_closed DATE NULL,
                    date_conversion DATE NULL,
                    date_deadline DATE NULL,
                    date_last_stage_update DATETIME NULL,
                    last_contact_at DATETIME NULL,
                    next_activity_at DATETIME NULL,
                    archived_at DATETIME NULL,
                    active TINYINT(1) NOT NULL DEFAULT 1,
                    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
                    updated_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
                    converted_from_id INTEGER NULL REFERENCES crm_leads(id) ON DELETE SET NULL,
                    deleted_at DATETIME NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL
                )
                SQL);

            $existing = collect($pdo->query('PRAGMA table_info(crm_leads)')->fetchAll(PDO::FETCH_ASSOC))
                ->pluck('name')->all();
            $target = collect($pdo->query('PRAGMA table_info(__crm_leads_rebuild)')->fetchAll(PDO::FETCH_ASSOC))
                ->pluck('name')->all();
            $shared = array_values(array_intersect($target, $existing));
            $columns = implode(', ', $shared);

            $pdo->exec("INSERT INTO __crm_leads_rebuild ($columns) SELECT $columns FROM crm_leads");
            $pdo->exec('DROP TABLE crm_leads');
            $pdo->exec('ALTER TABLE __crm_leads_rebuild RENAME TO crm_leads');

            foreach ([
                'CREATE UNIQUE INDEX crm_leads_company_id_reference_unique ON crm_leads (company_id, reference)',
                'CREATE INDEX crm_leads_company_id_type_status_index ON crm_leads (company_id, type, status)',
                'CREATE INDEX crm_leads_company_id_stage_id_index ON crm_leads (company_id, stage_id)',
                'CREATE INDEX crm_leads_company_id_user_id_index ON crm_leads (company_id, user_id)',
                'CREATE INDEX crm_leads_company_id_team_id_index ON crm_leads (company_id, team_id)',
                'CREATE INDEX crm_leads_company_id_partner_id_index ON crm_leads (company_id, partner_id)',
                'CREATE INDEX crm_leads_company_id_expected_revenue_index ON crm_leads (company_id, expected_revenue)',
                'CREATE INDEX crm_leads_company_id_date_conversion_index ON crm_leads (company_id, date_conversion)',
                'CREATE INDEX crm_leads_company_id_archived_at_index ON crm_leads (company_id, archived_at)',
                'CREATE INDEX crm_leads_company_id_index ON crm_leads (company_id)',
                'CREATE INDEX crm_leads_user_id_index ON crm_leads (user_id)',
                'CREATE INDEX crm_leads_team_id_index ON crm_leads (team_id)',
                'CREATE INDEX crm_leads_stage_id_index ON crm_leads (stage_id)',
                'CREATE INDEX crm_leads_partner_id_index ON crm_leads (partner_id)',
                'CREATE INDEX crm_leads_type_index ON crm_leads (type)',
                'CREATE INDEX crm_leads_status_index ON crm_leads (status)',
                'CREATE INDEX crm_leads_probability_index ON crm_leads (probability)',
                'CREATE INDEX crm_leads_source_index ON crm_leads (source)',
                'CREATE INDEX crm_leads_active_index ON crm_leads (active)',
            ] as $sql) {
                $pdo->exec($sql);
            }
        } finally {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    /** Revert to the original pre-repair SQLite schema (best-effort). */
    private function revertSqlite(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec(<<<'SQL'
            CREATE TABLE __crm_leads_original (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE SET NULL,
                team_id INTEGER NOT NULL REFERENCES crm_teams(id) ON DELETE SET NULL,
                partner_id INTEGER NOT NULL REFERENCES res_partners(id) ON DELETE CASCADE,
                name VARCHAR(200) NOT NULL,
                type VARCHAR(50) NOT NULL DEFAULT 'lead',
                status VARCHAR NOT NULL DEFAULT 'new',
                stage_id INTEGER NOT NULL REFERENCES crm_stages(id) ON DELETE SET NULL,
                expected_revenue NUMERIC NOT NULL DEFAULT 0,
                prorated_revenue NUMERIC NOT NULL DEFAULT 0,
                recurring_revenue NUMERIC NOT NULL DEFAULT 0,
                recurring_plan_id INTEGER NOT NULL REFERENCES crm_recurring_plans(id) ON DELETE SET NULL,
                probability INTEGER NOT NULL DEFAULT 0,
                automated_probability INTEGER NOT NULL DEFAULT 0,
                is_automated_probability TINYINT(1) NOT NULL DEFAULT 0,
                won_status VARCHAR NOT NULL DEFAULT 'pending',
                lost_reason_id INTEGER NOT NULL REFERENCES crm_lost_reasons(id) ON DELETE SET NULL,
                priority VARCHAR(50) NOT NULL DEFAULT 'normal',
                source VARCHAR(100) NULL,
                medium VARCHAR(100) NULL,
                campaign VARCHAR(100) NULL,
                referrer VARCHAR(255) NULL,
                phone VARCHAR(50) NULL,
                email VARCHAR(200) NULL,
                phone_state TINYINT(1) NOT NULL DEFAULT 0,
                email_state TINYINT(1) NOT NULL DEFAULT 0,
                description TEXT NULL,
                contact_name VARCHAR(150) NULL,
                function VARCHAR(100) NULL,
                website VARCHAR(200) NULL,
                lang_id VARCHAR(50) NULL,
                address_line1 VARCHAR(300) NULL,
                address_line2 VARCHAR(300) NULL,
                city VARCHAR(100) NULL,
                state_region VARCHAR(100) NULL,
                postal_code VARCHAR(20) NULL,
                country VARCHAR(100) NOT NULL DEFAULT 'Ethiopia',
                day_open INTEGER NOT NULL DEFAULT 0,
                day_close INTEGER NOT NULL DEFAULT 0,
                date_open DATE NULL,
                date_closed DATE NULL,
                date_conversion DATE NULL,
                date_deadline DATE NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL,
                updated_at DATETIME NULL
            )
            SQL);
        $existing = collect($pdo->query('PRAGMA table_info(crm_leads)')->fetchAll(PDO::FETCH_ASSOC))->pluck('name')->all();
        $target = collect($pdo->query('PRAGMA table_info(__crm_leads_original)')->fetchAll(PDO::FETCH_ASSOC))->pluck('name')->all();
        $shared = array_values(array_intersect($target, $existing));
        $columns = implode(', ', $shared);
        $pdo->exec("INSERT INTO __crm_leads_original ($columns) SELECT $columns FROM crm_leads");
        $pdo->exec('DROP TABLE crm_leads');
        $pdo->exec('ALTER TABLE __crm_leads_original RENAME TO crm_leads');
        foreach ([
            'CREATE INDEX crm_leads_company_id_index ON crm_leads (company_id)',
            'CREATE INDEX crm_leads_user_id_index ON crm_leads (user_id)',
            'CREATE INDEX crm_leads_team_id_index ON crm_leads (team_id)',
            'CREATE INDEX crm_leads_stage_id_index ON crm_leads (stage_id)',
            'CREATE INDEX crm_leads_partner_id_index ON crm_leads (partner_id)',
            'CREATE INDEX crm_leads_type_index ON crm_leads (type)',
            'CREATE INDEX crm_leads_status_index ON crm_leads (status)',
            'CREATE INDEX crm_leads_probability_index ON crm_leads (probability)',
            'CREATE INDEX crm_leads_source_index ON crm_leads (source)',
            'CREATE INDEX crm_leads_active_index ON crm_leads (active)',
        ] as $sql) {
            $pdo->exec($sql);
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
};
