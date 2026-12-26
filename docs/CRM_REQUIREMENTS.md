# XobiyaERP CRM — Requirements & Gap Analysis

**Status:** Phase 1 baseline established 2026-12-26
**Stack:** React 19 + TypeScript + Vite + Tailwind CSS 4 (`frontend/`), Laravel 13 + PHP 8.4 + Sanctum + SQLite (`backend/`).
**Design reference:** `docs/ODOO_CRM_SOURCE_ANALYSIS.md`.

---

## 1. Existing baseline (verified in repository)

### 1.1 Backend already present
- Migrations `2026_12_19_000001..000013`: `crm_stages`, `crm_teams`, `crm_team_members`, `crm_leads`, `crm_lost_reasons`, `crm_recurring_plans`, `crm_tags`, `crm_lead_tag`, `crm_activities`, `crm_settings`, `crm_scoring_frequencies`, `crm_scoring_fields`, `crm_stage_team`.
- `res_partners` (minimal: `company_id`, `name`, `email`, `phone`, `type`) created in `2026_12_24_000001_create_hr_foundation_tables.php`.
- `companies`, `users` (+ `company_id`, `is_super_admin`, `status`), `hr_audit_logs`, `hr_notifications`, `hr_attachments` created in the same HR foundation migration.
- Models: `CrmLead`, `CrmStage`, `CrmTeam`, `CrmTeamMember`, `CrmStageTeam`, `CrmTag`, `CrmLostReason`, `CrmActivity`, `CrmSetting`, `CrmRecurringPlan`, `CrmScoringField`, `CrmScoringFrequency`.
- Controllers under `backend/app/Http/Controllers/Api/Crm/`: `CrmLeadController` (index/show/store/update/destroy/convert/markWon/markLost/restore/checkDuplicates/bulkAction), plus read-only/config CRUD for stages, teams, lost reasons, tags, settings, activities, scoring fields/frequencies.
- Routes in `backend/routes/api.php`: `apiResources` for `leads`, `stages`, `teams`, `lost-reasons`, `recurring-plans`, `tags`, `settings`, `activities`, `scoring-frequencies`, `scoring-fields`; custom `leads/{lead}/{convert,mark-won,mark-lost,restore}`.

### 1.2 Frontend already present
- `frontend/src/pages/crm/Crm.tsx` — 4-section shell (`Leads`, `Pipeline`, `Reports`, `Settings`) with a global search header.
- `LeadsKanban.tsx` — actually a **table** with 3-field create form, client-side search, bulk action buttons, row actions.
- `PipelineView.tsx` — read-only stage cards grouped from `/api/leads` in the browser (no drag-and-drop, no backend stage transitions).
- `CrmReports.tsx` — computes all metrics in the browser from up to 1000 `/api/crm/leads` rows (wrong path vs route registration `/api/leads`).
- `CrmSettings.tsx` — settings/config view.
- Shared primitives in `frontend/src/components/ui/`: `badge`, `button`, `card`, `input`, `select`, `table`, `SidebarNav`, `use-toast`; states: `EmptyState`, `ErrorState`, `OfflineState`, `Skeleton`.
- `@` alias maps to `frontend/src/` in both `vite.config.ts` and `tsconfig.json`. Installed chart library: `recharts` 3.8.1; icons: `lucide-react` 0.546.0; query: `@tanstack/react-query` 5.

### 1.3 Baseline verification
- `npm run build` in `frontend/`: **passes**.
- `php vendor/bin/phpunit` in `backend/`: **passes (21 tests, 252 assertions)**.
- `php backend/artisan migrate:status`: all 40 migrations **Ran**.

---

## 2. Gap analysis (existing vs required)

