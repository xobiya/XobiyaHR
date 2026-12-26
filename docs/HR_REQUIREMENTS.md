# XobiyaERP HR Requirements

## 1. Scope and Guiding Constraints

XobiyaERP (directory `C:\Users\dell\Documents\Feleke\XobiyaHR`) is a multi-tenant ERP with a **Laravel 13 + Sanctum + SQLite/MySQL** backend and a **React 19 + TypeScript + Vite + Tailwind CSS v4** frontend. This specification defines the complete Human Resources suite to be built inside that existing stack.

- No replacement of Laravel, Sanctum, React, Vite, Tailwind, the existing UI kit, or existing authentication.
- No Odoo source copied; Odoo 19 CE (`C:\Users\dell\Documents\odoo`) is used only as a functional reference (see `docs/ODOO_HR_SOURCE_ANALYSIS.md`).
- All HR endpoints require `auth:sanctum` and server-side authorization; no mock data substitutes for real workflows.
- Statutory payroll rules (including Ethiopian income tax, pension, and other contributions) are **configurable** and **must be verified against current regulations** by a qualified local accountant/legal advisor before production use. No tax brackets or contribution percentages are invented.

## 2. Applications and Functional Requirements

### A. Employees
- Register employees with auto-generated employee code (`EMP-YYYY-####`), personal/contact info, emergency contacts, work location, department, job position, reporting manager, employment status (`onboarding | active | on_leave | suspended | offboarding | terminated`), and optional linked `users.id`.
- Duplicate prevention: unique `(company_id, employee_code)` and unique `(company_id, work_email)` where present; unique `(company_id, user_id)`.
- Tabbed employee detail: overview, employment/contracts, documents, skills/certifications, leave balance, attendance, payroll (restricted), audit history.
- Employee documents with authenticated uploads/downloads (mime/size validation, no public direct storage path), expiry tracking.
- Employee lifecycle: `onboarding → active → offboarding → terminated`, with contract checks and offboarding date.
- Org chart from `reports_to_id` with cycle prevention.

### B. Departments and Organization
- Hierarchical departments (`parent_id`), manager assignment, cycle detection, department statistics (active headcount, vacant budgeted positions).
- Job positions with `department_id`, `reports_to_id`, grade/level, budgeted seats, vacant seats, hiring target (`no_of_recruitment`), status (`open | closed | on_hold`).
- Work schedules (weekly hours, working days, start/end times), public holidays, and company working calendar.

### C. Recruitment
- Job requisitions: `draft → submitted → approved → published → closed / cancelled`, linked to a job position and hiring manager, headcount and target date.
- Configurable recruitment stages ordered by `sequence`, with terminal `hired` and `refused` flags.
- Applicants: profile, CV/document attachment, source, stage, rating, recruitment team/owner, stage history.
- Interviews: scheduling with interviewer, feedback, score, recommendation.
- Offers: salary and start date proposal, `draft → sent → accepted → declined`.
- Applicant-to-employee conversion: only from terminal `hired` stage / accepted offer; creates employee + initial contract in one DB transaction; prevents duplicate conversion.
- Recruitment reports: applicants by stage, conversion rate, time-to-hire, requisitions by status.

### D. Attendance
- Check-in / check-out with overlap prevention and check-out ≥ check-in validation.
- Daily calculations: worked minutes, late arrival minutes, early departure minutes, overtime minutes against the assigned work schedule; missing check-in/out detection.
- Attendance corrections with reason and manager/HR approval (`pending → approved | rejected`), applying the approved correction atomically.
- Overtime records with `pending → approved | rejected` and integration into payroll calculation.
- Attendance policies with configurable grace minutes, late/early thresholds, and overtime rules.
- Integration-ready ingestion endpoint for biometric devices authenticated by a dedicated scoped device token (no fabricated device integration).

### E. Time Off and Leave
- Configurable leave types: paid/unpaid/sick/maternity/other, `requires_allocation`, `allow_negative`, `approval_levels` (1 or 2), `request_unit` (`day | hour`), `include_public_holidays`.
- Leave allocations: `draft → approved | rejected`, `allocation_type` (`set | add | accrual`), effective dates, audit trail, and atomic balance update.
- Leave requests: `draft → submitted → manager_approved → approved | rejected | cancelled`; second-level approval where configured; overlap detection; balance check inside `lockForUpdate()` transaction; automatic balance deduction on final approval and restoration on cancellation/refusal after approval.
- Leave calendar and public holidays; leave balance ledger (`hr_leave_ledger`) to prevent inconsistent balances.
- Accrual scheduler for `accrual` allocations.

### F. Contracts and Employment
- Contract types, start/end dates, probation end date, wage, currency, working schedule, contract documents.
- Status computed from dates: `draft | active | expired | terminated | renewed`; non-overlap constraint per employee; renewal creates a linked successor contract.
- Expiration notifications (configurable lead days) via scheduled command and `hr_notifications`.
- Employment history derived from contracts + employee status transitions.

### G. Payroll (modular, independently implemented — CE has no runtime)
- Salary structures and components (`earning | deduction`, fixed/percentage, formula input `basic | gross | worked_hours | approved_overtime_hours`, tax/statutory flag, active/effective dates).
- Statutory rules table with `code`, `name`, `rate_percent`, `fixed_amount`, `basis` (`gross | basic | taxable`), `requires_verification`, `legal_reference`, `effective_from`. **Ships with no invented tax rates**; default rules are `rate_percent = 0` and `requires_verification = true` until configured.
- Payroll periods (`month | biweekly | weekly`) with `draft → open → locked → posted`, preventing edits on locked/posted periods.
- Payroll batches grouping employees for a period; payslips computed from active contract wage, components, approved overtime hours, approved unpaid-leave days, and active statutory rules.
- Payslip workflow: `draft → validated → approved → posted | cancelled`; audit trail on every transition; payslip lines frozen at calculation time.
- Accounting integration: on `posted`, create a draft `account_move` + `account_move_line` records in the same company when a payrollclearing journal and accounts are configured; otherwise fail with an explicit actionable error (no silent fake posting).

