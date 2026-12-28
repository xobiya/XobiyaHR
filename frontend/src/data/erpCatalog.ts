import {
  Users,
  UserPlus,
  Clock,
  CalendarOff,
  Banknote,
  TrendingUp,
  BookOpen,
  FileSpreadsheet,
  Receipt,
  BarChart3,
  Handshake,
  Contact,
  BadgeDollarSign,
  HeartHandshake,
  Boxes,
  ShoppingCart,
  Factory,
  Truck,
  HardDrive,
  FolderKanban,
  FileText,
  Calendar,
  MessageSquare,
  LifeBuoy,
  LayoutDashboard,
  Layers,
  Briefcase,
  Building2,
  ShieldCheck,
  Workflow,
  Globe,
  Cpu,
  type LucideIcon,
} from 'lucide-react';

export interface ErpModuleItem {
  id: string;
  name: string;
  description: string;
  icon: LucideIcon;
  route: string;
  badge?: string;
}

export interface ErpModuleCategory {
  id: string;
  label: string;
  tagline: string;
  accent: string;
  modules: ErpModuleItem[];
}

export const ERP_MODULE_CATEGORIES: ErpModuleCategory[] = [
  {
    id: 'hr',
    label: 'Human Resources',
    tagline: 'Complete workforce lifecycle from requisition to payroll.',
    accent: 'text-[#FE4E00] dark:text-[#FF7438] bg-orange-50 dark:bg-orange-950/60 border-orange-200 dark:border-orange-800/70',
    modules: [
      { id: 'employees', name: 'Employees', description: 'Centralized worker directory, org charts, contracts, and compliance records.', icon: Users, route: '/workers', badge: 'Core' },
      { id: 'recruitment', name: 'Recruitment', description: 'Headcount requisitions, applicant pipelines, and structured hiring approvals.', icon: UserPlus, route: '/requisitions' },
      { id: 'attendance', name: 'Attendance', description: 'Shift scheduling, clock-in telemetry, and overtime policy tracking.', icon: Clock, route: '/assignments' },
      { id: 'time-off', name: 'Time Off', description: 'Automated leave balances, accrual rules, and manager approval flows.', icon: CalendarOff, route: '/absences' },
      { id: 'payroll', name: 'Payroll', description: 'Multi-entity payroll runs, tax deductions, and direct general ledger posting.', icon: Banknote, route: '/ecosystem' },
      { id: 'performance', name: 'Performance', description: 'Goal alignment, position competency reviews, and compensation cycles.', icon: TrendingUp, route: '/positions' },
    ],
  },
  {
    id: 'finance',
    label: 'Finance',
    tagline: 'Real-time general ledger, payables, receivables, and audit-ready reporting.',
    accent: 'text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/60 border-emerald-200 dark:border-emerald-800',
    modules: [
      { id: 'accounting', name: 'Accounting', description: 'Multi-currency general ledger, automated journal entries, and bank reconciliation.', icon: BookOpen, route: '/accounting', badge: 'Core' },
      { id: 'invoicing', name: 'Invoicing', description: 'Automated customer billing, recurring schedules, and payment tracking.', icon: FileSpreadsheet, route: '/sales' },
      { id: 'expenses', name: 'Expenses', description: 'Employee receipt capture, policy enforcement, and instant reimbursement.', icon: Receipt, route: '/procurement' },
      { id: 'financial-reports', name: 'Financial Reports', description: 'Live P&L, balance sheets, cash flow forecasts, and departmental cost centers.', icon: BarChart3, route: '/dashboard' },
    ],
  },
  {
    id: 'sales-crm',
    label: 'Sales and CRM',
    tagline: 'Connect pipeline velocity directly to fulfillment and revenue recognition.',
    accent: 'text-[#FE4E00] dark:text-[#FF7438] bg-orange-50 dark:bg-orange-950/60 border-orange-200 dark:border-orange-800/70',
    modules: [
      { id: 'crm', name: 'CRM', description: 'Visual deal pipelines, territory routing, and weighted revenue forecasting.', icon: Handshake, route: '/sales', badge: 'Popular' },
      { id: 'contacts', name: 'Contacts', description: 'Unified account hierarchy, stakeholder mapping, and interaction history.', icon: Contact, route: '/sales' },
      { id: 'sales', name: 'Sales', description: 'Quote-to-cash workflows, order approvals, and commission calculations.', icon: BadgeDollarSign, route: '/sales' },
      { id: 'customer-mgmt', name: 'Customer Management', description: 'SLA tracking, renewal health scores, and account lifecycle governance.', icon: HeartHandshake, route: '/sales' },
    ],
  },
  {
    id: 'operations',
    label: 'Operations',
    tagline: 'End-to-end procurement, inventory control, manufacturing, and asset custody.',
    accent: 'text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/60 border-amber-200 dark:border-amber-800',
    modules: [
      { id: 'inventory', name: 'Inventory', description: 'Real-time multi-warehouse stock levels, reorder triggers, and batch traceability.', icon: Boxes, route: '/procurement' },
      { id: 'purchase', name: 'Purchase', description: 'Vendor catalogs, three-way PO matching, and automated goods receipts.', icon: ShoppingCart, route: '/procurement', badge: 'Core' },
      { id: 'manufacturing', name: 'Manufacturing', description: 'Bills of materials, work center capacity, and certified operator scheduling.', icon: Factory, route: '/ecosystem' },
      { id: 'logistics', name: 'Logistics', description: 'Fleet dispatch, carrier tracking, and inbound/outbound dock scheduling.', icon: Truck, route: '/ecosystem' },
      { id: 'assets', name: 'Assets', description: 'Hardware & equipment custody, depreciation schedules, and maintenance logs.', icon: HardDrive, route: '/assignments' },
    ],
  },
  {
    id: 'productivity',
    label: 'Productivity',
    tagline: 'Keep cross-functional teams aligned on projects, docs, and internal support.',
    accent: 'text-cyan-600 dark:text-cyan-400 bg-cyan-50 dark:bg-cyan-950/60 border-cyan-200 dark:border-cyan-800',
    modules: [
      { id: 'projects', name: 'Projects', description: 'Resource-staffed project plans, milestones, and real-time labor costing.', icon: FolderKanban, route: '/assignments' },
      { id: 'documents', name: 'Documents', description: 'Versioned SOPs, employee contracts, and audit-ready compliance vaults.', icon: FileText, route: '/ecosystem' },
      { id: 'calendar', name: 'Calendar', description: 'Unified team availability, leave overlays, and shift planning calendars.', icon: Calendar, route: '/absences' },
      { id: 'chat', name: 'Chat', description: 'Contextual channels linked directly to purchase orders, deals, and tickets.', icon: MessageSquare, route: '/ecosystem' },
      { id: 'help-desk', name: 'Help Desk', description: 'Internal IT & HR service desk with SLA routing and knowledge base.', icon: LifeBuoy, route: '/ecosystem' },
    ],
  },
];

