# Odoo Community Edition — CRM Source Analysis

**Reference source:** `C:\Users\dell\Documents\odoo` (read-only; never modified)
**Module analysed:** `addons/crm` (version `1.9`, LGPL-3), plus dependencies `sales_team`, `utm`, `contacts`, `mail`, `calendar`, `resource`, `digest`, `phone_validation`, `web_tour`, `base_setup`.
**Purpose:** Functional reference for the independently implemented XobiyaERP CRM module.

---

## 1. Manifest and dependency graph

`addons/crm/__manifest__.py` declares:

```python
'depends': ['base_setup', 'sales_team', 'mail', 'calendar', 'resource',
            'utm', 'web_tour', 'contacts', 'digest', 'phone_validation']
```

- `sales_team` (`addons/sales_team/models/crm_team.py`, `crm_team_member.py`, `crm_tag.py`, `res_users.py`) provides the base `crm.team`, `crm.team.member`, `crm.tag`, and `res.users` sales-team fields.
- `utm` (`addons/utm/models/utm_source.py`, `utm_medium.py`, `utm_campaign.py`, `utm_stage.py`, `utm_tag.py`, `utm_mixin.py`) provides `utm.source`, `utm.medium`, `utm.campaign`; `crm.lead` inherits `utm.mixin`.
- `contacts` provides `res.partner` (companies + individual contacts + parent/child hierarchy, addresses, categories/tags).
- `mail` provides `mail.thread` (chatter, internal notes, followers, notifications) and `mail.activity` / `mail.activity.type` / `mail.activity.plan` (scheduled follow-ups); `addons/crm/models/mail_activity.py` only adds calendar-event defaults for opportunities.
- `calendar` provides meetings; `crm/models/calendar.py` links `calendar.event` to `crm.lead`.
- `digest`, `phone_validation`, `web_tour`, `base_setup` are auxiliary.

### Community Edition vs Enterprise features

Verified in the local Community source:

| Capability | Availability | Evidence |
|---|---|---|
| Unified lead/opportunity model (`crm.lead`, `type`) | Community | `models/crm_lead.py:84-125` |
| Configurable pipeline stages (`crm.stage`) | Community | `models/crm_stage.py:14-67`, `data/crm_stage_data.xml` |
| Sales teams, team members, member assignment quota | Community | `models/crm_team.py`, `models/crm_team_member.py`, `data/ir_cron_data.xml` |
| Scheduled lead assignment cron (`_cron_assign_leads`) | Community (inactive by default) | `data/ir_cron_data.xml:3-11` (`active=False`) |
| Naive Bayes probability / scoring frequencies | Community | `models/crm_lead.py:558-566`, `models/crm_lead_scoring_frequency.py` |
| Lost reasons wizard (`crm.lead.lost`) | Community | `wizard/crm_lead_lost.py` |
| Lead-to-opportunity conversion wizard | Community | `wizard/crm_lead_to_opportunity.py`, `_mass.py` |
| Duplicate detection (`duplicate_lead_ids`) | Community | `models/crm_lead.py:622-690`, `_get_lead_duplicates:1911` |
| Activity report SQL view (`crm.activity.report`) | Community | `report/crm_activity_report.py` |
| Chatter, followers, activities, calendar | Community | `addons/mail`, `addons/calendar` |
| UTM sources, media, campaigns | Community | `addons/utm` |
| **Rule-based lead assignment UI / predictive scoring rules** | **Enterprise only** | Referenced as `_is_rule_based_assignment_activated()` and `crm.lead.pls.update` restricted to `base.group_erp_manager`; `crm_lead_scoring_frequency.py` stores statistics used by Enterprise assignment rules. No rule-editor model exists in `addons/crm`. |
| **Forecast / recurring revenue forecasting views** | **Enterprise only** | `crm/static/src/views/forecast_graph/**` and `forecast_pivot/**` are explicitly removed from Community assets in `__manifest__.py:76-82` (lazy-loaded only). |
| **Lead scoring / IAP enrichment / marketing automation** | **Enterprise / separate apps** | No `crm.iap`, `crm.enterprise`, or marketing-automation models in `addons/crm`. |

---

## 2. Main CRM models

