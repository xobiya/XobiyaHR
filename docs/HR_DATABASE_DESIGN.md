# XobiyaERP HR Database Design

**DBMS:** SQLite (local) / MySQL (production), via Laravel migrations in `backend/database/migrations/`.
**Tenancy:** every HR table carries `company_id` with a foreign key to `companies`. All queries are scoped through the `HrScoped` trait; super admins may specify a target company explicitly.

## 1. Entity-Relationship Diagram

```mermaid
erDiagram
    companies ||--o{ users : "employs"
    companies ||--o{ hr_departments : "has"
    companies ||--o{ hr_employees : "has"
    companies ||--o{ hr_leave_types : "defines"

    hr_departments |o--o{ hr_departments : "parent / children"
    hr_departments |o--o{ hr_employees : "assigned"
    hr_employees |o--o{ hr_employees : "reports to / manager"
    hr_job_positions }o--|| hr_departments : "belongs to"
    hr_employees }o--o| hr_job_positions : "holds"
    hr_work_schedules |o--o{ hr_employees : "schedules"

    hr_employees ||--o{ hr_employment_contracts : "history"
    hr_contract_types |o--o{ hr_employment_contracts : "classifies"
    hr_employment_contracts |o--o| hr_employment_contracts : "renewed from"
    hr_employees ||--o{ hr_employee_history : "changes"
    hr_employees ||--o{ hr_employee_skills : "skills"
    hr_skills ||--o{ hr_employee_skills : "rated"
    hr_employees ||--o{ hr_certifications : "holds"
    hr_attachments }o--o| hr_employees : "documents"

    hr_requisitions }o--|| hr_job_positions : "requests"
    hr_recruitment_stages ||--o{ hr_applicants : "stage"
    hr_applicants }o--o| hr_requisitions : "for"
    hr_applicants ||--o{ hr_interviews : "interviews"
    hr_applicants ||--o{ hr_offers : "offers"
    hr_applicants |o--o| hr_employees : "converted to"

    hr_attendance_policies |o--o{ hr_attendances : "governs"
    hr_employees ||--o{ hr_attendances : "daily records"
    hr_attendances ||--o{ hr_attendance_corrections : "corrections"
    hr_employees ||--o{ hr_overtime_records : "overtime"

    hr_leave_types ||--o{ hr_leave_allocations : "allocated by"
    hr_employees ||--o{ hr_leave_allocations : "receives"
    hr_leave_types ||--o{ hr_leave_requests : "requested as"
    hr_employees ||--o{ hr_leave_requests : "requests"
    hr_leave_ledger }o--|| hr_employees : "balance movement"
    hr_leave_ledger }o--|| hr_leave_types : "per type"

    hr_salary_structures ||--o{ hr_salary_components : "contains"
    hr_payroll_periods ||--o{ hr_payroll_batches : "groups"
    hr_payroll_batches ||--o{ hr_payslips : "produces"
    hr_employees ||--o{ hr_payslips : "paid by"
    hr_payslips ||--o{ hr_payslip_lines : "lines"
    hr_statutory_rules |o--o{ hr_payslip_lines : "applied"
    hr_payslips |o--o| account_move : "accounting entry"

    hr_expense_categories ||--o{ hr_expenses : "classifies"
    hr_employees ||--o{ hr_expenses : "submits"
    hr_expenses |o--o| account_move : "accounting entry"

    hr_appraisal_cycles ||--o{ hr_appraisals : "includes"
    hr_appraisal_templates |o--o{ hr_appraisals : "scores with"
    hr_employees ||--o{ hr_appraisals : "reviewed in"
    hr_employees ||--o{ hr_performance_goals : "has"

    hr_training_programs ||--o{ hr_training_enrollments : "enrolls"
    hr_employees ||--o{ hr_training_enrollments : "attends"

    companies ||--o{ hr_audit_logs : "audits"
    companies ||--o{ hr_notifications : "notifies"
```

## 2. Foundation Tables

| Table | Key columns | Constraints / indexes |
|---|---|---|
| `companies` | `name`, `code` (unique), `currency_code`, `is_active`, `deleted_at` | unique `code` |
| `res_partners` | `company_id`, `name`, `email`, `phone`, `type` | FK `company_id`; satisfies existing CRM FK contracts |
| `users` *(altered)* | + `company_id`, `is_super_admin`, `status` | FK `company_id`; index `(company_id, role)` |
| `hr_audit_logs` | `company_id`, `user_id`, `action`, `entity_type`, `entity_id`, `before`, `after`, `ip_address` | index `(company_id, entity_type, entity_id)`, `(company_id, created_at)` |
| `hr_notifications` | `company_id`, `user_id`, `title`, `body`, `type`, `entity_type`, `entity_id`, `read_at` | index `(company_id, user_id, read_at)` |
| `hr_attachments` | `company_id`, `employee_id`, `category`, `original_name`, `stored_name`, `mime_type`, `size_bytes`, `uploaded_by`, `is_confidential`, `deleted_at` | index `(company_id, category)`; downloads authenticated |