### H. Expenses
- Expense categories with account mapping and approval thresholds.
- Employee submissions with amount, currency, date, merchant, receipt attachment, project/cost center.
- State machine `draft → submitted → approved → posted → reimbursed / refused`, mirroring Odoo's separate approval and payment phases.
- Reimbursement tracking and draft accounting move on `posted`.

### I. Appraisals and Performance
- Appraisal cycles, evaluation templates (criteria + weight summing to 100), performance goals (`draft → in_progress → achieved | missed`), manager review and employee self-assessment scores, weighted final score.
- Appraisal state `draft → self_review → manager_review → finalized`, with history per employee.

### J. Skills and Training
- Skill categories and skills; employee skill proficiency levels (`1–5`), validated years, certifications with issuing body, issue/expiry dates.
- Training programs (title, duration, capacity, instructor, prerequisites), enrollments (`enrolled → in_progress → completed | cancelled`), completion recording.
- Certification expiry reminders via scheduler and notifications.

## 3. Role-Based Access Control (Server-Enforced)

Legacy roles (`admin`, `manager`, `accountant`, `sales`, `employee`) remain supported to avoid regressions. Additional HR roles are available: `hr_admin`, `hr_manager`, `hr_officer`, `recruitment_officer`, `attendance_officer`, `payroll_officer`, `department_manager`, `employee`.

| Capability | hr_admin / admin | hr_manager / manager | hr_officer | recruitment_officer | attendance_officer | payroll_officer | department_manager | accountant | employee |
|---|---|---|---|---|---|---|---|---|---|
| Configure HR (departments, positions, leave types, payroll rules) | Yes | Yes | No | No | No | Own rules only | No | No | No |
| View all employees in company | Yes | Yes | Yes | Limited fields | Limited fields | Limited fields | Dept only | Limited fields | Self only |
| Manage employees & documents | Yes | Yes | Yes | No | No | No | No | No | Self (limited) |
| View salary / payroll data | Yes | Yes | No | No | No | Yes | No | Yes (posted) | Own payslips |
| Manage recruitment | Yes | Yes | Yes | Yes | No | No | No | No | No |
| Manage attendance & corrections | Yes | Yes | Yes | No | Yes | View only | Dept only | No | Own + check-in/out |
| Approve leave (manager / HR levels) | Yes | Yes | Yes | No | No | No | Dept only | No | Submit own |
| Manage contracts | Yes | Yes | Yes | No | No | View only | No | No | View own |
| Run payroll / approve payslips | Yes | Yes | No | No | No | Yes | No | View posted | View own |
| Submit / approve expenses | Yes | Yes | Yes | No | No | No | Dept approval | Post accounting | Submit own |
| Manage appraisals / training | Yes | Yes | Yes | No | No | No | Dept only | No | Self-assessment / enroll |
| View audit logs | Yes | Yes | No | No | No | No | No | No | No |

Every HR request additionally enforces:
1. `company_id` tenant isolation on read and write (super admin may specify `company_id` explicitly).
2. Ownership/authorization checks for employee-scoped records.
3. Audit logging for state transitions, payroll/compensation access, document downloads, and permission denials.

## 4. Workflow Contracts

Every stateful entity exposes an explicit transition map enforced server-side (invalid transitions return HTTP 422), wrapped in DB transactions with `lockForUpdate()` where balances or financial totals change, and writes to `hr_audit_logs`. Notifications are created for relevant actors on submission/approval/rejection/expiry.

| Entity | States / Transitions |
|---|---|
| Requisition | `draft → submitted → approved → published → closed`, `submitted/cancelled → cancelled` |
| Applicant | Stage-driven by ordered `hr_recruitment_stages`; terminal `hired` (with accepted offer) → employee |
| Offer | `draft → sent → accepted \| declined` |
| Attendance | Active record + `hr_attendance_corrections`: `pending → approved \| rejected`; overtime `pending → approved \| rejected` |
| Leave allocation | `draft → approved \| rejected` |
| Leave request | `draft → submitted → manager_approved → approved \| rejected \| cancelled` (single-level skips `manager_approved` when `approval_levels = 1`) |
| Contract | `draft → active → expired \| terminated`, `active → renewed` (creates successor) |
| Payroll period | `draft → open → locked → posted` |
| Payslip | `draft → validated → approved → posted \| cancelled` |
| Expense | `draft → submitted → approved → posted → reimbursed`, `submitted/approved → refused` |
| Appraisal | `draft → self_review → manager_review → finalized` |
| Training enrollment | `enrolled → in_progress → completed \| cancelled` |

## 5. Non-Functional Requirements
- Server-side pagination, sorting, and search on all list endpoints (`page`, `per_page`, `search`, `sort_by`, `sort_dir`, plus entity filters).
- Soft deletes (`deleted_at`) on operational records; hard deletes prohibited where financial/audit history exists.
- Indexed foreign keys and unique constraints in migrations; SQLite- and MySQL-compatible schema.
- Automated PHPUnit feature tests covering CRUD, workflows, calculations, RBAC, tenant isolation, concurrency guards, and cross-module integrations.
- Frontend `npm run build` and `npm run lint` must pass after each UI phase.
- No dead buttons or placeholder pages: every rendered action maps to a real API operation.