| Area | Required | Existing state | Gap / defect |
|---|---|---|---|
| Auth on CRM routes | Backend authorization on every protected operation | `Route::apiResources` for CRM have **no `auth:sanctum` middleware** | Critical: unauthenticated read/write/delete of all CRM data |
| Tenant / company isolation | Every query scoped by `company_id` | Only `CrmLeadController::update/destroy` check company; `index`, `show`, `store`, `convert`, `markWon`, `markLost`, `restore`, `bulkAction`, and all other CRM controllers have none | Critical cross-tenant data leak |
| Role-based permissions | CRM Administrator, Manager, Sales Manager, Salesperson, Team Leader, Viewer with granular permissions | `HrAccess` covers HR roles only; no CRM permissions | Missing entirely |
| Record-level visibility | Assigned / team / all leads | None | Missing |
| Nullable FKs in `crm_leads` | `partner_id`, `stage_id`, `lost_reason_id`, `recurring_plan_id` optional | Declared `foreignId()->constrained()` (NOT NULL) while controller validates them nullable; `onDelete('set null')` impossible | Lead creation without partner/stage fails at DB level |
| `phone_state` / `email_state` | Contact quality state | Declared `boolean` (SQLite integer) but validated as `in:normal,warning,invalid` | Data corruption / validation failure |
| Lead reference number | Unique `CRM-YYYY-####` per company | Missing | Missing |
| Stage probability + weighted revenue | `expected_revenue × probability / 100` auto-recalculated | `probability` exists but is never synced with stage; `prorated_revenue` never computed; no `weighted_revenue` | Missing |
| Pipeline Kanban | Drag-and-drop, stage counts/values, server-persisted transitions, history, transition rules | Read-only cards; no drag-and-drop; no transition endpoint; no history | Missing |
| Lead conversion | Transactional, dedupe partner/contact, idempotent, link existing records, preserve original lead, history | `convert()` demands `probability == 100`, then creates a **new opportunity with `won_status='won'`** (business-invalid), no transaction, no dedupe, no idempotency, no history | Broken |
| Won / lost semantics | Won stage + 100%; lost = reason + 0%, reopen with authorization | `markWon` sets `won_status='won'` without stage; `markLost` sets `status='lost'`; `restore` unconditionally allowed | Incomplete |
| Customers & Contacts | Company + individual hierarchy, billing/delivery addresses, sales history, related leads/opps/quotes, duplicate prevention | `res_partners` has 5 columns; no controllers, models, or UI | Missing |
| Sales teams | Leader, members, targets, pipeline, performance, visibility, assignment rules | Tables + read-only index/show; no create/update, no leader, no targets, no rules | Missing |
| Activities | Call/email/meeting/todo/followup/custom, responsible user, due date, reminders, complete/reschedule, calendar, overdue | `crm_activities` only supports `call,meeting,email,note`; no responsible user, completion, reschedule, calendar view, overdue tracking; `CrmActivityController` only index/store | Partial |
| Lost opportunity reports | Lost reason config, history, analysis, reopen, lost revenue by reason | Only basic count by reason in browser | Partial |
| Sources / Campaigns / Mediums | Configurable records, attribution, campaign performance, revenue by campaign | Only free-text `source`, `medium`, `campaign` strings on `crm_leads` | Partial |
| Communication history | Internal notes, timeline, attachments, followers, mentions, integration-ready email | None | Missing |
| Assignment history & bulk assignment | Ownership change log, manual/bulk/automatic assignment | None | Missing |
| Dashboard | 17 real DB-backed KPIs + date/team/user filters | None (browser-computed summary in `CrmReports`) | Missing |
| Backend reporting | Real SQL aggregation, date/salesperson/team filters, export | Browser-side aggregation over capped 1000 rows; broken `/api/crm/leads` path | Missing |
| Import / Export | CSV lead import and export | None | Missing |
| Audit log | Protected operations recorded | `hr_audit_logs` exists for HR only | Missing for CRM |
| Frontend navigation | 13 CRM sections per spec | 4 sections; some API calls use `/api/crm/...` while routes are `/api/...` | Missing / broken paths |
| Attachment security | Secure storage & authorized download | None | Missing |

---

## 3. Functional requirements (prioritised)

### P0 — Foundation, correctness, security
- **FR-01** All `/api/crm/*` and legacy `/api/leads`, `/api/stages`, `/api/teams`, `/api/activities`, etc. routes require `auth:sanctum`.
- **FR-02** Every CRM query is scoped to `auth()->user()->company_id` unless `is_super_admin` with explicit company filter; no cross-tenant reads/writes.
- **FR-03** `CrmAccess` enforces role permissions and record-level scope (assigned / team / all) on **every** protected operation.
- **FR-04** Migrations repair `crm_leads` FK nullability and `phone_state`/`email_state` types; add `reference`, `partner_name`, `industry`, `currency_code`, `weighted_revenue`, `date_last_stage_update`, `last_contact_at`, `next_activity_at`, `created_by`, `updated_by`, `converted_from_id`, soft deletes.
- **FR-05** Every create/update recalculates `weighted_revenue = round(expected_revenue × probability / 100, 2)` server-side.
- **FR-06** Every audited mutation writes a row to `crm_audit_logs` (company, user, action, entity, before/after, IP).

### P1 — Core CRM workflows
- **FR-07 Leads**: full fields per spec, reference generation, duplicate detection by normalized email/phone/company name, search/filter/sort/pagination, bulk assignment, bulk safe updates, CSV import/export, qualification, archive/restore, delete by permission.
- **FR-08 Lead conversion**: transactional; validates lead (active, type=lead, not already converted); finds or creates company + contact with duplicate prevention; links to existing records when supplied; sets `type='opportunity'`, `date_conversion`, stage from target team, responsible user; preserves original lead; writes `crm_lead_conversions` with unique `source_lead_id` (idempotent); writes assignment + stage history; cannot create duplicate opportunities on repeated calls.
- **FR-09 Opportunities**: CRUD, stage transitions with validation (no skip into won without required probability, no unauthorized transitions), probability auto-sync from stage unless manually overridden, won/lost outcomes, lost reason + feedback, authorized reopen, full stage history.
- **FR-10 Pipeline**: stages ordered by sequence with probability, fold, `is_won`, requirements, team restrictions; Kanban drag-and-drop persisting via `POST /api/crm/opportunities/{opportunity}/stage`; stage count, expected and weighted totals; group by salesperson/team/stage/closing date; quick create.
- **FR-11 Customers & Contacts**: extend `res_partners` with hierarchy (`parent_id`, `is_company`), billing/delivery addresses, industry, customer category, tags, salesperson, soft deletes; duplicate detection; related leads/opportunities/activities/notes/sales orders/invoices; integration links to Sales & Accounting.
- **FR-12 Sales Teams**: CRUD with leader, members, targets, assignment rules, team pipeline & performance, team-based visibility.
- **FR-13 Activities**: configurable types (call, email, meeting, to-do, follow-up, custom), linked to lead/opportunity/customer, responsible user, due date, reminders, completion, rescheduling, history, overdue detection, calendar view.
- **FR-14 Lost Opportunities**: lost reason config, lost history, analysis, lost revenue, reopen with authorization.
- **FR-15 Sources / Campaigns / Mediums**: CRUD, UTM attribution on leads/opportunities, source conversion rate, campaign performance & revenue.
- **FR-16 Communication**: internal notes, unified timeline (notes + activities + stage/assignment/conversion history), attachments with secure upload/download, followers, integration-ready email provider interface (no simulated sends).