| Model | File | Role |
|---|---|---|
| `crm.lead` | `models/crm_lead.py:84` | Single unified entity for **Lead** (`type='lead'`) and **Opportunity** (`type='opportunity'`) |
| `crm.stage` | `models/crm_stage.py:14` | Pipeline stage with sequence, `is_won`, `fold`, `requirements`, `rotting_threshold_days`, `team_ids`, `color` |
| `crm.team` | `sales_team/models/crm_team.py` + `crm/models/crm_team.py:18` | Sales team; `use_leads`, `use_opportunities`, assignment capacity/domains, alias |
| `crm.team.member` | `sales_team/models/crm_team_member.py` + `crm/models/crm_team_member.py:15` | Team membership, `assignment_max`, `assignment_domain`, `assignment_optout`, 24h/30d assigned counts |
| `crm.tag` | `sales_team/models/crm_tag.py` | Classification tags (M2M with `crm.lead`) |
| `crm.lost.reason` | `models/crm_lost_reason.py` | Configurable loss reason |
| `crm.recurring.plan` | `models/crm_recurring_plan.py` | Subscription/recurring revenue plan |
| `crm.lead.scoring.frequency` / `.field` | `models/crm_lead_scoring_frequency.py` | Historical won/lost counts per variable used for naive Bayes & assignment |
| `crm.activity.report` | `report/crm_activity_report.py:7` | SQL view joining `mail_message` to `crm_lead` for activity analytics |
| `res.partner` | `contacts/models/res_partner.py`, extended in `crm/models/res_partner.py` | Companies and contacts; parent/child, addresses, categories |
| `res.users` | `sales_team/models/res_users.py`, `crm/models/res_users.py` | Salesperson team defaults, company coherency |
| `utm.source`, `utm.medium`, `utm.campaign` | `addons/utm/models/` | Acquisition attribution |
| `mail.activity`, `mail.activity.type`, `mail.message` | `addons/mail/models/` | Activities, chatter, internal notes, followers |
| `calendar.event` | `addons/calendar/models/`, `crm/models/calendar.py` | Meetings linked to opportunities |

Transient wizards: `crm.lead.lost` (`wizard/crm_lead_lost.py`), `crm.lead2opportunity.partner` (`wizard/crm_lead_to_opportunity.py`), `crm.lead2opportunity.partner.mass`, `crm.merge.opportunity`, `crm.lead.pls.update`.

---

## 3. Lead and opportunity relationship (Odoo's unified model)

Odoo does **not** have separate `crm.lead` and `crm.opportunity` tables. `crm.lead.type` (`'lead' | 'opportunity'`, `required=True`, indexed, tracked) distinguishes them (`crm_lead.py:123-125`). Conversion mutates the same record in place:

`_convert_opportunity_data()` (`crm_lead.py:1833-1848`):
```python
upd_values = {
    'type': 'opportunity',
    'date_conversion': self.env.cr.now(),
}
if customer != self.partner_id:
    upd_values['partner_id'] = customer.id if customer else False
if not self.stage_id:
    upd_values['stage_id'] = self._stage_find(team_id=new_team_id).id
```
`convert_opportunity(partner, user_ids, team_id)` (`crm_lead.py:1850-1861`) writes those values, then calls `_handle_salesmen_assignment()` for round-robin distribution.

The wizard `crm.lead2opportunity.partner` (`wizard/crm_lead_to_opportunity.py:121-177`) orchestrates:
1. `_find_matching_partner()` — match existing `res.partner` by email.
2. `_handle_partner_assignment(create_missing=action == 'create', with_parent=commercial_partner_id)` — link existing or create company + contact via `_create_customer()` (`crm_lead.py:1985-2010`).
3. `convert_opportunity()` — flip `type`, set `date_conversion`, set first non-folded stage for the team.
4. `_handle_salesmen_assignment()` — round-robin user assignment respecting `assignment_max`.

Guards: closed/dead leads (`probability == 100`) cannot be converted (`wizard/crm_lead_to_opportunity.py:23-24`), and conversion is skipped for inactive or already-won records (`crm_lead.py:1853-1854`). Duplicate opportunities are handled by merging via `crm.merge.opportunity` rather than creating a second row.

**Key field groups on `crm.lead` (`crm_lead.py:100-260`):**

