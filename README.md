# xobiyaERP

**One Platform. Every Business Operation. Connected.**

`xobiyaERP` is a modular, multi-department Enterprise Resource Planning (ERP) web platform built with **React**, **TypeScript**, **Vite**, and **Tailwind CSS** on the frontend, paired with a **Laravel 13** and **Laravel Sanctum** REST API backend. It unifies a public multi-page SaaS marketing website with an authenticated, role-based ERP workspace covering Human Resources, Finance & Accounting, Sales & CRM, Procurement, Inventory, and Operations.

> **Repository note:** The repository folder is `XobiyaHR`; the official product and workspace name across the application, UI, and documentation is **`xobiyaERP`**.

---

## Table of Contents

- [Key Capabilities](#key-capabilities)
- [Technology Stack](#technology-stack)
- [Project Structure](#project-structure)
- [Application Routes](#application-routes)
- [ERP Module Inventory](#erp-module-inventory)
- [REST API Overview](#rest-api-overview)
- [Local Development Setup](#local-development-setup)
- [Running with Docker](#running-with-docker)
- [Scripts & Verification](#scripts--verification)
- [Engineering & Design Conventions](#engineering--design-conventions)
- [Security & Multi-Tenancy](#security--multi-tenancy)
- [Documentation Index](#documentation-index)

---

## Key Capabilities

- **Public SaaS Marketing Website:** Multi-page public storefront featuring a structured mega-menu navbar, language switcher (`EN`, `AM`, `OM`, `TI`, `FR`, `AR`), interactive ERP module explorer, dedicated module landing pages (`/products/:slug`), solutions, industries, pricing, resources, about, and contact pages.
- **Role-Based ERP Workspace:** Authenticated `AppShell` protected by Laravel Sanctum bearer token authentication (`AuthContext`) with role-aware navigation filtering (`isNavItemPermitted`, `isRoleAdmin`).
- **Executive Dashboard:** Period-selectable business overview (`This month`, `Last 30 days`, `This quarter`, `Year to date`), KPI cards, Recharts revenue & purchase visualizations, pending approvals queue, recent transactions table, notifications feed, and an authorized module directory.
- **Collapsible Sidebar & Command Palette:** 28-module sidebar (`AppSidebar`) organized into 7 logical groups with inline module filtering, pinned & recently visited modules persisted in `localStorage`, mobile drawer navigation, and a global `⌘K` / `Ctrl+K` `CommandPalette`.
- **Light & Dark Themes:** System-aware theme switching (`ThemeProvider`) using `Inter` for application UI and `Manrope` for marketing display typography, with tabular numerals for financial figures.

---

## Technology Stack

### Frontend (`frontend/`)

| Technology | Version | Purpose |
| --- | --- | --- |
| React | `^19.0.1` | UI component runtime |
| TypeScript | `~5.8.2` | Static type checking (`tsc --noEmit`) |
| Vite | `^6.2.3` | Dev server & production bundler |
| Tailwind CSS | `^4.1.14` | Utility-first styling (`@tailwindcss/vite`) |
| React Router DOM | `^6.30.6` | Client-side routing |
| TanStack React Query | `^5.108.9` | Server-state caching & synchronization |
| Recharts | `^3.8.1` | Dashboard & analytics charts |
| Motion | `^12.38.0` | Reduced-motion-safe UI transitions |
| Lucide React | `^0.546.0` | Consistent UI iconography |
| Day.js | `^1.11.23` | Date formatting & calculations |

### Backend (`backend/`)

| Technology | Version | Purpose |
| --- | --- | --- |
| PHP | `^8.0` (8.3+ recommended) | Server runtime |
| Laravel Framework | `^13.48` | REST API, routing, ORM, middleware |
| Laravel Sanctum | `^4.5` | Token-based API authentication |
| SQLite / MySQL | SQLite default in dev/Docker | Relational database storage |
| PHPUnit | `^12.5` | Backend automated testing |

---

## Project Structure

```text
XobiyaHR/
├── frontend/                     # React + Vite + TypeScript SPA
│   ├── src/
│   │   ├── components/
│   │   │   ├── app/              # AppSidebar, CommandPalette
│   │   │   ├── landing/          # Navbar, HeroSection, ModuleExplorer, FeatureShowcase, LandingSections
│   │   │   ├── loading/          # Skeleton states
│   │   │   └── ui/               # Shared UI primitives & toast system
│   │   ├── data/                 # erpCatalog.ts, modulePagesData.ts
│   │   ├── lib/                  # api.js, AuthContext, ThemeContext, query-client
│   │   ├── pages/
│   │   │   ├── accounting/       # Accounting module workspace
│   │   │   ├── crm/              # CRM pipeline & lead management
│   │   │   └── *.tsx             # Marketing pages & ERP module workspaces
│   │   ├── App.tsx               # Public routes + authenticated AppShell
│   │   ├── index.css             # Theme tokens & typography
│   │   └── types.ts              # Shared TypeScript interfaces
│   ├── .env.example
│   ├── package.json
│   ├── tsconfig.json
│   └── vite.config.ts
├── backend/                      # Laravel 13 REST API
│   ├── app/
│   │   ├── Http/Controllers/Api/ # Auth, Accounting, Crm, Hr, Inventory controllers
│   │   └── Models/               # Eloquent domain models
│   ├── database/                 # Migrations, seeders, SQLite database
│   ├── routes/
│   │   ├── api.php               # Core, Inventory, CRM, and Accounting routes
│   │   └── hr.php                # HR, Attendance, Leave, Payroll, Expenses, Appraisals, Training
│   ├── composer.json
│   └── artisan
├── docker/                       # Container definitions & compose file
│   ├── backend.Dockerfile
│   └── docker-compose.yml
├── docs/                         # Project & redesign documentation
├── AGENTS.md                     # Frontend engineering & verification rules
├── PRODUCT.md                    # Official xobiyaERP product specification
└── README.md
```

---

## Application Routes

### Public Marketing & Auth Routes

| Path | Component | Description |
| --- | --- | --- |
| `/` | `LandingPage` | Main xobiyaERP SaaS marketing homepage |
| `/products` | `ProductsOverviewPage` | Full ERP suite & module directory |
| `/products/:slug` | `ModuleLandingPage` | Dedicated landing page for each ERP module |
| `/solutions` | `SolutionsPage` | Department & company-stage solutions |
| `/industries` | `IndustriesPage` | Industry blueprints & operational workflows |
| `/pricing` | `PricingPage` | Subscription tiers & module packaging |
| `/about` | `AboutPage` | Company mission & platform architecture |
| `/contact` | `ContactPage` | Demo request & enterprise inquiry |
| `/resources` | `ResourcesPage` | Guides, security notes, and FAQs |
| `/login` | `LoginRoute` | Authenticated sign-in (redirects to `/dashboard` when signed in) |

### Authenticated Workspace Routes (`AppShell`)

| Path | Component | Description |
| --- | --- | --- |
| `/dashboard` | `Dashboard` | Executive KPIs, charts, approvals, and module launcher |
| `/workers` | `Workers` | Employee directory, contracts, and org records |
| `/positions` | `Positions` | Job positions, seat budgets, and role tracking |
| `/absences` | `Absences` | Leave requests, balances, and approvals |
| `/assignments` | `Assignments` | Staffing assignments & attendance coverage |
| `/requisitions` | `Requisitions` | Hiring requisitions and staffing approvals |
| `/procurement` | `Procurement` | Suppliers, purchase requests, POs, and receipts |
| `/crm` | `Crm` | Sales pipeline, leads, stages, and conversion |
| `/sales` | `Sales` | Customers, sales orders, fulfillment, and invoicing |
| `/accounting` | `Accounting` | Chart of accounts, journals, taxes, and payment terms |
| `/ecosystem` | `Ecosystem` | Cross-module ERP data flow & operations view |
| `/modules/:moduleId` | `ModuleWorkspacePage` | Workspace view for connected & planned sidebar modules |

---

## ERP Module Inventory

The authenticated sidebar (`frontend/src/data/erpCatalog.ts`) organizes **28 modules** across **7 groups**, with honest status indicators (`Live`, `Connected`, `Planned`) and role-based access filtering:

| Group | Modules | Status |
| --- | --- | --- |
| **Main** | Dashboard | Live |
| **Communication and Documents** | Documents (`Connected`), Chat (`Planned`), Front Desk (`Planned`) | Mixed |
| **Human Resources** | Employees (`Live`), Recruitment (`Live`), Time Off (`Live`), Performance (`Live`), Attendance (`Connected`), Calendar (`Connected`), Payroll (`Connected`), Shifts (`Planned`), Biometric (`Planned`) | Mixed |
| **Sales and Customer Management** | CRM (`Live`), Sales (`Live`), Contacts (`Connected`) | Live / Connected |
| **Procurement and Finance** | Purchase (`Live`), Accounting (`Live`), Expense (`Connected`) | Live / Connected |
| **Products and Operations** | Operations (`Live`), Products (`Connected`), Inventory (`Connected`), Logistics (`Connected`), Projects (`Connected`), Assets (`Connected`), Manufacturing (`Planned`), Help Desk (`Planned`) | Mixed |
| **Administration** | Settings (`Connected` — admin role) | Connected |

---

## REST API Overview

All API endpoints are served under `/api` (default local base URL: `http://localhost:8000/api`) and secured with `auth:sanctum` unless explicitly noted.

| Domain | Key Endpoints | Source |
| --- | --- | --- |
| **Authentication** | `POST /login`, `POST /register`, `POST /auth/login`, `POST /auth/register`, `GET /auth/me`, `POST /auth/logout`, `GET /user` | `backend/routes/api.php` |
| **Dashboard** | `GET /dashboard/stats` | `backend/routes/api.php` |
| **Inventory** | `apiResource /warehouses`, `GET /inventory/products`, `GET /inventory/products/{product}` | `backend/routes/api.php` |
| **CRM** | Secured `/api/crm/*` endpoints with `crm.permission:*`: dashboard (17 SQL KPIs), reports, leads (CRUD, duplicates, bulk actions, CSV import/export, idempotent convert, assign, won/lost/restore, timeline, notes, attachments, followers), opportunities & pipeline stage transitions, won-opportunity real sales quotation creation, customers/contacts (shared `res_partners` + legacy `contacts` sync), teams/members/targets/performance, rule-based auto-assignment, activities, sources/campaigns, configuration CRUD & audit logs; scheduled `crm:send-reminders` and `crm:auto-assign`; legacy `/leads`, `/stages`, `/teams`, `/activities`, `/settings`, `/scoring-*` etc. remain as authenticated, permission/tenant-scoped aliases | `backend/routes/crm.php` |
| **Accounting** | `apiResource` for `/accounts`, `/journals`, `/taxes`, `/payment-terms`, `/currency-rates` | `backend/routes/api.php` |
| **HR & Workforce** | Scoped under `/hr/*` with `hr.permission:*` middleware: overview, notifications, audit logs, departments, job positions, work schedules, holidays, org chart, employees, recruitment, attendance (+ public device `POST /hr/attendance/ingest`), leave, contracts, payroll, expenses, appraisals, skills/training, and reports | `backend/routes/hr.php` |

---

## Local Development Setup

### Prerequisites

- **Node.js** `>= 20` and **npm**
- **PHP** `>= 8.0` (8.3+ recommended) with `pdo_sqlite` / `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`
- **Composer** `>= 2`

### 1. Backend Setup (`backend/`)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Configure `backend/.env` for your local database (SQLite or MySQL). If using SQLite, ensure the database file exists before migrating:

```bash
# On Linux/macOS: touch database/database.sqlite
# On PowerShell:  New-Item -ItemType File -Force database/database.sqlite
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

The Laravel API will listen on `http://localhost:8000` (`http://127.0.0.1:8000/api`).

### 2. Frontend Setup (`frontend/`)

In a separate terminal from the repository root:

```bash
cd frontend
npm install
cp .env.example .env
npm run dev
```

`frontend/.env.example` configures:

```env
VITE_API_URL=http://localhost:8000/api
```

The Vite dev server runs at `http://localhost:3000`.

> **Production note:** `frontend/src/lib/api.js` enforces an `https://` `VITE_API_URL` in production builds to prevent insecure API traffic.

---

## Running with Docker

A multi-service Docker configuration is provided in `docker/docker-compose.yml`:

```bash
docker compose -f docker/docker-compose.yml up --build
```

- **Frontend:** `http://localhost:3000` (`VITE_API_URL=http://localhost:8000/api`)
- **Backend:** `http://localhost:8000` (configured with SQLite at `/app/backend/database/database.sqlite`)

---

## Scripts & Verification

Run frontend checks from the repository root using `--prefix frontend` (or inside `frontend/`):

| Command | Purpose |
| --- | --- |
| `npm --prefix frontend run dev` | Start Vite development server on port `3000` |
| `npm --prefix frontend run lint` | Run TypeScript type checking (`tsc --noEmit`) |
| `npm --prefix frontend run build` | Build production bundle with Vite |
| `npm --prefix frontend run preview` | Preview the built production bundle locally |
| `php backend/artisan test` | Run backend PHPUnit test suite |

---

## Engineering & Design Conventions

- **Path Aliases:** `@/` resolves to `frontend/src/` in both `frontend/vite.config.ts` and `frontend/tsconfig.json`.
- **Shared API Client:** Use `useApi()` from `frontend/src/lib/api.js` (`get`, `post`, `put`, `patch`, `delete`). Helpers automatically normalize duplicate leading `/api` prefixes.
- **Shared UI Primitives:** Reuse components in `frontend/src/components/ui/` and toast notifications via `useToast()` inside `ToastProvider`.
- **Type Safety & Docs:** Add or update TypeScript types in `frontend/src/types.ts` for new API payloads and document new routes, pages, and components with JSDoc comments.
- **Pre-Commit Gate:** Verify `npm --prefix frontend run lint` and `npm --prefix frontend run build` both pass with zero errors and no unused imports.

---

## Security & Multi-Tenancy

- Never commit `.env` files, API tokens, or database credentials.
- Preserve Sanctum authentication, `hr.permission:*` and `crm.permission:*` middleware checks, `CompanyScoped` tenant isolation, and role-based UI filtering (`isNavItemPermitted`).
- Keep tenant boundaries and authorization enforced on the backend for every endpoint; frontend role checks are for navigation clarity only and do not replace server-side authorization.

---

## Documentation Index

- [PRODUCT.md](PRODUCT.md) — Official `xobiyaERP` brand identity, positioning, and product rules.
- [AGENTS.md](AGENTS.md) — Frontend pre-flight/post-flight verification checklist and coding standards.
- [docker/docker-compose.yml](docker/docker-compose.yml) — Local container orchestration setup.

### CRM Module Documentation & Deprecations

- [docs/ODOO_CRM_SOURCE_ANALYSIS.md](docs/ODOO_CRM_SOURCE_ANALYSIS.md) — Odoo Community CRM source findings (Community vs Enterprise).
- [docs/CRM_REQUIREMENTS.md](docs/CRM_REQUIREMENTS.md) — Requirements, gap analysis and role/permission matrix.
- [docs/CRM_DATABASE_DESIGN.md](docs/CRM_DATABASE_DESIGN.md) — ER diagram, schema repairs and migrations.
- [docs/CRM_ARCHITECTURE.md](docs/CRM_ARCHITECTURE.md) — Layered architecture, security model and workflows.
- [docs/CRM_IMPLEMENTATION_PLAN.md](docs/CRM_IMPLEMENTATION_PLAN.md) — Phased implementation plan.
- [docs/CRM_API_DOCUMENTATION.md](docs/CRM_API_DOCUMENTATION.md) — Complete REST API contract.
- [docs/CRM_TESTING_REPORT.md](docs/CRM_TESTING_REPORT.md) — Verified test results and defect log.

**Deprecations / removals:**
- Unauthenticated legacy CRM `apiResources` in `backend/routes/api.php` were replaced by `backend/routes/crm.php` with `auth:sanctum`, `crm.permission:*` and tenant scoping; legacy paths remain as secured aliases.
- Legacy frontend views `frontend/src/pages/crm/CrmReports.tsx` and `frontend/src/pages/crm/CrmSettings.tsx` were removed and replaced by `CrmReportsAndConfigView.tsx` and `CrmDashboardView.tsx`; `Crm.tsx` now hosts all 13 CRM sections.
- Email delivery remains integration-ready only (`CrmEmailGateway`); no outbound email is simulated.
