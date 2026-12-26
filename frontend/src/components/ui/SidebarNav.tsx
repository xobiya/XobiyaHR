import { User, Menu, LogOut, Shield, Users, Calendar, Briefcase, Map, DollarSign, TrendingUp, Settings, UserMinus, Truck } from 'lucide-react';
import { cn } from '@/lib/utils';

type NavItem = {
  id: string;
  label: string;
  Icon?: any;
  href?: string;
  hasSubmenu?: boolean;
  submenu?: NavItem[];
  disabled?: boolean;
  ariaLabel?: string;
  className?: string;
};

type OnSelectHandler = (href: string, item: NavItem) => void;

/** ==========================================================================
 *  Sidebar Navigation Component
 *  ===================================================================== */

type SidebarNavProps = {
  activeRoute: string;
  role: 'super-admin' | 'admin' | 'manager' | 'employee' | 'accountant' | 'sales';
  onSelect: OnSelectHandler;
  className?: string;
};

/** ==========================================================================
 *  Role-Based Navigation Configuration
 *  ===================================================================== */

const navConfigs: Record<string, NavItem[]> = {
  'super-admin': [
    { id: 'nav-dashboard', label: 'Dashboard', Icon: Users, href: '/dashboard', ariaLabel: 'Dashboard' },
    { id: 'nav-users', label: 'Users', Icon: Users, href: '/users', ariaLabel: 'User management', hasSubmenu: true, submenu: [
      { id: 'sub-users-list', label: 'All Users', href: '/users', disabled: false },
      { id: 'sub-users-new', label: 'Add User', href: '/users/new', disabled: false },
    ], disabled: false },
    { id: 'nav-employees', label: 'Employees', Icon: User, href: '/employees', ariaLabel: 'Employee management', hasSubmenu: true, submenu: [
      { id: 'sub-employees-list', label: 'List', href: '/employees', disabled: false },
      { id: 'sub-employees-add', label: 'Add Employee', href: '/employees/new', disabled: false },
    ], disabled: false },
    { id: 'nav-finance', label: 'Finance', Icon: DollarSign, href: '/finance', ariaLabel: 'Financial module', hasSubmenu: true, submenu: [
      { id: 'sub-finance-dashboard', label: 'Dashboard', href: '/finance', disabled: false },
      { id: 'sub-finance-invoices', label: 'Invoices', href: '/finance/invoices', disabled: false },
    ], disabled: false },
    { id: 'nav-psa', label: 'PSA', Icon: Briefcase, href: '/psa', ariaLabel: 'Professional Services', hasSubmenu: true, submenu: [
      { id: 'sub-psa-projects', label: 'Projects', href: '/psa/projects', disabled: false },
      { id: 'sub-psa-tasks', label: 'Tasks', href: '/psa/tasks', disabled: false },
    ], disabled: false },
    { id: 'nav-crm', label: 'CRM', Icon: Map, href: '/crm', ariaLabel: 'CRM', hasSubmenu: true, submenu: [
      { id: 'sub-crm-leads', label: 'Leads', href: '/crm/leads', disabled: false },
      { id: 'sub-crm-deals', label: 'Deals', href: '/crm/deals', disabled: false },
    ], disabled: false },
    { id: 'nav-procurement', label: 'Procurement', Icon: Truck, href: '/procurement', ariaLabel: 'Procurement module', hasSubmenu: true, submenu: [
      { id: 'sub-procurement-requests', label: 'Requests', href: '/procurement', disabled: false },
    ], disabled: false },
    { id: 'nav-manufacturing', label: 'Manufacturing', Icon: UserMinus, href: '/manufacturing', ariaLabel: 'Manufacturing module', hasSubmenu: true, submenu: [
      { id: 'sub-manufacturing-orders', label: 'Production Orders', href: '/manufacturing/orders', disabled: false },
    ], disabled: false },
    { id: 'nav-settings', label: 'Settings', Icon: Settings, href: '/settings', ariaLabel: 'System settings' },
    { id: 'nav-logout', label: 'Sign Out', Icon: LogOut, href: '/login', disabled: false, className: 'border-t pt-6' },
  ],

  admin: [
    { id: 'nav-dashboard', label: 'Dashboard', Icon: Users, href: '/dashboard', ariaLabel: 'Dashboard' },
    { id: 'nav-employees', label: 'Employees', Icon: User, href: '/employees', ariaLabel: 'Employee management' },
    { id: 'nav-finance', label: 'Finance', Icon: DollarSign, href: '/finance', ariaLabel: 'Financial module' },
    { id: 'nav-psa', label: 'PSA', Icon: Briefcase, href: '/psa', ariaLabel: 'Professional Services' },
    { id: 'nav-crm', label: 'CRM', Icon: Map, href: '/crm', ariaLabel: 'CRM' },
    { id: 'nav-divider1', label: '', Icon: Menu, className: 'border-b border-primary-100 mb-3' },
    { id: 'nav-settings', label: 'Settings', Icon: Settings, href: '/settings', ariaLabel: 'Settings' },
    { id: 'nav-logout', label: 'Sign Out', Icon: LogOut, href: '/login', disabled: false, className: 'border-t pt-6' },
  ],

  manager: [
    { id: 'nav-dashboard', label: 'Dashboard', Icon: Users, href: '/dashboard', ariaLabel: 'Dashboard' },
    { id: 'nav-team', label: 'Team', Icon: Users, href: '/team', ariaLabel: 'Team management' },
    { id: 'nav-absences', label: 'Absences', Icon: Calendar, href: '/absences', ariaLabel: 'Absence management' },
    { id: 'nav-positions', label: 'Positions', Icon: TrendingUp, href: '/positions', ariaLabel: 'Job positions' },
    { id: 'nav-divider1', label: '', Icon: Menu, className: 'border-b border-primary-100 mb-3' },
    { id: 'nav-settings', label: 'Settings', Icon: Settings, href: '/settings', ariaLabel: 'Settings' },
    { id: 'nav-logout', label: 'Sign Out', Icon: LogOut, href: '/login', disabled: false, className: 'border-t pt-6' },
  ],

  employee: [
    { id: 'nav-dashboard', label: 'Dashboard', Icon: Users, href: '/dashboard', ariaLabel: 'Dashboard' },
    { id: 'nav-absences', label: 'My Absences', Icon: Calendar, href: '/absences', ariaLabel: 'View my absences' },
    { id: 'nav-profile', label: 'Profile', Icon: User, href: '/profile', ariaLabel: 'My profile' },
    { id: 'nav-divider1', label: '', Icon: Menu, className: 'border-b border-primary-100 mb-3' },
    { id: 'nav-logout', label: 'Sign Out', Icon: LogOut, href: '/login', disabled: false, className: 'border-t pt-6' },
  ],

  accountant: [
    { id: 'nav-dashboard', label: 'Dashboard', Icon: Users, href: '/dashboard', ariaLabel: 'Dashboard' },
    { id: 'nav-finance', label: 'Finance', Icon: DollarSign, href: '/finance', ariaLabel: 'Financial module' },
    { id: 'nav-psa', label: 'PSA', Icon: Briefcase, href: '/psa', ariaLabel: 'Professional Services' },
    { id: 'nav-divider1', label: '', Icon: Menu, className: 'border-b border-primary-100 mb-3' },
    { id: 'nav-logout', label: 'Sign Out', Icon: LogOut, href: '/login', disabled: false, className: 'border-t pt-6' },
  ],

  sales: [
    { id: 'nav-dashboard', label: 'Dashboard', Icon: Users, href: '/dashboard', ariaLabel: 'Dashboard' },
    { id: 'nav-crm', label: 'CRM', Icon: Map, href: '/crm', ariaLabel: 'CRM' },
    { id: 'nav-psa', label: 'PSA', Icon: Briefcase, href: '/psa', ariaLabel: 'Professional Services' },
    { id: 'nav-divider1', label: '', Icon: Menu, className: 'border-b border-primary-100 mb-3' },
    { id: 'nav-logout', label: 'Sign Out', Icon: LogOut, href: '/login', disabled: false, className: 'border-t pt-6' },
  ],
};