## 3. Organization and Employee Tables

| Table | Key columns | Constraints / indexes |
|---|---|---|
| `hr_departments` | `company_id`, `parent_id`, `manager_id`, `name`, `code`, `description`, `active`, `deleted_at` | unique `(company_id, code)`, unique `(company_id, name)`; FK `parent_id` self |
| `hr_job_positions` | `company_id`, `department_id`, `reports_to_id`, `title`, `code`, `grade`, `budgeted_seats`, `no_of_recruitment`, `status` | unique `(company_id, code)`; CHECK budgeted_seats ≥ 0 enforced in app + DB where supported |
| `hr_work_schedules` | `company_id`, `name`, `hours_per_day`, `working_days` (JSON), `start_time`, `end_time`, `is_default`, `active` | unique `(company_id, name)` |
| `hr_public_holidays` | `company_id`, `name`, `holiday_date`, `active` | unique `(company_id, holiday_date)` |
| `hr_employees` | `company_id`, `user_id`, `employee_code`, `first_name`, `last_name`, `work_email`, `personal_email`, `phone`, `emergency_contact_*`, `department_id`, `job_position_id`, `reports_to_id`, `manager_id`, `schedule_id`, `employment_status`, `employee_type`, `hire_date`, `departure_date`, `work_location`, `deleted_at` | unique `(company_id, employee_code)`, unique `(company_id, user_id)`, unique `(company_id, work_email)`; index `(company_id, department_id)`, `(company_id, employment_status)` |
| `hr_employee_history` | `company_id`, `employee_id`, `change_type`, `field_name`, `old_value`, `new_value`, `effective_date`, `changed_by` | index `(company_id, employee_id)` |
| `hr_skills`, `hr_employee_skills`, `hr_certifications` | skill category/name, proficiency level 1–5, certification issue/expiry | unique `(company_id, name)` on skills; unique `(employee_id, skill_id)` |

**Cycle prevention:** `parent_id` on departments and `reports_to_id` on employees/positions are validated against ancestor chains on write (mirrors `hr_department.py:115`).

## 4. Recruitment Tables

| Table | Key columns | Constraints |
|---|---|---|
| `hr_recruitment_stages` | `company_id`, `name`, `sequence`, `is_hired`, `is_refused`, `is_folded`, `color` | unique `(company_id, name)`, index `(company_id, sequence)` |
| `hr_requisitions` | `company_id`, `code`, `job_position_id`, `department_id`, `hiring_manager_id`, `headcount`, `status`, `target_date` | unique `(company_id, code)`, FK `job_position_id` |
| `hr_applicants` | `company_id`, `requisition_id`, `job_position_id`, `stage_id`, `owner_id`, `partner_name`, `email`, `phone`, `source`, `cv_attachment_id`, `rating`, `employee_id`, `closed_at` | index `(company_id, stage_id)`, `(company_id, email)`, unique conversion guard via `employee_id` |
| `hr_interviews` | `company_id`, `applicant_id`, `interviewer_id`, `scheduled_at`, `score`, `recommendation`, `status` | index `(company_id, applicant_id)` |
| `hr_offers` | `company_id`, `applicant_id`, `offered_wage`, `proposed_start_date`, `status` | index `(company_id, applicant_id)` |

## 5. Attendance and Time Off Tables

| Table | Key columns | Constraints |
|---|---|---|
| `hr_attendance_policies` | `company_id`, `name`, `grace_minutes`, `early_departure_grace_minutes`, `overtime_enabled`, `overtime_min_minutes`, `is_default` | one default per company (enforced in service) |
| `hr_attendances` | `company_id`, `employee_id`, `attendance_date`, `check_in`, `check_out`, `worked_minutes`, `late_minutes`, `early_departure_minutes`, `overtime_minutes`, `source`, `status` | **unique `(employee_id, attendance_date)`**, index `(company_id, attendance_date)`; `check_out >= check_in` |
| `hr_attendance_corrections` | `company_id`, `attendance_id`, `proposed_check_in`, `proposed_check_out`, `reason`, `status`, `reviewed_by` | FK `attendance_id` |
| `hr_overtime_records` | `company_id`, `employee_id`, `attendance_id`, `work_date`, `minutes`, `status`, `include_in_payroll` | index `(company_id, employee_id, work_date)` |
| `hr_leave_types` | `company_id`, `code`, `name`, `is_paid`, `requires_allocation`, `allow_negative`, `approval_levels`, `request_unit`, `include_public_holidays` | unique `(company_id, code)` |
| `hr_leave_allocations` | `company_id`, `employee_id`, `leave_type_id`, `allocation_type`, `days`, `valid_from`, `valid_to`, `status` | index `(company_id, employee_id, leave_type_id, status)` |
| `hr_leave_requests` | `company_id`, `employee_id`, `leave_type_id`, `date_from`, `date_to`, `duration_days`, `status`, approval timestamps | index `(company_id, employee_id, status)`, `(company_id, date_from, date_to)` |
| `hr_leave_ledger` | `company_id`, `employee_id`, `leave_type_id`, `movement`, `delta_days`, `balance_after_days`, `reference_type`, `reference_id` | **append-only**; balance derived from ledger sum, preventing inconsistent balances |

