# XobiyaERP HR Architecture

## 1. Existing Stack (Preserved)

| Layer | Technology | Location |
|---|---|---|
| Backend | Laravel 13.48, PHP 8.4, Sanctum 4.5 tokens | `backend/` |
| Database | SQLite (`backend/database.sqlite`) locally, MySQL configurable | `backend/database/migrations/` |
| Frontend | React 19, TypeScript, Vite 6, Tailwind CSS v4, React Router 6, TanStack Query 5, Recharts, lucide-react | `frontend/src/` |
| UI primitives | `badge.tsx`, `button.tsx`, `card.tsx`, `input.tsx`, `select.tsx`, `table.tsx`, `use-toast.tsx`, `Skeleton`, `EmptyState`, `ErrorState` | `frontend/src/components/ui/` |

`@` resolves to `frontend/src/` in both `vite.config.ts` and `tsconfig.json`. `API_BASE` ends in `/api`; `normalizePath()` in `frontend/src/lib/api.js` strips a duplicate `/api` prefix.

## 2. Backend Architecture

```
backend/
├── app/
│   ├── Http/
│   │   ├── Controllers/Api/Hr/
│   │   │   ├── HrController.php            # base: scope, validate, respond, audit
│   │   │   ├── HrOrganizationController.php
│   │   │   ├── HrEmployeeController.php
│   │   │   ├── HrRecruitmentController.php
│   │   │   ├── HrAttendanceController.php
│   │   │   ├── HrLeaveController.php
│   │   │   ├── HrContractController.php
│   │   │   ├── HrPayrollController.php
│   │   │   ├── HrExpenseController.php
│   │   │   ├── HrAppraisalController.php
│   │   │   ├── HrTrainingController.php
│   │   │   └── HrReportController.php
│   │   └── Middleware/EnsureHrPermission.php
│   ├── Models/Hr/*.php                     # Eloquent models + HrScoped trait
│   ├── Services/Hr/
│   │   ├── HrAccess.php                    # role -> permission matrix
│   │   ├── HrAudit.php                     # audit trail + notifications
│   │   ├── HrStateMachine.php              # explicit transition validation
│   │   ├── HrAccountingBridge.php          # draft account.move integration
│   │   ├── HrPayrollCalculator.php         # payslip computation
│   │   └── HrLeaveBalanceService.php       # ledger-based balance engine
│   └── Console/Commands/Hr*.php            # schedulers
├── routes/hr.php                           # included from routes/api.php
└── tests/Feature/Hr*.php                   # PHPUnit feature tests
```

### Request Pipeline
1. `auth:sanctum` — Sanctum bearer token authentication (reused, unchanged).
2. `hr.permission:<permission>` (`EnsureHrPermission`) — resolves user role from `users.role`, checks `HrAccess::can($role, $permission, $context)`, and records denied attempts in `hr_audit_logs`.
3. Controller action resolves the permitted company scope (`HrController::companyScope()`): non-super-admins are bound to `$user->company_id`; super admins may pass `company_id` or default to their own.
4. Model queries go through `HrScoped` (global scope + creating hook), preventing cross-tenant reads/writes even if a caller passes an arbitrary foreign ID.
5. Mutating workflows call `HrStateMachine::assertTransition()`, validate domain invariants, execute inside `DB::transaction()` with row locks, write `hr_audit_logs`, and emit `hr_notifications`.

### State Machine
`HrStateMachine` holds a declarative map of `entity => [from => [allowed targets]]`. Invalid transitions throw `HrWorkflowException`, rendered as HTTP 422 with a clear message. Every transition receives an actor, company, entity id, before/after snapshot, and reason.

### Security Controls
- **Ownership**: employee-scoped records check `employee_id === currentEmployee->id` for self-service roles; `department_manager` scope resolves the employee's department and restricts access to that department's members.
- **Sensitive data**: `hr.compensation.view`, `hr.payroll.manage`, `hr.document.download`, and `hr.audit.view` permissions gate salaries, payslips, documents, and audit logs independently.
- **File uploads**: validated MIME + max 5 MB, random storage names under `storage/app/private/hr`, never exposed via `storage:link`; downloads require `hr.document.download` plus tenant/confidentiality checks.
- **Audit**: sensitive reads (payslips, confidential attachments), all state transitions, and 403 denials are written to `hr_audit_logs`.
- **Concurrency**: balance and payroll computations lock the employee/period rows (`lockForUpdate`), and immutable records reject writes after `locked`/`posted`.

### Scheduled Commands
Registered in `backend/bootstrap/app.php` via `withSchedule(...)`:
- `hr:check-expirations` — daily contract and certification expiry notifications.
- `hr:detect-attendance-anomalies` — daily missing check-in/check-out detection.
- `hr:update-leave-accruals` — daily accrual allocation processing.
- `hr:remind-pending-approvals` — workday reminders for pending leave/expense/timesheet approvals.

## 3. API Design

All HR routes live under `/api/hr/*` in `backend/routes/hr.php` and require `auth:sanctum`. List endpoints accept `search`, `page`, `per_page`, `sort_by`, `sort_dir`, `status`, `company_id` (super admin only), and domain-specific filters, returning Laravel paginator envelopes wrapped by `HrController::success()`:

```json
{ "success": true, "message": "OK", "data": { "data": [...], "current_page": 1, "total": 12, "per_page": 20 } }
```