/** ==========================================================================
 *  Render Navigation Item
 *  ===================================================================== */

function renderNavItem(item: NavItem, isActive: boolean, onSelect: OnSelectHandler) {
  return (
    <li
      key={item.id}
      className={cn(
        'w-full cursor-pointer select-none flex items-center rounded-md px-3 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2',
        isActive && 'bg-primary-100 text-primary-800',
        !isActive && 'text-slate-600 hover:bg-primary-50 hover:text-primary-700',
        item.disabled && 'opacity-50 cursor-not-allowed text-slate-400',
        item.className
      )}
      aria-disabled={item.disabled || undefined}
    >
      {item.Icon && (
        <span className="w-4 h-4 mr-3 flex items-center justify-center">
          <item.Icon size={16} />
        </span>
      )}
      <span className="flex-1">
        {item.label}
      </span>

      {item.hasSubmenu && (
        <svg
          className="w-3 h-3 ml-auto transition-transform group-data-[state=open]:rotate-180"
          viewBox="0 0 24 24"
          fill="currentColor"
        >
          <path d="M9 5l7 7-7 7" />
        </svg>
      )}
    </li>
  );
}

/** ==========================================================================
 *  SidebarNav Component
 *  ===================================================================== */

export default function SidebarNav({ activeRoute, role, onSelect, className }: SidebarNavProps) {
  const navItems = navConfigs[role] || navConfigs.employee;

  return (
    <nav
      aria-label="Main navigation"
      className={cn(
        'w-64 bg-card shadow-2xl border-r border-border flex-shrink-0 flex flex-col h-screen',
        className
      )}
    >
      <ul className="flex-1 overflow-y-auto space-y-1 px-2 pb-4">
        {navItems.map((item) => {
          if (item.label === '' || item.id === 'nav-divider1') {
            return (
              <li
                key={item.id}
                className="w-full border-b border-primary-100 mb-2"
              />
            );
          }

          const isActive = item.href === activeRoute;
          const href = item.href || '#';

          const handleClick = (e: React.MouseEvent) => {
            e.preventDefault();
            onSelect(href, item);
          };

          return (
            <li
              key={item.id}
              className={cn(
                'w-full cursor-pointer select-none flex items-center rounded-md px-3 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2',
                isActive && 'bg-primary-100 text-primary-800',
                !isActive && 'text-slate-600 hover:bg-primary-50 hover:text-primary-700',
                item.disabled && 'opacity-50 cursor-not-allowed text-slate-400',
                item.className
              )}
              aria-disabled={item.disabled || undefined}
              onClick={handleClick}
            >
              <span className="w-4 h-4 mr-3">
                {item.Icon}
              </span>
              <span className="flex-1">
                {item.label}
              </span>

              {item.hasSubmenu && (
                <svg
                  className="w-3 h-3 ml-auto transition-transform group-data-[state=open]:rotate-180"
                  viewBox="0 0 24 24"
                  fill="currentColor"
                >
                  <path d="M9 5l7 7-7 7" />
                </svg>
              )}
            </li>
          );
        })}
      </ul>

      {navItems.some((item) => item.id === 'nav-logout') && (
        <div className="mt-6 pt-6 border-t border-border text-center">
          <button
            onClick={() => onSelect('/login', navItems.find((i) => i.id === 'nav-logout')!)}
            className="w-full py-2 px-3 text-sm font-medium text-red-600 hover:text-red-700"
            aria-label="Sign out"
          >
            Sign Out
          </button>
        </div>
      )}
    </nav>
  );
}

/** ==========================================================================
 *  Export Types
 *  ===================================================================== */

export type { NavItem, SidebarNavProps };