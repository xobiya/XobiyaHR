# XobiyaERP CRM — Architecture

## 1. Layered design

```
frontend/src/pages/crm/           13 CRM sections (React 19 + TS + Tailwind 4)
        │  useApi() -> /api/crm/* (sanctum bearer)
        ▼
backend/routes/crm.php             auth:sanctum + crm.permission:<perm> on EVERY route
        ▼
backend/app/Http/Controllers/Api/Crm/*   thin HTTP layer (validation, pagination, responses)
        ▼
backend/app/Services/Crm/*         business invariants, transactions, aggregation
        ├── CrmAccess              RBAC + tenant/record scoping
        ├── CrmAudit               immutable audit + shared notifications
        ├── CrmLeadService         lead lifecycle, weighted revenue, dedupe
        ├── CrmConversionService   idempotent in-place lead -> opportunity conversion
        ├── CrmPipelineService     stage transition validation + history
        ├── CrmPartnerService      company/contact hierarchy + dedupe
        ├── CrmAssignmentService   manual/bulk/round-robin quota assignment
        ├── CrmActivityService     activities, reminders, completion/reschedule
        ├── CrmAttachmentService   private file storage + authorized download
        └── CrmReportingService    real SQL dashboard KPIs + report aggregations
        ▼
backend/app/Models/*               Eloquent models with company global scopes
        ▼
SQLite / MySQL / PostgreSQL
```

---

## 2. Security model (server-side only)

- **`EnsureCrmPermission` middleware** mirrors `EnsureHrPermission`: reads `CrmAccess::can($user, $permission)` and returns 401/403 with an audit entry on denial. Multiple permissions separated by `|` (OR).
- **`CrmAccess`** role→permission matrix implementing the 6 CRM roles (`crm_admin`, `crm_manager`, `sales_manager`, `sales_team_leader`, `salesperson`, `crm_viewer`) plus legacy `admin`/`super-admin`/`manager` aliases with full access. `is_super_admin` grants full permissions but still requires an explicit `company_id` for cross-company operations.
- **Global company scope** on CRM models via a reusable `CompanyScoped` trait applying `where('company_id', auth()->user()->company_id)` (or requested company when super admin explicitly scopes). Internal services use `withoutGlobalScopes()` with explicit company predicates only for cross-tenant-safe system tasks.
- **Record-level visibility** for `crm_leads` derived from the permission set:
  - `crm.lead.view_all`: all company leads.
  - `crm.lead.view_team`: `team_id IN (user's teams)` OR `user_id = me` OR `user_id IS NULL`.
  - `crm.lead.view_assigned` only: `user_id = me` OR `user_id IS NULL` OR (`team_id IN user's teams` AND `type = 'opportunity'`).
  - `crm_viewer`: read-only all within company, no mutations.
- **Never trust client `company_id`/`user_id` for authorization**: they are validated against the authenticated user's company and permission scope.
- **Private attachments**: stored under `storage/app/private/crm/{company_id}/`, downloaded through `GET /api/crm/attachments/{id}/download` after company + record visibility check; MIME allowlist + 5 MB limit; original filename sanitized on `Content-Disposition`.

---

## 3. Core workflows

### 3.1 Weighted revenue
`CrmLeadService::recalculate($lead)` computes `weighted_revenue = round(expected_revenue * probability / 100, 2)` on create, update, stage change, mark-won, mark-lost, and conversion. `probability` comes from `crm_stages.probability` when `probability_manual = false`; manual override (`probability_manual = true`) is preserved until explicitly reset.

### 3.2 Stage transitions
`CrmPipelineService::moveToStage($lead, $stageId, $reason)`:
1. Authorize `crm.opportunity.manage` + record scope.
2. Validate stage belongs to same company, `active`, and is allowed for the lead's team (`crm_stage_team` empty = global).
3. Reject transitions on archived/lost leads without reopen.
4. Snapshot `before`, update `stage_id`, `probability`, `weighted_revenue`, `date_last_stage_update`, `status`, `won_status`.
5. Insert `crm_stage_histories` row, `crm_audit_logs` row, and notify assigned user if entering won/lost stage.
6. Return updated lead + stage totals.