Representative route groups:
- `/hr/overview`, `/hr/reports/*`, `/hr/audit-logs`, `/hr/notifications`
- `/hr/departments`, `/hr/job-positions`, `/hr/work-schedules`, `/hr/public-holidays`
- `/hr/employees`, `/hr/employees/{id}` (tabbed detail via `?include=`), `/hr/employees/{id}/documents`, `/hr/org-chart`
- `/hr/requisitions`, `/hr/stages`, `/hr/applicants`, `/hr/applicants/{id}/convert`, `/hr/interviews`, `/hr/offers`
- `/hr/attendance`, `/hr/attendance/check-in`, `/hr/attendance/corrections`, `/hr/overtime`, `/hr/attendance-policies`
- `/hr/leave-types`, `/hr/leave-allocations`, `/hr/leave-requests`, `/hr/leave-balances`, `/hr/leave-calendar`
- `/hr/contract-types`, `/hr/contracts`, `/hr/contracts/{id}/renew`
- `/hr/salary-structures`, `/hr/salary-components`, `/hr/statutory-rules`, `/hr/payroll-periods`, `/hr/payroll-batches`, `/hr/payslips`
- `/hr/expense-categories`, `/hr/expenses`, `/hr/expenses/{id}/actions`
- `/hr/appraisal-cycles`, `/hr/appraisal-templates`, `/hr/goals`, `/hr/appraisals`
- `/hr/skills`, `/hr/certifications`, `/hr/training-programs`, `/hr/training-enrollments`
- `/hr/attachments/{id}/download`

Existing legacy `/api/workers`, `/api/positions`, etc. remain intact; new HR pages use `/api/hr/*`.

## 4. Frontend Architecture

```
frontend/src/pages/hr/
├── HrShell.tsx          # HR navigation sidebar + permission-filtered menu
├── HrApi.ts             # typed fetch helpers built on api.js
├── HrComponents.tsx     # HrPageHeader, HrTable, HrStatusBadge, HrModal, HrTabs,
│                        # HrMetricCard, HrEmptyState, HrLoadingSkeleton
├── HrOverview.tsx       # dashboard with live KPIs and charts
├── HrEmployees.tsx      # directory, detail tabs, onboarding/offboarding, documents, org chart
├── HrOrganization.tsx   # departments, job positions, schedules, holidays
├── HrRecruitment.tsx    # requisitions, kanban pipeline, applicants, interviews, offers
├── HrAttendance.tsx     # check-in/out, daily records, corrections, overtime, policies
├── HrLeave.tsx          # balances, allocations, requests, approvals, calendar
├── HrContracts.tsx      # contracts, renewals, expiry alerts
├── HrPayroll.tsx        # structures, components, statutory rules, periods, payslips
├── HrExpenses.tsx       # categories, submissions, approval, reimbursement
├── HrAppraisals.tsx     # cycles, templates, goals, reviews
├── HrTraining.tsx       # skills, certifications, programs, enrollments
├── HrReports.tsx        # live HR analytics and exportable tables
└── HrConfiguration.tsx  # role-aware configuration panels
```

- Navigation is defined in `frontend/src/data/erpCatalog.ts` (`APP_NAV_ITEMS`, `isNavItemPermitted`) and rendered by the existing `AppSidebar`. Only implemented routes accessible to the logged-in role are shown.
- All HR pages call `/api/hr/*` through `HrApi.ts` (which uses the shared `api.js` token handling and `normalizePath`).
- Existing design tokens are used: primary `#4F46E5`, background `#F8FAFC`, surface `#FFFFFF`, text `#0F172A`, secondary `#64748B`, border `#E2E8F0`, accent `#F97316`; light/dark support preserved.
- Every data view has loading skeletons, empty/error states, search/filter/sort/pagination, confirmation dialogs for irreversible actions, and toast feedback.

## 5. Cross-Module Integration

| Integration | Mechanism |
|---|---|
| Employees ↔ Departments / Positions / Contracts | Foreign keys + headcount/vacancy computed from live employee + position records |
| Recruitment ↔ Employees / Contracts | Atomic `convertToEmployee()` creating employee + contract and linking `hr_applicants.employee_id` |
| Attendance ↔ Leave / Payroll | Approved leave blocks attendance anomalies; approved overtime and unpaid leave feed `HrPayrollCalculator` |
| Leave ↔ Payroll | Unpaid approved leave days reduce payslip worked days/pay |
| Payroll / Expenses ↔ Accounting | `HrAccountingBridge` creates draft `account_move` + lines with company/journal validation |
| Skills ↔ Appraisals / Training | Shared employee skill profile; certification expiry feeds notifications |
| All ↔ Audit / Notifications | Central `HrAudit` service |

## 6. Compliance and Limitations

- Ethiopian statutory tax/contribution rules are **not hardcoded**. `hr_statutory_rules` is operator-configurable with `requires_verification` and `legal_reference`; the UI displays an explicit verification warning until cleared by an authorized administrator.
- Biometric hardware is **integration-ready**, not simulated: `POST /api/hr/attendance/ingest` requires a dedicated device token and writes real attendance records with `source = 'biometric'`.
- No Odoo source code or assets are shipped in XobiyaERP; Odoo 19 CE is a functional specification reference only.