- Identity/assignment: `name`, `user_id`, `team_id`, `company_id`, `active`, `type`, `referred`, `description`, `priority` (`0` Low … `3` Very High).
- Pipeline: `stage_id` (domain restricted to stages whose `team_ids` include `team_id` or are global), `tag_ids`, `color`.
- Revenue: `expected_revenue`, `prorated_revenue` (computed `expected_revenue * probability / 100` at `crm_lead.py:568-571`), `recurring_revenue`, `recurring_plan`, `company_currency`.
- Dates: `date_open`, `date_closed`, `date_conversion`, `date_deadline` (Expected Closing), `day_open`, `day_close`, `date_last_stage_update`.
- Customer/contact: `partner_id`, `contact_name`, `partner_name` (Company Name), `function`, `email_from`, `phone`, `website`, `street`, `street2`, `zip`, `city`, `state_id`, `country_id`.
- Probability/outcome: `probability` (constraint `0 <= probability <= 100`, `crm_lead.py:254-257`), `automated_probability`, `is_automated_probability`, `won_status` (`won|lost|pending`, computed from `probability == 100 and stage_id.is_won` or `not active and probability == 0`, `crm_lead.py:612-620`), `lost_reason_id`.
- UTM: `campaign_id`, `medium_id`, `source_id`.
- Indexes: `_user_id_team_id_type_index`, `_create_date_team_id_idx`, `_default_order_idx` (`priority DESC, id DESC WHERE active IS TRUE`).
- Inherits: `mail.thread.cc`, `mail.thread.blacklist`, `mail.thread.phone`, `mail.activity.mixin`, `utm.mixin`, `format.address.mixin`, `mail.tracking.duration.mixin`.

---

## 4. Customer and contact relationships

`res.partner` (`contacts/models/res_partner.py`) is a hierarchical contact model:
- `is_company` + `parent_id` distinguish **Company contacts** from **Individual contacts**; `commercial_partner_id` resolves to the top-level company.
- Multiple contacts per company via `parent_id`.
- Addresses: `street`, `street2`, `zip`, `city`, `state_id`, `country_id`; `contact_address` computed.
- `category_id` M2M tags; `user_id` salesperson; `company_id` for multi-company isolation.
- `crm.lead.partner_id` points to the **contact** (or company when no individual contact), and `crm.lead.commercial_partner_id` provides the company-level view.
- Sales/Accounting integration: `sale.order.partner_id`, `account.move.partner_id` all reference the same `res.partner`, avoiding duplicate customer records.

`crm/models/res_partner.py` adds CRM-specific helpers such as `_compute_opportunity_count`, `action_new_opportunity`, and matching utilities.

---

## 5. Sales teams and assignment

`crm.team` (`sales_team/models/crm_team.py`, `crm/models/crm_team.py:18-140`):
- `use_leads`, `use_opportunities`, `user_id` (team leader), `member_ids`, `company_id`, `alias_name`.
- `assignment_max` = sum of member `assignment_max` (default 30 leads/month/member); `assignment_enabled`, `assignment_auto_enabled`, `assignment_optout`, `assignment_domain`, `assignment_domain_preferred`.
- `lead_unassigned_count`, `lead_all_assigned_month_count`, `lead_all_assigned_month_exceeded`.
- `_cron_assign_leads()` (`data/ir_cron_data.xml`, daily, inactive by default in Community) performs rule-based automatic assignment; member quota = `round(assignment_max / 30) - lead_day_count` (`crm_team_member.py:90-99`).
- `_handle_salesmen_assignment()` (`crm_lead.py:1880-1902`) distributes leads round-robin across selected users.
- `_compute_team_id()` (`crm_lead.py:300-314`) recomputes the team when a salesperson changes, using `_get_default_team_id(user_id, domain)` with `use_leads`/`use_opportunities` filter.

---

## 6. Pipeline stages

`crm.stage` (`models/crm_stage.py`):
- `name`, `sequence`, `is_won`, `fold`, `requirements`, `rotting_threshold_days`, `team_ids` (M2M to `crm.team`; empty = global), `color`.
- Default Community stages (`data/crm_stage_data.xml`): New (seq 1), Qualified (seq 2), Proposition (seq 3), Won (seq 70, `is_won=True`).
- `write()` override (`crm_stage.py:52-67`) sets `probability = automated_probability = 100` on all leads in a stage that becomes `is_won`, and recomputes probabilities when a won stage is demoted.
- `_stage_find(team_id, domain, order='sequence, id', limit=1)` (`crm_lead.py:1071-1095`) picks the first stage allowed for the team with `('team_ids', '=', False) | ('team_ids', 'in', team_ids)`.
- `action_set_won` (`crm_lead.py:1127-1151`) finds the appropriate won stage (next won stage by sequence, else last won stage) and writes `stage_id` + `probability=100`.
- `action_set_lost` (`crm_lead.py:1121-1125`) archives (`active=False`) and sets `probability=0`, `automated_probability=0`.
- `action_restore` (`crm_lead.py:1112-1119`) unarchives, clears lost reason, and restores `probability = automated_probability`.

