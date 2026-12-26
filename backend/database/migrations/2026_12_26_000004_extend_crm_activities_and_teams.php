<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Extend crm_activities for responsible users, customer-linked activities,
 * reminders, completion/rescheduling and soft deletion, and add a leader to
 * crm_teams.
 */
return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildActivitiesSqlite();
        } else {
            Schema::table('crm_activities', function (Blueprint $table): void {
                $table->dropForeign(['lead_id']);
                $table->unsignedBigInteger('lead_id')->nullable()->change();
            });
            Schema::table('crm_activities', function (Blueprint $table): void {
                $table->foreign('lead_id')->references('id')->on('crm_leads')->nullOnDelete();
            });
            Schema::table('crm_activities', function (Blueprint $table): void {
                $this->addActivityColumns($table);
            });
        }

        Schema::table('crm_teams', function (Blueprint $table): void {
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->index(['company_id', 'leader_id']);
            $table->index(['company_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::table('crm_teams', function (Blueprint $table): void {
            $table->dropIndex(['company_id', 'leader_id']);
            $table->dropIndex(['company_id', 'active']);
            $table->dropConstrainedForeignId('leader_id');
            $table->dropSoftDeletes();
        });

        if (DB::getDriverName() === 'sqlite') {
            $this->revertActivitiesSqlite();
        } else {
            Schema::table('crm_activities', function (Blueprint $table): void {
                $table->dropIndex(['company_id', 'lead_id']);
                $table->dropIndex(['company_id', 'partner_id']);
                $table->dropIndex(['company_id', 'status', 'due_at']);
                $table->dropIndex(['company_id', 'user_id']);
                $table->dropConstrainedForeignId('partner_id');
                $table->dropConstrainedForeignId('activity_type_id');
                $table->dropConstrainedForeignId('user_id');
                $table->dropConstrainedForeignId('completed_by');
                $table->dropConstrainedForeignId('created_by');
                $table->dropSoftDeletes();
                $table->dropColumn([
                    'partner_id', 'activity_type_id', 'user_id', 'completed_by', 'created_by',
                    'priority', 'due_at', 'reminder_at', 'outcome', 'rescheduled_from',
                ]);
                $table->dropForeign(['lead_id']);
                $table->unsignedBigInteger('lead_id')->nullable(false)->change();
            });
        }
    }

    private function addActivityColumns(Blueprint $table): void
    {
        $table->foreignId('partner_id')->nullable()->constrained('res_partners')->nullOnDelete();
        $table->foreignId('activity_type_id')->nullable()->constrained('crm_activity_types')->nullOnDelete();
        $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->string('priority', 20)->default('normal');
        $table->datetime('due_at')->nullable();
        $table->datetime('reminder_at')->nullable();
        $table->text('outcome')->nullable();
        $table->datetime('rescheduled_from')->nullable();
        $table->softDeletes();

        $table->index(['company_id', 'lead_id']);
        $table->index(['company_id', 'partner_id']);
        $table->index(['company_id', 'status', 'due_at']);
        $table->index(['company_id', 'user_id']);
    }

    private function rebuildActivitiesSqlite(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = OFF');

        try {
            $pdo->exec(<<<'SQL'
                CREATE TABLE __crm_activities_rebuild (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE,
                    lead_id INTEGER NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
                    partner_id INTEGER NULL REFERENCES res_partners(id) ON DELETE CASCADE,
                    activity_type_id INTEGER NULL REFERENCES crm_activity_types(id) ON DELETE SET NULL,
                    activity_type VARCHAR(50) NOT NULL DEFAULT 'todo',
                    summary VARCHAR(255) NOT NULL,
                    description TEXT NULL,
                    status VARCHAR NOT NULL DEFAULT 'planned',
                    priority VARCHAR(20) NOT NULL DEFAULT 'normal',
                    scheduled_start DATETIME NULL,
                    scheduled_end DATETIME NULL,
                    due_at DATETIME NULL,
                    reminder_at DATETIME NULL,
                    reminder VARCHAR(50) NULL,
                    completed_at DATETIME NULL,
                    completed_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
                    outcome TEXT NULL,
                    rescheduled_from DATETIME NULL,
                    is_all_day TINYINT(1) NOT NULL DEFAULT 0,
                    location VARCHAR(255) NULL,
                    attendees VARCHAR(500) NULL,
                    is_private TINYINT(1) NOT NULL DEFAULT 0,
                    user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
                    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
                    deleted_at DATETIME NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL
                )
                SQL);

            $existing = collect($pdo->query('PRAGMA table_info(crm_activities)')->fetchAll(PDO::FETCH_ASSOC))->pluck('name')->all();
            $target = collect($pdo->query('PRAGMA table_info(__crm_activities_rebuild)')->fetchAll(PDO::FETCH_ASSOC))->pluck('name')->all();
            $shared = array_values(array_intersect($target, $existing));
            $columns = implode(', ', $shared);
            $pdo->exec("INSERT INTO __crm_activities_rebuild ($columns) SELECT $columns FROM crm_activities");
            $pdo->exec('DROP TABLE crm_activities');
            $pdo->exec('ALTER TABLE __crm_activities_rebuild RENAME TO crm_activities');

            foreach ([
                'CREATE INDEX crm_activities_lead_id_index ON crm_activities (lead_id)',
                'CREATE INDEX crm_activities_activity_type_index ON crm_activities (activity_type)',
                'CREATE INDEX crm_activities_status_index ON crm_activities (status)',
                'CREATE INDEX crm_activities_scheduled_start_index ON crm_activities (scheduled_start)',
                'CREATE INDEX crm_activities_company_id_lead_id_index ON crm_activities (company_id, lead_id)',
                'CREATE INDEX crm_activities_company_id_partner_id_index ON crm_activities (company_id, partner_id)',
                'CREATE INDEX crm_activities_company_id_status_due_at_index ON crm_activities (company_id, status, due_at)',
                'CREATE INDEX crm_activities_company_id_user_id_index ON crm_activities (company_id, user_id)',
            ] as $sql) {
                $pdo->exec($sql);
            }
        } finally {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    private function revertActivitiesSqlite(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec(<<<'SQL'
            CREATE TABLE __crm_activities_original (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE,
                lead_id INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
                activity_type VARCHAR(50) NOT NULL,
                summary VARCHAR(255) NOT NULL,
                description TEXT NULL,
                status VARCHAR NOT NULL DEFAULT 'planned',
                scheduled_start DATETIME NULL,
                scheduled_end DATETIME NULL,
                completed_at DATETIME NULL,
                is_all_day TINYINT(1) NOT NULL DEFAULT 0,
                location VARCHAR(255) NULL,
                attendees VARCHAR(500) NULL,
                reminder VARCHAR(50) NULL,
                is_private TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NULL,
                updated_at DATETIME NULL
            )
            SQL);
        $existing = collect($pdo->query('PRAGMA table_info(crm_activities)')->fetchAll(PDO::FETCH_ASSOC))->pluck('name')->all();
        $target = collect($pdo->query('PRAGMA table_info(__crm_activities_original)')->fetchAll(PDO::FETCH_ASSOC))->pluck('name')->all();
        $shared = array_values(array_intersect($target, $existing));
        $columns = implode(', ', $shared);
        $pdo->exec("INSERT INTO __crm_activities_original ($columns) SELECT $columns FROM crm_activities");
        $pdo->exec('DROP TABLE crm_activities');
        $pdo->exec('ALTER TABLE __crm_activities_original RENAME TO crm_activities');
        foreach ([
            'CREATE INDEX crm_activities_lead_id_index ON crm_activities (lead_id)',
            'CREATE INDEX crm_activities_activity_type_index ON crm_activities (activity_type)',
            'CREATE INDEX crm_activities_status_index ON crm_activities (status)',
            'CREATE INDEX crm_activities_scheduled_start_index ON crm_activities (scheduled_start)',
        ] as $sql) {
            $pdo->exec($sql);
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
};
