# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Business owners, company administrators, department managers, HR managers, finance teams, sales and CRM teams, procurement officers, inventory managers, and operations teams at small, medium, and growing enterprises.

- **Executives and business owners:** Monitor company performance, financial summaries, and operational activities.
- **HR managers:** Manage employees, recruitment, attendance, leave, shifts, and payroll.
- **Finance teams:** Manage accounting, invoices, expenses, payments, and financial reporting.
- **Sales and CRM teams:** Manage customers, leads, opportunities, quotations, and sales orders.
- **Procurement teams:** Manage suppliers, purchase requests, purchase orders, and procurement workflows.
- **Inventory and operations teams:** Manage products, warehouses, stock movements, manufacturing, and logistics.

## Product Purpose

Centralize and automate daily business operations—people, finances, customers, inventory, procurement, and operations—inside one integrated workspace so organizations reduce manual work, improve cross-department collaboration, and make decisions using real-time business information.

## Positioning

A comprehensive, modular, multi-tenant ERP SaaS platform that combines the flexibility of modular enterprise resource planning with the simplicity and usability of modern SaaS applications: "One Platform. Every Business Operation. Connected."

## Operating Context

Multi-tenant SaaS workspace used daily on desktop, laptop, tablet, and mobile devices across departments, with centralized navigation, dashboards, data tables, reporting, loading skeletons, caching, error handling, and empty states.

## Capabilities and Constraints

- Comprehensive modular architecture spanning HR, CRM, Sales, Accounting, Inventory, Manufacturing, Procurement, Projects, and Operations.
- Multi-tenant SaaS architecture with strict data isolation; never expose one organization's information to another.
- Subscription-based module availability and role-based access control (Admin, Manager, Accountant, Sales, Employee).
- Integrated cross-module workflows to eliminate duplicated data entry.
- Never invent features or claim integrations that have not been implemented.
- Preserve existing authentication, permissions, business logic, and working functionality when improving the UI.

## Brand Commitments

- **Official Name:** `xobiyaERP` (never rename to TewosERP; use consistently across website, app UI, branding, docs, and marketing).
- **Positioning Tagline:** "One Platform. Every Business Operation. Connected."
- **Visual Constraints (volunteered):** Primary `#4F46E5` (hover `#4338CA`), Main background `#F8FAFC`, Surface `#FFFFFF`, Main text `#0F172A`, Secondary text `#64748B`, Border `#E2E8F0`, Accent `#F97316`; Inter / Manrope / Geist typography; avoid excessive gradients, decorative effects, or unnecessary animations; references: Linear, Stripe, Vercel, Odoo while keeping an original xobiyaERP identity.

## Evidence on Hand

- Live React + Vite + Tailwind CSS v4 frontend (`src/`) and Express + Knex + MySQL backend (`server/`).
- Public marketing pages (`/`, `/products`, `/products/:slug`, `/solutions`, `/industries`, `/pricing`, `/about`, `/contact`, `/resources`) and authenticated workspace routes (`/dashboard`, `/workers`, `/positions`, `/absences`, `/assignments`, `/requisitions`, `/procurement`, `/sales`, `/ecosystem`).
- Avoid unsupported customer counts, certifications, or unimplemented feature claims.

## Product Principles

1. One unified relational core with integrated cross-department workflows.
2. Strict multi-tenant isolation, role-based access control, and subscription-scoped modules.
3. Reusable components and consistent layout architecture across every module.
4. Honest representation of live vs. planned capabilities.
5. Accessible, responsive, and fast across desktop, laptop, tablet, and mobile.
