# Odoo Community Edition HR Source-Code Analysis

**Reference source:** `C:\Users\dell\Documents\odoo` (Odoo 19.0, `odoo/release.py:13`, LGPL-3)
**Target application:** XobiyaERP (`C:\Users\dell\Documents\Feleke\XobiyaHR`)
**Investigation date:** 2026-12-24
**Constraint:** The Odoo reference tree was inspected read-only. No file in it was modified, renamed, deleted, or copied into XobiyaERP.

---

## 1. Discovered Modules and Actual Availability

| Module | Available (CE) | Manifest `depends` | Application / auto_install |
|---|---|---|---|
| `hr` | Yes | `base_setup, digest, phone_validation, resource_mail, web` | `application: True` |
| `hr_recruitment` | Yes | `hr, calendar, utm, attachment_indexation, web_tour, digest` | `application: True` |
| `hr_attendance` | Yes | `hr, barcodes, base_geolocalize` | `application: True` |
| `hr_holidays` | Yes | `hr, calendar, resource` | `application: True` |
| `hr_expense` | Yes | `account, web_tour, hr` | `application: True` |
| `hr_skills` | Yes | `hr` | `application: True`, `auto_install: True` |
| `hr_org_chart` | Yes | `hr, web_hierarchy` | `auto_install: ['hr']` |
| `hr_calendar` | Yes | `hr, calendar` | `auto_install: True` |
| `hr_holidays_attendance` | Yes | `hr_attendance, hr_holidays` | `auto_install: True` |
| `hr_recruitment_skills` | Yes | `hr_skills, hr_recruitment` | `auto_install: True` |
| `website_hr_recruitment` | Yes | `hr_recruitment, website_mail` | `application: True`, `auto_install: ['hr_recruitment','website_mail']` |

Other CE `hr*` modules present: `hr_fleet`, `hr_gamification`, `hr_holidays_homeworking`, `hr_homeworking`, `hr_homeworking_calendar`, `hr_hourly_cost`, `hr_livechat`, `hr_maintenance`, `hr_presence`, `hr_recruitment_sms`, `hr_recruitment_survey`, `hr_skills_event`, `hr_skills_slides`, `hr_skills_survey`, `hr_timesheet`, `hr_timesheet_attendance`, `hr_work_entry`, `hr_work_entry_holidays`, `website_hr_recruitment_livechat`.

**Not present in this CE checkout (Enterprise-only signals):**
- `hr_payroll` — no payslip/salary-rule computation engine.
- `hr_contract` — **removed/absorbed into `hr.version` in Odoo 19.0** (see §2.1).
- `hr_appraisal` — no `hr.appraisal` model anywhere in the tree.
- `hr_contract_salary`, `hr_referral` — absent; explicit comments in `hr_recruitment/models/hr_job.py:132` and `hr/tests/test_ui.py:24-27` reference them.

---

## 2. Core Domain Model and Relationships

### 2.1 Versioned Employee Architecture (Odoo 19.0 key change)

- `hr.version` (`addons/hr/models/hr_version.py:23-29`) holds versioned personal, job, and contract data: `contract_date_start` (`:145`), `contract_date_end` (`:146`), `trial_date_end` (`:149`), `contract_type_id` (`:174`), `structure_type_id` (`hr.payroll.structure.type`, `:162`), `wage` (`:167`), `department_id` (`:116`), `job_id` (`:119`), `work_location_id` (`:131`), `resource_calendar_id` (`:139`).
- `hr.employee` (`addons/hr/models/hr_employee.py:37-43`) uses `_inherits = {'hr.version': 'version_id'}` — it delegates versioned fields to its current `hr.version` row and keeps `version_ids` history, `user_id`, `parent_id`, `company_id`, `tz`, `pin`, `barcode`.
- Constraints on `hr.version`: `_check_contract_start_date_defined` CHECK (`:186-189`), partial unique index `(employee_id, date_version) WHERE active = TRUE AND employee_id IS NOT NULL` (`:191-194`), and `_check_dates` Python constraint rejecting inverted dates and overlapping active contracts (`:228-267`).
- `hr.contract.type` survives at `addons/hr/models/hr_contract_type.py:8`; `hr.payroll.structure.type` at `addons/hr/models/hr_payroll_structure_type.py:5`.
- Daily cron `_cron_update_current_version_id` (`addons/hr/models/hr_employee.py:541`, `addons/hr/data/hr_data.xml:163-170`); `notify_expiring_contract_work_permit()` (`hr_data.xml:154-161`).
- `hr.employee.public` (`addons/hr/models/hr_employee_public.py:11`) is a restricted projection of employee data extended by other HR modules — a useful privacy pattern.