Note: Community `crm.stage` does **not** have a `probability` field; probability comes from naive Bayes / scoring frequencies or manual override. XobiyaERP will add a configurable `probability` per stage for deterministic weighted revenue, as required by the business specification, while keeping manual override.

---

## 7. Expected revenue, probability and weighted revenue

- `expected_revenue` — Monetary, company currency, tracked.
- `probability` — Float, `0..100` enforced by SQL check constraint; manual or automated from stage/scoring.
- `prorated_revenue` — stored computed field: `round(expected_revenue * probability / 100, 2)` (`crm_lead.py:568-571`). This is Odoo's "weighted revenue".
- `recurring_revenue`, `recurring_plan` → `recurring_revenue_monthly`, `recurring_revenue_prorated`, `recurring_revenue_monthly_prorated`.
- `_check_won_validity` (`crm_lead.py:262-266`): a lead in a `is_won` stage cannot have `probability != 100`.

---

## 8. Activity scheduling and follow-ups

- `mail.activity` (`addons/mail`) links to any model via `res_model`/`res_id`, with `activity_type_id`, `summary`, `note`, `date_deadline`, `user_id`, `state` (`overdue`, `today`, `planned`, `done`).
- `mail.activity.type` defines categories (Call, Email, Meeting, To-do, Follow-up, custom) and default overdue/chaining behaviour.
- `mail.activity.plan` / `.template` define repeatable activity sets (manager-managed for `crm.lead`, per `crm_security.xml:59-73`).
- `calendar.event` (`crm/models/calendar.py`) attaches meetings to `opportunity_id`; `crm/models/mail_activity.py` seeds meeting defaults (partner as attendee).
- `crm.lead` includes `mail.activity.mixin`, exposing `activity_ids`, `activity_state`, `activity_date_deadline`, `activity_summary`, `activity_type_id`, `activity_user_id`.
- `crm.stage.rotting_threshold_days` highlights stale opportunities.

---

## 9. Lost reasons

`crm.lost.reason` (`models/crm_lost_reason.py`, seeded in `data/crm_lost_reason_data.xml`) provides configurable reasons. `wizard/crm_lead_lost.py` captures `lost_reason_id` + `lost_feedback`, logs the comment into chatter, and applies `action_set_lost(lost_reason_id=...)`. Lost analysis is available through `crm.activity.report` and pivot/group-by views on `crm.lead`.

---

## 10. Communication, chatter and followers

Inherited from `mail.thread`:
- `mail.message` stores comments, internal notes (`subtype_id` internal), tracking messages, and emails on `(res_model='crm.lead', res_id=lead.id)`.
- `mail.followers` tracks subscribed partners/users and notification preferences; `message_subscribe()`, `message_post()`, user mentions via `@`.
- `mail.activity.mixin` schedules follow-ups; completion can post a chatter message.
- Attachments (`ir.attachment`) can be attached to messages.
- Outbound email requires configured mail server (SMTP); no Email Marketing integration is included in `addons/crm`.

---

## 11. Security and access control

**Groups (`security/crm_security.xml`, `sales_team/security/sales_team_security.xml`):**
- `crm.group_use_lead` — Show Lead Menu
- `crm.group_use_recurring_revenues` — Show Recurring Revenues Menu
- `sales_team.group_sale_salesman` — Salesperson
- `sales_team.group_sale_salesman_all_leads` — See all Leads/Opportunities
- `sales_team.group_sale_manager` — Manager

**Record rules (`crm_security.xml:19-57`):**
- `crm_rule_personal_lead`: `['|', ('user_id','=',user.id), ('user_id','=',False)]` for `group_sale_salesman`.
- `crm_rule_all_lead`: `[(1,'=',1)]` for `group_sale_salesman_all_leads`.
- `crm_lead_company_rule`: `[('company_id','in', company_ids + [False])]` — multi-company isolation.
- Analogous personal/all/multi-company rules for `crm.activity.report`.
- `mail_plan_rule_group_sale_manager_lead` restricts lead activity-plan management to sales managers.

