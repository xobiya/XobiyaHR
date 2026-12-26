# XobiyaERP HR Implementation Plan

Controlled phases with an explicit verification gate after each phase. No phase proceeds until its gate passes and documented regressions are fixed.

| Phase | Deliverables | Verification Gate |
|---|---|---|
| **1. Investigation** | `docs/ODOO_HR_SOURCE_ANALYSIS.md`; verification of Odoo 19 CE modules and XobiyaERP stack | Read-only inspection complete; Odoo tree untouched |
| **2. Requirements & Design** | `docs/HR_REQUIREMENTS.md`, `docs/HR_DATABASE_DESIGN.md`, `docs/HR_ARCHITECTURE.md`, this plan | ER diagram, RBAC matrix, workflow maps, CE/EE distinctions documented |
| **3. Shared HR Foundation** | Foundation migrations (`companies`, `res_partners`, `users` tenant columns, `hr_audit_logs`, `hr_notifications`, `hr_attachments`), `HrScoped`, `HrAccess`, `EnsureHrPermission`, `HrAudit`, `HrStateMachine`, `HrController`, `routes/hr.php`; departments, job positions, work schedules, holidays, employees, documents, history, org chart | `php artisan migrate` on fresh SQLite DB; PHPUnit foundation + RBAC + tenant isolation tests pass |
| **4. Recruitment, Attendance, Time Off** | Requisitions, stages, applicants, interviews, offers, conversion; attendance, corrections, overtime, policies, ingest; leave types, allocations, requests, ledger, balances, calendar; schedulers | PHPUnit workflow, balance-concurrency, overlap, and conversion tests pass |
| **5. Contracts & Payroll** | Contract types, contracts, renewals, expiry jobs; salary structures/components, configurable statutory rules, payroll periods/batches, payslips/lines, `HrPayrollCalculator`, `HrAccountingBridge` | PHPUnit contract overlap, payroll math, statutory config, immutability, accounting integration tests pass |
| **6. Expenses, Appraisals, Skills & Training** | Expense categories/expenses/accounting; appraisal cycles/templates/goals/appraisals; skills, employee skills, certifications, programs, enrollments | PHPUnit expense approval/posting, appraisal weighting, enrollment/certification tests pass |
| **7. UI & Integration** | `frontend/src/pages/hr/*` full HR application (Overview, Employees, Departments, Job Positions, Recruitment, Attendance, Time Off, Contracts, Payroll, Expenses, Appraisals, Skills & Training, Reporting, Configuration); navigation wiring in `App.tsx` and `erpCatalog.ts`; types in `types.ts` | `npm run build` and `npm run lint` pass; every nav item maps to a live route and real endpoints |
| **8. QA & Documentation** | Full PHPUnit suite, security review (authZ, tenant isolation, file access), UI checks, `docs/HR_TESTING_REPORT.md`, README update | All tests pass; no unauthorized cross-tenant access; no dead UI actions; no Odoo modifications |

## Risk Controls
- **Preserve existing features:** legacy `/api/*` endpoints and existing pages remain functional; October/December 2026 CRM/accounting migrations are untouched.
- **Tenant columns:** `users.company_id` and `users.is_super_admin` added via additive migration with safe defaults so existing `admin@xobiya.com` continues to authenticate.
- **Financial safety:** statutory rules default to 0% with `requires_verification = true`; locked/posted payroll records are immutable.
- **Test environment:** PHPUnit added as a dev dependency; tests run against an isolated SQLite database with `RefreshDatabase`.