export interface MegaMenuGroup {
  heading: string;
  items: {
    name: string;
    description: string;
    icon: LucideIcon;
    href: string;
    badge?: string;
  }[];
}

export interface MegaMenuConfig {
  id: 'product' | 'solutions' | 'industries' | 'resources';
  label: string;
  featured: {
    title: string;
    description: string;
    ctaLabel: string;
    href: string;
  };
  groups: MegaMenuGroup[];
}

export const MEGA_MENUS: Record<MegaMenuConfig['id'], MegaMenuConfig> = {
  product: {
    id: 'product',
    label: 'Product',
    featured: {
      title: 'XobiyaERP Core Platform',
      description: 'One unified data model connecting Human Capital, Finance, Procurement, and Sales without fragile sync scripts.',
      ctaLabel: 'Explore Modules',
      href: '#modules',
    },
    groups: [
      {
        heading: 'Core Suites',
        items: [
          { name: 'Human Resources', description: 'Workers, positions, leave, and payroll.', icon: Users, href: '#modules', badge: 'Core' },
          { name: 'Finance & Ledger', description: 'Accounting, invoicing, and live P&L.', icon: BookOpen, href: '#modules' },
          { name: 'Sales & CRM', description: 'Pipeline, contacts, and quote-to-cash.', icon: Handshake, href: '#modules' },
          { name: 'Supply Chain & Ops', description: 'Procurement, inventory, and manufacturing.', icon: Boxes, href: '#modules' },
        ],
      },
      {
        heading: 'Platform Capabilities',
        items: [
          { name: 'Workflow Automation', description: 'Cross-module triggers and approvals.', icon: Workflow, href: '#automation' },
          { name: 'Analytics & Telemetry', description: 'Real-time executive dashboards.', icon: BarChart3, href: '#analytics' },
          { name: 'Security & RBAC', description: 'SOC 2 controls and tenant isolation.', icon: ShieldCheck, href: '#security' },
          { name: 'API & Integrations', description: 'REST, webhooks, and enterprise connectors.', icon: Cpu, href: '#integrations' },
        ],
      },
    ],
  },
  solutions: {
    id: 'solutions',
    label: 'Solutions',
    featured: {
      title: 'Built for Every Operator',
      description: 'Tailored workspaces for CHROs, CFOs, COOs, and Revenue leaders with strict role-based governance.',
      ctaLabel: 'See Workflows',
      href: '#automation',
    },
    groups: [
      {
        heading: 'By Department',
        items: [
          { name: 'People & Talent Teams', description: 'Automate onboarding, requisitions, and leave.', icon: Users, href: '#modules' },
          { name: 'Finance & Controlling', description: 'Close books faster with live payroll sync.', icon: BadgeDollarSign, href: '#modules' },
          { name: 'Procurement & Ops', description: 'Streamline vendor POs and asset custody.', icon: ShoppingCart, href: '#modules' },
        ],
      },
      {
        heading: 'By Company Stage',
        items: [
          { name: 'Growth Enterprises', description: 'Replace 12 disconnected SaaS tools.', icon: TrendingUp, href: '#pricing' },
          { name: 'Multi-Entity Global', description: 'Consolidated reporting across subsidiaries.', icon: Globe, href: '#industries' },
        ],
      },
    ],
  },
  industries: {
    id: 'industries',
    label: 'Industries',
    featured: {
      title: 'Industry-Ready Blueprints',
      description: 'Pre-configured compliance, costing, and operational templates designed for complex sectors.',
      ctaLabel: 'View Industries',
      href: '#industries',
    },
    groups: [
      {
        heading: 'Sectors',
        items: [
          { name: 'Manufacturing', description: 'Shop-floor labor costing and BOM control.', icon: Factory, href: '#industries' },
          { name: 'Professional Services', description: 'PSA staffing, utilization, and billing.', icon: Briefcase, href: '#industries' },
          { name: 'Retail & Distribution', description: 'Multi-warehouse stock and omnichannel sales.', icon: Truck, href: '#industries' },
          { name: 'Technology & SaaS', description: 'Headcount planning and recurring revenue.', icon: Building2, href: '#industries' },
        ],
      },
    ],
  },
  resources: {
    id: 'resources',
    label: 'Resources',
    featured: {
      title: 'Enterprise Implementation',
      description: 'Architecture guides, migration playbooks, and API documentation for engineering and ops teams.',
      ctaLabel: 'Read FAQ',
      href: '#faq',
    },
    groups: [
      {
        heading: 'Learn & Support',
        items: [
          { name: 'Architecture & Security', description: 'Zero-trust RBAC and audit logging.', icon: ShieldCheck, href: '#security' },
          { name: 'Integration Catalog', description: 'Connect banks, SSO, and data warehouses.', icon: Layers, href: '#integrations' },
          { name: 'FAQ & Onboarding', description: 'Answers on deployment and pricing.', icon: LifeBuoy, href: '#faq' },
        ],
      },
    ],
  },
};