### 2.2 Departments, Jobs, Work Locations

- `hr.department` (`addons/hr/models/hr_department.py:12-16`): recursive `_parent_store`, `complete_name` (`:20`, `:85-87`), cycle-prevention constraint (`:115`), `manager_id` propagation to child departments in `write`.
- `hr.job` (`addons/hr/models/hr_job.py:9-11`): SQL `_name_company_uniq` (`:42`), `_no_of_recruitment_positive` (`:46`); `no_of_recruitment` drives hiring targets.
- `hr.work.location` (`addons/hr/models/hr_work_location.py:8`), `hr.departure.reason`, `hr.employee.category`, `hr.mixin`.

### 2.3 Recruitment (`hr_recruitment`)

- `hr.applicant` (`models/hr_applicant.py:24-35`): `partner_name`, `stage_id` (`ondelete='restrict'`, `:77`), `last_stage_id`, `kanban_state`, computed/searched `application_status` ∈ `ongoing|hired|refused|archived` (`:128-133`, `:509-520`). `create_employee_from_applicant()` (`:993`) is the hire→employee conversion; `action_create_meeting` (`:736`); `action_archive` (`:1085`).
- `hr.recruitment.stage` (`models/hr_recruitment_stage.py:8`): `hired_stage`, `fold`, `job_ids`; defaults in `data/hr_recruitment_data.xml:43-69` ("Contract Signed" has `hired_stage=True`).
- `hr.job` extended via `mail.alias.mixin` (`models/hr_job.py:13-14`) for alias-based applicant intake.
- Supporting: `hr.applicant.refuse.reason`, `hr.applicant.category`, `hr.talent.pool`, `hr.recruitment.source`, `hr.recruitment.degree`, `hr.job.platform`; website job board in `website_hr_recruitment/controllers/main.py:28-203`.

### 2.4 Attendance and Overtime (`hr_attendance`)

- `hr.attendance` (`models/hr_attendance.py:28-31`): `check_in`, `check_out`, `employee_id`, `overtime_status` (`:52`); constraints rejecting check-out before check-in (`:197`) and overlapping attendances for the same employee (`:205`).
- Crons: `_cron_auto_check_out` (`:570`) and `_cron_absence_detection` (`:628`), 4-hourly (`data/hr_attendance_data.xml:4-20`).
- Overtime engine: `hr.attendance.overtime.line` (`models/hr_attendance_overtime.py:7-9`, statuses `to_approve|approved|refused` at `:18-25`, `action_approve` `:85`); `hr.attendance.overtime.rule` (`:72`) with `base_off`, `timing_type`, tolerances, rates; `hr.attendance.overtime.ruleset` (`models/hr_attendance_overtime_ruleset.py:7`, `rate_combination_mode` `max|sum`).
- Kiosk/biometric-adjacent controller actions in `hr_attendance.py:369,377,524`, `barcodes` dependency in manifest.

### 2.5 Time Off (`hr_holidays`)

