# XobiyaERP CRM — Database Design

**Engine:** SQLite (development/test), MySQL/PostgreSQL compatible (`Schema` builder, no DB-specific SQL except `json` columns which map to `text` on SQLite).
**Conventions:** `company_id` ON EVERY table, `foreignId(...)->constrained()->nullOnDelete()` for optional references, `softDeletes()` on business entities, `timestamps()`, explicit composite indexes for tenant-scoped filters.
**Naming:** Odoo-faithful `crm_leads` unified table (`type='lead'|'opportunity'`), `res_partners` shared customer/contact table.

---

## 1. Entity relationship diagram

```mermaid
erDiagram
    COMPANIES ||--o{ RES_PARTNERS : owns
    COMPANIES ||--o{ CRM_LEADS : owns
    COMPANIES ||--o{ CRM_STAGES : owns
    COMPANIES ||--o{ CRM_TEAMS : owns
    COMPANIES ||--o{ CRM_SOURCES : owns
    COMPANIES ||--o{ CRM_CAMPAIGNS : owns
    COMPANIES ||--o{ CRM_MEDIUMS : owns
    COMPANIES ||--o{ CRM_ACTIVITY_TYPES : owns
    COMPANIES ||--o{ CRM_ASSIGNMENT_RULES : owns
    COMPANIES ||--o{ CRM_AUDIT_LOGS : owns

    USERS ||--o{ CRM_LEADS : "assigned/salesperson"
    USERS ||--o{ CRM_ACTIVITIES : responsible
    USERS ||--o{ CRM_NOTES : author
    USERS ||--o{ CRM_TEAM_MEMBERS : member

    RES_PARTNERS ||--o{ RES_PARTNERS : "parent company"
    RES_PARTNERS ||--o{ CRM_LEADS : "customer/contact"
    RES_PARTNERS ||--o{ CRM_ACTIVITIES : subject
    RES_PARTNERS ||--o{ CRM_NOTES : subject
    RES_PARTNERS ||--o{ CRM_ATTACHMENTS : subject

    CRM_TEAMS ||--o{ CRM_TEAM_MEMBERS : has
    CRM_TEAMS ||--o{ CRM_LEADS : pipeline
    CRM_TEAMS ||--o{ CRM_STAGE_TEAM : "stage access"
    CRM_TEAMS ||--o{ CRM_TEAM_TARGETS : targets
    CRM_TEAMS ||--o{ CRM_ASSIGNMENT_RULES : routes

    CRM_STAGES ||--o{ CRM_STAGE_TEAM : "allowed for"
    CRM_STAGES ||--o{ CRM_LEADS : "current stage"
    CRM_STAGES ||--o{ CRM_STAGE_HISTORIES : "to/from"

    CRM_LEADS ||--o{ CRM_LEAD_TAG : tagged
    CRM_LEADS ||--o{ CRM_STAGE_HISTORIES : transitions
    CRM_LEADS ||--o{ CRM_ASSIGNMENT_HISTORIES : assignments
    CRM_LEADS ||--o| CRM_LEAD_CONVERSIONS : "conversion record"
    CRM_LEADS ||--o{ CRM_ACTIVITIES : scheduled
    CRM_LEADS ||--o{ CRM_NOTES : "communication log"
    CRM_LEADS ||--o{ CRM_ATTACHMENTS : files
    CRM_LEADS ||--o{ CRM_FOLLOWERS : subscribers
    CRM_LEADS ||--o{ CRM_QUOTATION_LINKS : quotations
    CRM_LEADS }o--o| CRM_LOST_REASONS : "lost reason"
    CRM_LEADS }o--o| CRM_RECURRING_PLANS : "recurring plan"
    CRM_LEADS }o--o| CRM_SOURCES : "utm source"
    CRM_LEADS }o--o| CRM_MEDIUMS : "utm medium"
    CRM_LEADS }o--o| CRM_CAMPAIGNS : "utm campaign"

    CRM_ACTIVITY_TYPES ||--o{ CRM_ACTIVITIES : categorises
    CRM_NOTES ||--o{ CRM_ATTACHMENTS : attached

    COMPANIES {
        bigint id PK
        string code UK
        string currency_code
    }
    RES_PARTNERS {
        bigint id PK
        bigint company_id FK
        bigint parent_id FK "self, nullable"
        boolean is_company
        string name
        string email
        string phone
        string type
    }
    CRM_LEADS {
        bigint id PK
        bigint company_id FK
        string reference "UK per company"
        enum type "lead|opportunity"
        bigint partner_id FK "nullable"
        bigint stage_id FK "nullable"
        bigint user_id FK "nullable"
        bigint team_id FK "nullable"
        decimal expected_revenue
        decimal weighted_revenue "recomputed"
        decimal probability "0..100"
        datetime date_conversion
    }
    CRM_STAGES {
        bigint id PK
        bigint company_id FK
        int sequence
        boolean is_won
        decimal probability "0..100"
    }
    CRM_LEAD_CONVERSIONS {
        bigint id PK
        bigint company_id FK
        bigint source_lead_id FK "UNIQUE - idempotency"
        bigint partner_id FK
        bigint converted_by FK
    }
    CRM_STAGE_HISTORIES {
        bigint id PK
        bigint company_id FK
        bigint lead_id FK
        bigint from_stage_id FK
        bigint to_stage_id FK
        bigint changed_by FK
    }
    CRM_ASSIGNMENT_HISTORIES {
        bigint id PK
        bigint company_id FK
        bigint lead_id FK
        bigint from_user_id FK
        bigint to_user_id FK
        string assignment_type
    }
    CRM_AUDIT_LOGS {
        bigint id PK
        bigint company_id FK
        bigint user_id FK
        string action
        string entity_type
        text before
        text after
    }
```