### P2 — Analytics, automation, integration
- **FR-17 Dashboard**: all 17 required KPIs from real SQL queries, with date range, team, and user filters.
- **FR-18 Reports**: lead generation, conversion, pipeline, won/lost, forecast, salesperson & team performance, source & campaign performance, activity completion, overdue activities, average sales cycle, win rate; filters + CSV export.
- **FR-19 Automation**: manual/bulk/round-robin quota-based automatic assignment (`crm_assignment_rules`), assignment history, upcoming/overdue activity + closing-date + inactive-opportunity notifications (via existing `hr_notifications`).
- **FR-20 Integrations**: won opportunity → quotation/sales order link (`crm_quotation_links`), shared customer records with Sales/Purchase/Accounting, shared activity service and notifications.

---

## 4. Role & permission matrix (`CrmAccess`)

Permissions are strings enforced server-side; roles map to permission sets as in `HrAccess` style.

| Permission | crm_admin | crm_manager | sales_manager | sales_team_leader | salesperson | crm_viewer |
|---|:--:|:--:|:--:|:--:|:--:|:--:|
| `crm.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `crm.lead.view_assigned` | ✓ | ✓ | ✓ | ✓ | ✓ | — |
| `crm.lead.view_team` | ✓ | ✓ | ✓ | ✓ | — | — |
| `crm.lead.view_all` | ✓ | ✓ | ✓ | — | — | ✓ (read-only all) |
| `crm.lead.create` / `crm.lead.edit` | ✓ | ✓ | ✓ | ✓ | ✓ | — |
| `crm.lead.delete` | ✓ | ✓ | ✓ | — | — | — |
| `crm.lead.assign` | ✓ | ✓ | ✓ | ✓ | — | — |
| `crm.lead.convert` | ✓ | ✓ | ✓ | ✓ | ✓ | — |
| `crm.opportunity.manage` | ✓ | ✓ | ✓ | ✓ | ✓ | — |
| `crm.stage.configure` | ✓ | ✓ | ✓ | — | — | — |
| `crm.team.manage` | ✓ | ✓ | ✓ | — | — | — |
| `crm.customer.manage` | ✓ | ✓ | ✓ | ✓ | ✓ | — |
| `crm.activity.manage` | ✓ | ✓ | ✓ | ✓ | ✓ | — |
| `crm.report.view` | ✓ | ✓ | ✓ | ✓ | ✓ (own) | ✓ |
| `crm.export` | ✓ | ✓ | ✓ | — | — | — |
| `crm.configuration.manage` | ✓ | ✓ | ✓ | — | — | — |
| `crm.reopen` | ✓ | ✓ | ✓ | — | — | — |

Record visibility is intersected with permission scope: `viewer` may read only within company (no PII editing), `salesperson` sees own + unassigned leads and team opportunities where configured, `team_leader` sees team records, `manager`/`admin` see all company records. Super admin (`is_super_admin`) bypasses scope but is still restricted to the selected company unless explicitly querying another company.

---

## 5. Explicit non-goals / integration-ready placeholders

- **Outbound email sending / mail server configuration**: no SMTP or transactional mail is implemented; `crm_notes` and `crm_attachments` provide the storage/timeline, and an `EmailDeliveryInterface` hook is reserved for a future provider. No fake "email sent" state.
- **Odoo Enterprise forecasting/predictive lead scoring**: not implemented; deterministic stage probability is used instead.
- **Marketing automation**: campaign/source attribution and reporting only.

---

## 6. Acceptance criteria per phase

Each phase is complete only when:
1. Migrations run cleanly on a fresh DB and on the existing seeded DB.
2. PHPUnit feature tests for the phase pass (`php vendor/bin/phpunit`).
3. `npm run build` and `npm run lint` pass (with type gap reported if any).
4. Documentation (`CRM_API_DOCUMENTATION.md`, `CRM_TESTING_REPORT.md`) is updated with verified results.