- `hr.leave.type` (`models/hr_leave_type.py:34-129`): `leave_validation_type`, `requires_allocation`, `allocation_validation_type`, `request_unit`, `max_days`, `include_public_holidays_in_duration`; balance engine `get_allocation_data` (`:493-622`).
- `hr.leave.allocation` (`models/hr_leave_allocation.py:19-22`): `state` ∈ `confirm|refuse|validate1|validate` (`:57-65`), `allocation_type` ∈ `add|set|accrual` (`:118-134`), `_duration_check` (`:131-134`), approvals `action_approve` (`:860`) / `_action_validate` (`:877`) / `action_refuse` (`:890`).
- `hr.leave.accrual.plan` / `.level` with five SQL constraints (`models/hr_leave_accrual_plan_level.py:148-167`); daily `_update_accrual` cron (`models/hr_leave_allocation.py:643-654`, `data/ir_cron_data.xml:4-11`).
- `hr.leave` (`models/hr_leave.py:69-72`): `state` ∈ `confirm|refuse|validate1|validate|cancel` (`:129-135`), born in `confirm`; SQL `_date_check2`, `_date_check3`, `_duration_check` (`:235-243`); `action_approve` (`:1104`) → `validate1` or `_action_validate` (`:1192`); `action_refuse` (`:1219`), `action_cancel` (`:1088`); daily `_cancel_invalid_leaves` (`:1596`). `private_name` restricted to `hr_holidays.group_hr_holidays_responsible` (`:128`).
- Cross-module bridge `hr_holidays_attendance` adds `overtime_deductible` and `worked_hours` accrual frequency.

### 2.6 Expenses (`hr_expense`)

- `hr.expense` (`models/hr_expense.py:42-46`): `state` ∈ `draft|submitted|approved|posted|in_payment|paid|refused` (`:122-142`), separate `approval_state` ∈ `submitted|approved|refused` (`:16-20`, `:143`), `payment_mode` ∈ `own_account|company_account` (`:244-253`).
- Actions: `action_submit` (`:1125`), `action_approve` (`:1146`), `action_refuse` (`:1164`), `action_post` (`:1169` / `_do_approve` `:1440`), `action_pay` (`:1204`), `action_reset` (`:1210`), accounting `account.move` creation (`:1566-1619`). Weekly reminder cron `_cron_send_submitted_expenses_mail` (`:1031`, `data/hr_expense_cron.xml:4-11`).
- `hr.employee.expense_manager_id` (`models/hr_employee.py:22-29`) delegates approval authority.

### 2.7 Skills (`hr_skills`)

- `hr.skill.type`, `hr.skill`, `hr.skill.level` (`models/hr_skill*.py`); `hr.individual.skill.mixin` (`models/hr_individual_skill_mixin.py:12-15`) with skill/type/level consistency, overlap, and date-order constraints (`:65-218`); concrete `hr.employee.skill`, `hr.job.skill`, `hr.resume.line`.
- Daily `_add_certification_activity_to_employees()` cron (`data/ir_cron_data.xml:3-10`).
- `hr_recruitment_skills` propagates applicant skills onto the new employee record at hire (`models/hr_applicant.py:46-92`).

### 2.8 Org Chart and Bridge Modules

- `hr_org_chart` (`controllers/hr_org_chart.py:38-78`): JSON-RPC `/hr/get_org_chart`, `/hr/get_subordinates`, `/hr/get_redirect_model`; supports reparenting (`new_parent_id`).
- `hr_holidays_attendance`, `hr_recruitment_skills`, `hr_calendar`, `hr_skills`, `hr_org_chart` demonstrate Odoo's pattern of **bridge/connector modules** rather than fat core models.

---

## 3. Security, Permissions, and Multi-Company Model