**Model ACLs (`security/ir.model.access.csv`):**

| Model | Salesperson (r/w/c/d) | Manager (r/w/c/d) | Notes |
|---|---|---|---|
| `crm.lead` | 1/1/1/0 | 1/1/1/1 | No delete for salesperson |
| `crm.stage` | 1/0/0/0 (`base.group_user`) | 1/1/1/1 | |
| `crm.lost.reason` | 1/0/0/0 | 1/1/1/1 | |
| `res.partner`, `res.partner.category` | 1/1/1/0 | 1/0/0/0 (via CRM) | |
| `calendar.event` | 1/1/1/0 | 1/1/1/1 | |
| `crm.recurring.plan` | 1/0/0/0 | 1/1/1/1 | |
| `crm.lead.scoring.frequency(.field)` | 1/0/0/0 | — | System group write |
| Wizards | 1/1/1/0 | — | `crm.lead.pls.update` requires `base.group_erp_manager` |

Security is enforced server-side by ORM record rules and ACLs, not by view hiding.

---

## 12. Reports and analytics

- `report/crm_activity_report.py` — SQL view `crm.activity.report` over `mail_message JOIN crm_lead` where `model='crm.lead'` and `mail_activity_type_id IS NOT NULL`; exposes date, author, user, team, lead, stage, partner, country, company, `lead_type`, `won_status`. Record rules enforce personal/all/company visibility.
- `report/crm_opportunity_report_views.xml` — opportunity analysis pivot/graph/search views over `crm.lead` (group by stage, team, salesperson, lost reason, source/campaign, date).
- `report/crm_activity_report_views.xml` — activity analysis views.
- `views/crm_lead_views.xml` — kanban grouped by `stage_id`, search filters by salesperson, team, stage, probability, lost reason, UTM, priority; smart buttons for meetings/activities.
- `models/digest.py` + `data/digest_data.xml` — periodic CRM digest.
- `crm/static/src/views/forecast_graph/**`, `forecast_pivot/**` — Enterprise-only forecasting (removed from Community assets in manifest).

---

## 13. Controllers and entry points

`controllers/main.py` implements the `/lead` (fetchmail/email gateway) route for inbound lead creation from email aliases; no JSON REST API is exposed (Odoo uses RPC/JSON-RPC generically).

---

## 14. Translation to XobiyaERP architecture

| Odoo Community capability | XobiyaERP implementation decision |
|---|---|
| Unified `crm.lead` (`type`) | **Adopt**: extend existing `crm_leads` table with `type='lead'|'opportunity'`; preserves backward compatibility with existing `/api/leads` clients. |
| `crm.stage` + `is_won` + `team_ids` | **Adopt + extend**: add `probability` per stage and `crm_stage_team` pivot (already exists) for team-specific pipelines. |
| `prorated_revenue` | **Adopt**: store server-computed `weighted_revenue = expected_revenue * probability / 100` on every create/update/transition. |
| In-place lead conversion | **Adopt**: flip `type` to `opportunity`, set `date_conversion`, create partner/contact if needed, record immutable `crm_lead_conversions` history with unique `source_lead_id` for idempotency. |
| `res.partner` hierarchy | **Adopt**: extend existing `res_partners` table with `parent_id`, `is_company`, addresses, industry, category, salesperson, soft delete. |
| `mail.thread` / `mail.activity` | **Implement natively** in Laravel: `crm_notes`, `crm_activities` (extended), `crm_followers`, `crm_attachments`. Email sending is integration-ready only (no fake email delivery). |
| Record rules + ACLs | **Implement** `CrmAccess` service on top of existing `User.role` + `company_id`, with record-level ownership/team scoping enforced in every controller. |
| Rule-based auto assignment (Enterprise in Odoo) | **Implement** deterministic quota/round-robin assignment rules (`crm_assignment_rules`) and assignment history in Community-style XobiyaERP. |
| SQL activity report | **Implement** real SQL aggregations in `CrmReportController` with date/team/user filters. |
| Enterprise forecasting views | **Out of scope**: implement standard pipeline/forecast-by-stage reports only; explicitly note exclusion. |