---

## 2. Existing schema repairs (`2026_12_26_000001_repair_crm_leads_schema.php`)

| Defect in `2026_12_19_000004_create_crm_leads_table.php` | Repair |
|---|---|
| `partner_id`, `stage_id`, `lost_reason_id`, `recurring_plan_id` are `NOT NULL` despite `onDelete('set null')` and nullable validation | Drop FK, alter to nullable, re-add `nullOnDelete()` |
| `phone_state`, `email_state` are `boolean` but API expects `normal\|warning\|invalid` | Change to `string(20) default('normal')` |
| No unique human-readable lead reference | Add `reference` string(40) nullable + unique `(company_id, reference)` |
| Missing commercial/company & integration fields | Add `partner_name`, `industry`, `currency_code`, `weighted_revenue`, `date_last_stage_update`, `last_contact_at`, `next_activity_at`, `created_by`, `updated_by`, `converted_from_id`, `probability_manual` boolean |
| No soft delete / archival | Add `deleted_at`, `archived_at`, index `(company_id, archived_at)` |
| Missing tenant-scoped performance indexes | Add composite indexes `(company_id, type, status)`, `(company_id, stage_id)`, `(company_id, user_id)`, `(company_id, team_id)`, `(company_id, expected_closing)`, `(company_id, date_conversion)` |

`crm_stages` gains `probability` (`unsignedDecimal(5,2) default 0`), `is_active` alignment with existing `active`.

---

## 3. Extended `res_partners` (`2026_12_26_000002_extend_res_partners_for_crm.php`)

Extends the minimal HR foundation table into Odoo-style company + contact hierarchy:

- `parent_id` (`foreignId()->nullable()->constrained('res_partners')->nullOnDelete()`), `is_company` boolean, `contact_type` (`company|individual`), `is_customer`, `is_vendor`, `industry`, `customer_category`, `function`, `website`, `currency_code`, `salesperson_id` (`users`), `billing_address`, `shipping_address`, `city`, `state_region`, `postal_code`, `country`, `notes`, `active`, `deleted_at`, `created_by`, `updated_by`.
- Indexes: `(company_id, is_company)`, `(company_id, parent_id)`, `(company_id, normalized_email)` via generated/stored lowercase email `email_normalized`, `(company_id, phone)`.
- Duplicate prevention: application-level normalized email + phone + company name check within tenant (SQLite-compatible, no unique index on nullable email).

---

## 4. New tables (`2026_12_26_000003_create_crm_relationship_tables.php`)