- Group hierarchy in `hr/security/hr_security.xml:4-25`: `group_hr_user` ("Officer") → `group_hr_manager` ("Administrator"), each implying `base.group_user`. `hr.employee.public` provides a safe reduced projection.
- Module-specific group chains:
  - Recruitment: `group_hr_recruitment_interviewer` → `group_hr_recruitment_user` → `group_hr_recruitment_manager`, plus `group_applicant_cv_display` (`security/hr_recruitment_security.xml:17-40`).
  - Attendance: `group_hr_attendance_own_reader` (implied by `base.group_user`) → `officer` → `user` → `manager` (`security/hr_attendance_security.xml:9-32`).
  - Time Off: `group_hr_holidays_responsible` → `user` → `manager` (`security/hr_holidays_security.xml:9-21`), 29 record rules including multi-company (`:133-288`).
  - Expenses: `group_hr_expense_team_approver`, `user`, `manager` (`security/hr_expense_security.xml:9-23`); record rules in `security/ir_rule.xml:4-101`.
- Multi-company isolation is implemented as repeated `company_ids`/`company_id` record rules per model, not a single global tenant layer. Sensitive fields (salary, private address, bank account, applicant CV) are protected with field-level `groups=` and dedicated rules.

---

## 4. Community vs. Enterprise Distinction

**Available in CE (functional reference for XobiyaERP):**
Employee/version history, departments, jobs, work locations, recruitment pipeline & applicant conversion, attendance & overtime rules, leave types/allocations/accruals/approvals, expense submission/approval/accounting posting, skills/certifications, org chart, public job board, employee badge/reporting.

**NOT available in CE (must be independently designed in XobiyaERP):**
- Payroll computation (salary structures, salary rules, payslips, payroll runs, statutory tax/social-contribution calculation). CE keeps only `hr.version.wage` and `hr.payroll.structure.type` as extension seams (`hr_version.py:465`, `hr_attendance_overtime.py:41`, `hr_expense/models/res_config_settings.py:19`).
- Performance appraisals, appraisal cycles, goals, and evaluation templates.
- Salary-package/contract-offer workflow (`hr_contract_salary`).
- Employee referral program (`hr_referral`).
- Dedicated `hr.contract` model (Odoo 19 replaced it with `hr.version`, though contract dates and type remain as fields).

**Licensing:** all inspected Odoo modules are LGPL-3, authored by Odoo S.A. XobiyaERP's implementation is independent PHP/Laravel/React code inspired by the observed domain behavior; no Odoo Python/XML/JS source, templates, or assets were copied.

---

## 5. Recommendations for XobiyaERP

1. **Use `hr.version`-style contract history** rather than overwriting employee job/salary fields: an `hr_employment_contracts` table with start/end dates, non-overlap validation, and current-contract resolution preserves history like Odoo 19 while still offering explicit contract management.
2. **Implement bridge-like modular services**, not one monolithic HR controller: shared `HrEmployeeService`, `HrLeaveBalanceService`, `HrPayrollCalculator`, `HrAccountingBridge`, `HrAuditLogger`.
3. **Centralize tenant isolation in a model trait + middleware** (unlike Odoo's per-model record rules) so every HR query is scoped by `company_id` and every mutation validates ownership.
4. **Adopt Odoo's state machines** for leave (`confirm → validate1 → validate / refuse / cancel`), expense (`draft → submitted → approved → posted → paid / refused`), recruitment (`stage-driven`, terminal `hired` stage triggers employee creation), and overtime (`to_approve → approved / refused`).
5. **Protect sensitive data at the API layer**: salary, bank/personal details, employee documents, and payroll results require explicit role grants and generate audit records.
6. **Independently design payroll and appraisals** (absent in CE). Keep statutory rules configurable with a `requires_verification` flag; do not hardcode Ethiopian income-tax brackets or contribution percentages without legal confirmation.
7. **Implement schedulers** mirroring Odoo's crons: contract/certification expiry notifications, auto check-out/anomaly detection, leave accrual updates, and pending-approval reminders.
8. **Do not replicate Odoo's kiosk/barcode hardware or website job-board stack** unless required; design an integration-ready attendance ingestion endpoint with signed device tokens instead.