**Balance invariant:** available balance = `SUM(delta_days)` in `hr_leave_ledger` for `(company_id, employee_id, leave_type_id)`. Every approval/cancellation writes a balanced ledger entry inside a transaction using `lockForUpdate()` on the employee row.

## 6. Contracts, Payroll, Expenses, Performance, Training

| Table | Key columns | Constraints |
|---|---|---|
| `hr_contract_types` | `company_id`, `code`, `name`, `is_default` | unique `(company_id, code)` |
| `hr_employment_contracts` | `company_id`, `employee_id`, `contract_type_id`, `code`, `date_start`, `date_end`, `trial_date_end`, `wage`, `currency_code`, `schedule_id`, `status`, `renewed_from_id`, `document_attachment_id` | unique `(company_id, code)`; **non-overlapping active contract periods per employee** validated on write with row lock |
| `hr_salary_structures` / `hr_salary_components` | structure code, component code, `kind`, `computation_type`, `amount`, `percent`, `formula_input`, `is_statutory` | unique `(company_id, code)` / `(structure_id, code)` |
| `hr_statutory_rules` | `company_id`, `code`, `name`, `kind`, `rate_percent`, `fixed_amount`, `basis`, `effective_from`, `requires_verification`, `legal_reference` | unique `(company_id, code)`; **ships with 0% unverified placeholders only** |
| `hr_payroll_periods` | `company_id`, `name`, `period_type`, `date_start`, `date_end`, `status` | unique `(company_id, name)`; immutable once `locked`/`posted` |
| `hr_payroll_batches` | `company_id`, `period_id`, `structure_id`, `status` | FK `period_id` |
| `hr_payslips` / `hr_payslip_lines` | `period_id`, `employee_id`, `basic_wage`, `gross_pay`, `total_deductions`, `net_pay`, `status`, `accounting_move_id`; frozen line amounts | **unique `(period_id, employee_id)`**; locked periods cannot be recalculated |
| `hr_expense_categories` / `hr_expenses` | category code, `requires_receipt`, `max_amount`; expense `amount`, `receipt_attachment_id`, `status`, `accounting_move_id` | unique `(company_id, code)`; receipt mandatory when category requires it |
| `hr_appraisal_cycles`, `hr_appraisal_templates`, `hr_performance_goals`, `hr_appraisals` | cycle dates, criteria weights sum = 100, self/manager/final scores | unique `(cycle_id, employee_id)` on appraisals |
| `hr_training_programs`, `hr_training_enrollments` | program capacity/dates, enrollment status/score | unique `(program_id, employee_id)` |

## 7. Data Integrity and Operational Rules

1. **Transactions:** all balance mutations, state transitions, payroll calculations, expense postings, and applicant→employee conversions execute inside `DB::transaction()` with `lockForUpdate()` on the parent employee/period row.
2. **Soft deletion:** `deleted_at` on `companies`, `hr_departments`, `hr_job_positions`, `hr_employees`, `hr_attachments`, `hr_requisitions`, `hr_applicants`, `hr_employment_contracts`. Ledger, audit, payslip, and attendance rows are never hard-deleted.
3. **Historical preservation:** employee history, leave ledger, contract history, audit logs, and frozen payslip lines retain point-in-time values.
4. **Indexes:** every `company_id` and foreign key is indexed; composite indexes cover common report filters (`status` + date range, employee + period).
5. **Tenant isolation:** `HrScoped` applies `where('company_id', $scope)` to all queries and rejects updates to rows outside the scope; there is no code path that disables it except an explicit super-admin company filter.
6. **Regulatory note:** no Ethiopian tax brackets, pension rates, or statutory ceilings are embedded in seed data. `hr_statutory_rules.requires_verification = true` marks any rule that must be reviewed against current law before payroll use.