export type AppNavGroupId =
  | 'main'
  | 'communication'
  | 'hr'
  | 'sales-crm'
  | 'procurement-finance'
  | 'operations'
  | 'administration';

export type ModuleAvailability = 'live' | 'connected' | 'planned';

export interface AppNavItem {
  id: string;
  path: string;
  label: string;
  icon: LucideIcon;
  group: AppNavGroupId;
  shortcut?: string;
  roles?: string[];
  availability: ModuleAvailability;
  description: string;
}

export const APP_NAV_GROUPS: { id: AppNavGroupId; label: string; defaultOpen?: boolean }[] = [
  { id: 'main', label: 'Main', defaultOpen: true },
  { id: 'communication', label: 'Communication and Documents', defaultOpen: false },
  { id: 'hr', label: 'Human Resources', defaultOpen: true },
  { id: 'sales-crm', label: 'Sales and Customer Management', defaultOpen: true },
  { id: 'procurement-finance', label: 'Procurement and Finance', defaultOpen: true },
  { id: 'operations', label: 'Products and Operations', defaultOpen: false },
  { id: 'administration', label: 'Administration', defaultOpen: false },
];

export const APP_NAV_ITEMS: AppNavItem[] = [
  // Main
  {
    id: 'dashboard',
    path: '/dashboard',
    label: 'Dashboard',
    icon: LayoutDashboard,
    group: 'main',
    shortcut: 'G D',
    availability: 'live',
    description: 'Business overview, KPIs, approvals, and module activity',
  },

  // Communication and Documents
  {
    id: 'chat',
    path: '/modules/chat',
    label: 'Chat',
    icon: MessageSquare,
    group: 'communication',
    availability: 'planned',
    description: 'Internal team messaging and department discussions',
  },
  {
    id: 'documents',
    path: '/modules/documents',
    label: 'Documents',
    icon: FileText,
    group: 'communication',
    availability: 'connected',
    description: 'Company policies, templates, and shared file records',
  },
  {
    id: 'front-desk',
    path: '/modules/front-desk',
    label: 'Front Desk',
    icon: Building2,
    group: 'communication',
    availability: 'planned',
    description: 'Visitor check-in, reception logs, and inquiry routing',
  },

  // Human Resources
  {
    id: 'employees',
    path: '/workers',
    label: 'Employees',
    icon: Users,
    group: 'hr',
    shortcut: 'G W',
    availability: 'live',
    description: 'Employee directory, contracts, and org structure',
  },
  {
    id: 'recruitment',
    path: '/requisitions',
    label: 'Recruitment',
    icon: UserPlus,
    group: 'hr',
    shortcut: 'G R',
    availability: 'live',
    description: 'Hiring requisitions, role approvals, and staffing status',
  },
  {
    id: 'attendance',
    path: '/assignments',
    label: 'Attendance',
    icon: Clock,
    group: 'hr',
    availability: 'connected',
    description: 'Active staffing assignments and team coverage tracking',
  },
  {
    id: 'time-off',
    path: '/absences',
    label: 'Time Off',
    icon: CalendarOff,
    group: 'hr',
    shortcut: 'G A',
    availability: 'live',
    description: 'Leave requests, balances, and manager approvals',
  },
  {
    id: 'calendar',
    path: '/modules/calendar',
    label: 'Calendar',
    icon: Calendar,
    group: 'hr',
    availability: 'connected',
    description: 'Team availability, leave schedules, and key milestones',
  },
  {
    id: 'performance',
    path: '/positions',
    label: 'Performance',
    icon: TrendingUp,
    group: 'hr',
    shortcut: 'G P',
    availability: 'live',
    description: 'Job positions, seat budgets, and role accountability',
  },
  {
    id: 'shifts',
    path: '/modules/shifts',
    label: 'Shifts',
    icon: Workflow,
    group: 'hr',
    availability: 'planned',
    description: 'Shift templates, rotations, and daily crew scheduling',
  },
  {
    id: 'payroll',
    path: '/modules/payroll',
    label: 'Payroll',
    icon: Banknote,
    group: 'hr',
    roles: ['admin', 'manager', 'accountant'],
    availability: 'connected',
    description: 'Payroll cycles, periods, and general ledger summaries',
  },
  {
    id: 'biometric',
    path: '/modules/biometric',
    label: 'Biometric',
    icon: ShieldCheck,
    group: 'hr',
    roles: ['admin', 'manager'],
    availability: 'planned',
    description: 'Device integration and automated clock-in verification',
  },

  // Sales and Customer Management
  {
    id: 'crm',
    path: '/crm',
    label: 'CRM',
    icon: Handshake,
    group: 'sales-crm',
    shortcut: 'G C',
    roles: ['admin', 'manager', 'sales', 'crm_admin', 'crm_manager', 'sales_manager', 'sales_team_leader', 'salesperson', 'crm_viewer'],
    availability: 'live',
    description: 'Pipeline management, deals, and revenue forecasting',
  },
  {
    id: 'contacts',
    path: '/modules/contacts',
    label: 'Contacts',
    icon: Contact,
    group: 'sales-crm',
    roles: ['admin', 'manager', 'sales', 'accountant'],
    availability: 'connected',
    description: 'Unified customer, stakeholder, and supplier address book',
  },
  {
    id: 'sales',
    path: '/sales',
    label: 'Sales',
    icon: BadgeDollarSign,
    group: 'sales-crm',
    shortcut: 'G S',
    roles: ['admin', 'manager', 'sales', 'accountant'],
    availability: 'live',
    description: 'Customers, sales orders, fulfillment, and invoicing',
  },

  // Procurement and Finance
  {
    id: 'purchase',
    path: '/procurement',
    label: 'Purchase',
    icon: ShoppingCart,
    group: 'procurement-finance',
    shortcut: 'G O',
    roles: ['admin', 'manager', 'accountant'],
    availability: 'live',
    description: 'Suppliers, purchase requests, POs, and goods receipts',
  },
  {
    id: 'accounting',
    path: '/accounting',
    label: 'Accounting',
    icon: BookOpen,
    group: 'procurement-finance',
    shortcut: 'G L',
    roles: ['admin', 'manager', 'accountant'],
    availability: 'live',
    description: 'Chart of accounts, journals, taxes, and payment terms',
  },
  {
    id: 'expense',
    path: '/modules/expense',
    label: 'Expense',
    icon: Receipt,
    group: 'procurement-finance',
    roles: ['admin', 'manager', 'accountant'],
    availability: 'connected',
    description: 'Team expense claims, approvals, and spend tracking',
  },

  // Products and Operations
  {
    id: 'products',
    path: '/modules/products',
    label: 'Products',
    icon: Boxes,
    group: 'operations',
    roles: ['admin', 'manager', 'sales', 'accountant'],
    availability: 'connected',
    description: 'Product catalog, SKUs, and pricing structure',
  },
  {
    id: 'manufacturing',
    path: '/modules/manufacturing',
    label: 'Manufacturing',
    icon: Factory,
    group: 'operations',
    roles: ['admin', 'manager'],
    availability: 'planned',
    description: 'Production orders, bills of materials, and shop floor',
  },
  {
    id: 'inventory',
    path: '/modules/inventory',
    label: 'Inventory',
    icon: Boxes,
    group: 'operations',
    roles: ['admin', 'manager', 'accountant'],
    availability: 'connected',
    description: 'Stock visibility, warehouses, and goods movement',
  },
  {
    id: 'logistics',
    path: '/modules/logistics',
    label: 'Logistics',
    icon: Truck,
    group: 'operations',
    roles: ['admin', 'manager'],
    availability: 'connected',
    description: 'Inbound supplier deliveries and outbound dispatch',
  },
  {
    id: 'projects',
    path: '/modules/projects',
    label: 'Projects',
    icon: FolderKanban,
    group: 'operations',
    availability: 'connected',
    description: 'Project staffing, assignments, and task tracking',
  },
  {
    id: 'assets',
    path: '/modules/assets',
    label: 'Assets',
    icon: HardDrive,
    group: 'operations',
    roles: ['admin', 'manager', 'accountant'],
    availability: 'connected',
    description: 'Company equipment custody and depreciation logs',
  },
  {
    id: 'operations',
    path: '/ecosystem',
    label: 'Operations',
    icon: Layers,
    group: 'operations',
    shortcut: 'G E',
    availability: 'live',
    description: 'Cross-module ERP ecosystem and live data flows',
  },
  {
    id: 'help-desk',
    path: '/modules/help-desk',
    label: 'Help Desk',
    icon: LifeBuoy,
    group: 'operations',
    availability: 'planned',
    description: 'Internal IT, HR, and operational support tickets',
  },

  // Administration
  {
    id: 'settings',
    path: '/modules/settings',
    label: 'Settings',
    icon: Cpu,
    group: 'administration',
    roles: ['admin'],
    availability: 'connected',
    description: 'Workspace configuration, roles, and access control',
  },
];

export function isRoleAdmin(role?: string | null): boolean {
  const normalized = role?.toLowerCase() || '';
  return normalized === 'admin' || normalized === 'super-admin' || normalized === 'super_admin';
}

export function isNavItemPermitted(item: AppNavItem, role?: string | null): boolean {
  if (!item.roles || item.roles.length === 0) return true;
  if (isRoleAdmin(role)) return true;
  return item.roles.includes((role || 'employee').toLowerCase());
}