### 3.3 Idempotent lead conversion
`CrmConversionService::convert($lead, $payload)`:
```
DB::transaction(function () {
    $lead = CrmLead::whereKey($id)->lockForUpdate()->firstOrFail();
    if ($lead->type === 'opportunity') {
        $existing = CrmLeadConversion::where('source_lead_id', $lead->id)->first();
        return ['idempotent' => true, 'conversion' => $existing, 'lead' => $lead];
    }
    reject if ! $lead->active || status === 'lost';
    $partner = CrmPartnerService::resolveOrCreate($payload, $lead); // dedupe by email/phone/name
    $teamId = $payload['team_id'] ?? $lead->team_id;
    $stageId = resolve first active allowed non-won stage for team;
    $userId = $payload['user_id'] ?? $lead->user_id ?? auto-assignment;
    update lead in place: type='opportunity', date_conversion=now, partner_id, stage_id,
        team_id, user_id, probability from stage, weighted_revenue, status='qualified';
    create crm_lead_conversions with UNIQUE source_lead_id;
    insert crm_stage_histories + crm_assignment_histories + crm_audit_logs;
});
```
Preserves the original lead (same ID, all history, notes, activities, attachments), prevents duplicate opportunities under concurrency (row lock + unique key), and never auto-wins the opportunity.

### 3.4 Partner / contact hierarchy
`CrmPartnerService` maps `is_company=true` + `parent_id=null` to a **Customer/Company** and `is_company=false` + `parent_id=<company>` to a **Contact**. Existing `res_partners` records are reused by normalized email/phone/name within company before creating new ones. Shared with Sales, Purchase, and Accounting via the same `res_partners` table; quotation links recorded in `crm_quotation_links`.

### 3.5 Activities & notifications
Activities support `call`, `email`, `meeting`, `todo`, `followup`, `custom`; due/reminder dates; responsible user; completion (`completed_at`, `completed_by`, `outcome`) and rescheduling (`rescheduled_from`). Shared `hr_notifications` table delivers in-app notifications for due/overdue activities, upcoming close dates, and stale opportunities; `CrmAudit::notify()` writes them. No outbound email is fabricated.

---

## 4. API surface overview

All routes live under `backend/routes/crm.php` (included from `routes/api.php`) with prefix `/api/crm`, plus legacy aliases `/api/leads`, `/api/stages`, `/api/teams`, `/api/activities` mapped to the secured controllers for backward compatibility. Full contract: `docs/CRM_API_DOCUMENTATION.md`.

---

## 5. Frontend architecture

- `frontend/src/pages/crm/Crm.tsx` hosts 13 sections with URL-synced tabs and a shared `useCrmData()` React Query hook:
  `dashboard`, `leads`, `opportunities`, `pipeline`, `customers`, `contacts`, `teams`, `activities`, `lost`, `sources`, `communication`, `reports`, `configuration`.
- All API calls go through `useApi()` from `@/lib/api` with paths beginning `/api/crm/...` (normalizePath strips duplicate `/api`).
- Native HTML5 drag-and-drop on `PipelineView.tsx` calls `POST /api/crm/opportunities/{id}/stage`, then invalidates React Query caches; stage totals come from `GET /api/crm/pipeline`.
- Charts use installed `recharts`; icons use installed `lucide-react`; UI primitives from `frontend/src/components/ui/`; toasts via `useToast()` inside mounted `ToastProvider`.
- No new npm dependencies.

---

## 6. Integration boundaries

| Integration | Mechanism |
|---|---|
| Sales quotations | `crm_quotation_links` (opportunity ↔ `sales.order_number` / external quote ref) + `POST /api/crm/opportunities/{id}/quotation`; no fake order creation |
| Shared customers | `res_partners` shared by CRM, Sales, Purchase, Accounting; `GET /api/crm/customers/{id}/related` aggregates linked records |
| Activities & notifications | `crm_activities` + shared `hr_notifications` |
| Email delivery | Reserved `CrmEmailGateway` interface, not bound to a sender; notes are internal/system only |
| Odoo Enterprise forecasting | Explicitly excluded (see `CRM_REQUIREMENTS.md`) |
