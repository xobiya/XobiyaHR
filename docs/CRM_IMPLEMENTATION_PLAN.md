# XobiyaERP CRM — Implementation Plan

Phased execution with a verification gate after every phase: `php vendor/bin/phpunit`, `npm run build`, `npm run lint` (report type-check gaps honestly), and update of `docs/CRM_API_DOCUMENTATION.md` + `docs/CRM_TESTING_REPORT.md`.

| Phase | Scope | Deliverables | Gate |
|---|---|---|---|
| 1 | Odoo + XobiyaERP investigation | `ODOO_CRM_SOURCE_ANALYSIS.md`, `CRM_REQUIREMENTS.md`; baseline build/test/migrate | Done |
| 2 | Requirements + DB + architecture | `CRM_DATABASE_DESIGN.md`, `CRM_ARCHITECTURE.md`, this plan | Current |
| 3 | Foundation migrations + customers/contacts + `CrmAccess` + audit + secured routes | 5 migrations, Eloquent models, `CrmAccess`, `EnsureCrmPermission`, `CrmAudit`, `CrmPartnerService`, `CrmCustomerController`, `CrmContactController`, `CrmConfigurationController` | PHPUnit migration/RBAC/tenant/customer tests |
| 4 | Leads + assignment | `CrmLeadService`, `CrmAssignmentService`, `CrmLeadController` rewrite, duplicate detection, bulk actions, CSV import/export | PHPUnit lead/assignment/duplicate/bulk tests |
| 5 | Opportunities + pipeline + conversion | `CrmPipelineService`, `CrmConversionService`, `CrmOpportunityController`, stage transitions + history, idempotent conversion, won/lost/reopen, quotation link | PHPUnit conversion/pipeline/weighted-revenue tests |
| 6 | Activities + follow-ups + communication | `CrmActivityService`, `CrmAttachmentService`, controllers for activities, notes, timeline, followers, attachments, notifications | PHPUnit activity/attachment/timeline tests |
| 7 | Sales teams + config + sources/campaigns | Team CRUD, leader/members/targets, assignment rules, UTM CRUD, stage config, auto-assignment job | PHPUnit team/config/auto-assignment tests |
| 8 | Dashboard + reporting | `CrmReportingService`, 17 SQL KPIs, pipeline/lost/source/campaign/activity reports, CSV export | PHPUnit dashboard/report SQL tests |
| 9 | Frontend 13-section CRM | Replace `Crm.tsx` + modular section components with real DB-backed UI, drag-and-drop pipeline, dashboard charts | `npm run build`, `npm run lint`, API path audit |
| 10 | Full QA + docs | Full PHPUnit suite, final API & testing reports, README update | All gates green |

---

## Risk controls

- **Migrations on existing DB**: all new migrations additive except `crm_leads` FK nullability/type repairs; those use `dropForeign` guarded by `Schema::hasColumn` and are reversible in `down()`.
- **Backward compatibility**: legacy `/api/leads`, `/api/stages`, `/api/teams`, `/api/activities` paths remain available but are now authenticated and tenant-scoped.
- **SQLite portability**: avoid raw MySQL-only functions; use query builder aggregates compatible with SQLite (`SUM`, `COUNT`, `AVG`, `CASE WHEN`, `strftime` where required).
- **No scope creep into outbound email**: note/timeline storage only; email gateway interface reserved without fake delivery.