| Table | Columns (besides `id`, `company_id`, `timestamps`) | Constraints / indexes |
|---|---|---|
| `crm_sources` | `name`, `code`, `description`, `active` | unique `(company_id, code)` |
| `crm_campaigns` | `name`, `code`, `source_id`, `budget`, `starts_at`, `ends_at`, `description`, `active` | unique `(company_id, code)` |
| `crm_mediums` | `name`, `code`, `description`, `active` | unique `(company_id, code)` |
| `crm_activity_types` | `name`, `category` (`call,email,meeting,todo,followup,custom`), `color`, `default_duration_minutes`, `active` | unique `(company_id, name)` |
| `crm_stage_histories` | `lead_id`, `from_stage_id`, `to_stage_id`, `from_probability`, `to_probability`, `changed_by`, `reason`, `occurred_at` | index `(company_id, lead_id, occurred_at)` |
| `crm_assignment_histories` | `lead_id`, `from_user_id`, `to_user_id`, `from_team_id`, `to_team_id`, `assigned_by`, `assignment_type` (`manual,bulk,auto,conversion`), `note`, `occurred_at` | index `(company_id, lead_id, occurred_at)`, `(company_id, to_user_id)` |
| `crm_lead_conversions` | `source_lead_id`, `opportunity_id`, `partner_id`, `contact_id`, `from_user_id`, `to_user_id`, `from_team_id`, `to_team_id`, `converted_by`, `notes`, `converted_at` | **unique `source_lead_id`** (idempotency guarantee) |
| `crm_audit_logs` | `user_id`, `action`, `entity_type`, `entity_id`, `before` (json), `after` (json), `ip_address` | index `(company_id, entity_type, entity_id)`, `(company_id, created_at)` |
| `crm_notes` | `lead_id` nullable, `partner_id` nullable, `author_id`, `type` (`internal_note,call,email,meeting,system`), `subject`, `body`, `is_pinned` | index `(company_id, lead_id)`, `(company_id, partner_id)` |
| `crm_attachments` | `lead_id`, `partner_id`, `note_id`, `original_name`, `stored_name`, `mime_type`, `size_bytes`, `uploaded_by` | index `(company_id, lead_id)`; private storage only |
| `crm_followers` | `res_type` (`lead,partner`), `res_id`, `user_id`, `reason` | unique `(company_id, res_type, res_id, user_id)` |
| `crm_assignment_rules` | `name`, `team_id`, `source_id`, `campaign_id`, `medium_id`, `country`, `max_leads_per_user`, `priority`, `assignment_mode` (`round_robin,least_loaded,manual`), `active` | index `(company_id, active, priority)` |
| `crm_team_targets` | `team_id`, `period_start`, `period_end`, `revenue_target`, `leads_target`, `won_target`, `notes` | unique `(company_id, team_id, period_start)` |
| `crm_quotation_links` | `opportunity_id`, `partner_id`, `sales_order_id` nullable, `quotation_number`, `amount`, `status`, `linked_by`, `linked_at` | unique `(company_id, opportunity_id, quotation_number)` |

`crm_leads` also gains `source_id`, `medium_id`, `campaign_id` nullable FKs to the UTM tables (legacy `source`, `medium`, `campaign` strings retained for backward compatibility).

`crm_activities` is extended (`2026_12_26_000004_extend_crm_activities_and_teams.php`):
- `lead_id` → nullable (activities on customers), `partner_id` FK nullable, `activity_type_id` FK nullable, `user_id` responsible FK nullable, `due_at` datetime, `reminder_at` datetime, `completed_at` datetime, `completed_by` FK nullable, `rescheduled_from` datetime, `outcome`, `priority`, `cancelled_at`, `deleted_at` soft deletes.
- `type` enum extended to `call,email,meeting,todo,followup,custom` (backward compatible with `call,meeting,email,note`; legacy `note` mapped to `todo`).
- `crm_teams` gains `leader_id` (`users`), `assignment_enabled`, `assignment_max`, `active`, `deleted_at`; `crm_team_members` gains `assignment_optout`, `assignment_domain`, `assignment_max` if absent.

---

## 5. Business invariants enforced server-side

1. `weighted_revenue = round(expected_revenue * probability / 100, 2)` recomputed on every lead create/update, stage transition, and won/lost action.
2. `0 <= probability <= 100`; won stage ⇒ `probability = 100`; lost ⇒ `probability = 0`, `active = false`, `lost_reason_id` required.
3. Stage transition validates target stage belongs to company, is active, is allowed for the lead's team (`crm_stage_team` empty = global), and never moves an archived/lost lead without explicit `crm.reopen`.
4. `crm_lead_conversions.source_lead_id` is UNIQUE; conversion runs in `DB::transaction` with `lockForUpdate`; repeated conversion returns the existing conversion record instead of creating a duplicate opportunity.
5. Customer dedupe by normalized email / phone / company name within tenant before creating `res_partners`.
6. All queries use `CrmAccess::scopeQuery()` (tenant + role scope), never raw unscoped `::all()`.
7. Every mutation writes an immutable `crm_audit_logs` row.

---

## 6. Migration sequence

```
2026_12_26_000001_repair_crm_leads_schema.php
2026_12_26_000002_extend_res_partners_for_crm.php
2026_12_26_000003_create_crm_relationship_tables.php
2026_12_26_000004_extend_crm_activities_and_teams.php
2026_12_26_000005_seed_crm_configuration.php
```

`000005` seeds idempotent defaults per company: stages (New 10%, Qualified 25%, Proposition 50%, Negotiation 75%, Won 100%, Lost 0%) with `crm_stage_team` global, activity types, lost reasons, UTM sources/mediums, assignment rules.
