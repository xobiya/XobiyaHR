import { useMemo } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { motion, AnimatePresence } from 'motion/react';
import {
  Activity,
  BarChart3,
  Building2,
  Calendar,
  ChevronLeft,
  ChevronRight,
  Contact,
  FileText,
  Flag,
  GitBranch,
  Globe,
  Handshake,
  LayoutDashboard,
  LayoutGrid,
  LogOut,
  MessageSquare,
  Plus,
  Settings,
  ShoppingCart,
  Target,
  Users,
  X,
  type LucideIcon,
} from 'lucide-react';
import BrandLogo from '../BrandLogo';
import {
  APP_NAV_ITEMS,
  isNavItemPermitted,
  isRoleAdmin,
} from '../../data/erpCatalog';
import { useAuth } from '../../lib/AuthContext';
import { cn } from '../../lib/utils';

interface SidebarEntry {
  key: string;
  label: string;
  path: string;
  icon: LucideIcon;
  active: boolean;
}

interface QuickAction {
  label: string;
  path: string;
  icon: LucideIcon;
}

interface AppContextConfig {
  appName: string;
  entries: SidebarEntry[];
  quickActions: QuickAction[];
}

interface AppSidebarProps {
  collapsed: boolean;
  onToggleCollapse: () => void;
  mobileOpen: boolean;
  onCloseMobile: () => void;
  onOpenLauncher?: () => void;
  pinnedIds: string[];
  onTogglePin: (id: string) => void;
  recentIds: string[];
}

const HR_PATHS = ['/workers', '/positions', '/absences', '/assignments', '/requisitions', '/modules/calendar', '/modules/payroll', '/modules/shifts', '/modules/biometric'];
const FINANCE_PATHS = ['/accounting', '/procurement', '/modules/expense'];
const SALES_PATHS = ['/sales', '/modules/contacts'];
const OPS_PATHS = ['/ecosystem', '/modules/products', '/modules/inventory', '/modules/logistics', '/modules/projects', '/modules/assets', '/modules/manufacturing', '/modules/help-desk'];
const COMM_PATHS = ['/modules/documents', '/modules/chat', '/modules/front-desk'];

export default function AppSidebar({
  collapsed,
  onToggleCollapse,
  mobileOpen,
  onCloseMobile,
  onOpenLauncher,
}: AppSidebarProps) {
  const { user, logout, getModuleStatus } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const admin = isRoleAdmin(user?.role) || Boolean(user?.isSuperAdmin);

  const canAccess = (id: string) => {
    const item = APP_NAV_ITEMS.find((i) => i.id === id);
    if (!item) return true;
    if (!isNavItemPermitted(item, user?.role)) return false;
    const status = getModuleStatus(item.id);
    if (!admin && (status === 'disabled' || status === 'not_activated')) return false;
    return true;
  };

  const context: AppContextConfig = useMemo(() => {
    const pathname = location.pathname;
    const searchParams = new URLSearchParams(location.search);
    const crmTab = searchParams.get('tab') || 'dashboard';

    // 1. CRM App — show ONLY CRM tabs & quick actions
    if (pathname === '/crm') {
      const crmItems: { tab: string; label: string; icon: LucideIcon }[] = [
        { tab: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
        { tab: 'leads', label: 'Leads', icon: Handshake },
        { tab: 'opportunities', label: 'Deals', icon: Target },
        { tab: 'pipeline', label: 'Pipeline', icon: GitBranch },
        { tab: 'customers', label: 'Accounts', icon: Building2 },
        { tab: 'contacts', label: 'Contacts', icon: Contact },
        { tab: 'teams', label: 'Sales Teams', icon: Users },
        { tab: 'activities', label: 'Activities', icon: Activity },
        { tab: 'lost', label: 'Lost Deals', icon: Flag },
        { tab: 'sources', label: 'Sources & UTM', icon: Globe },
        { tab: 'communication', label: 'Notes & Feed', icon: MessageSquare },
        { tab: 'reports', label: 'Reports', icon: BarChart3 },
        { tab: 'configuration', label: 'Settings', icon: Settings },
      ];
      return {
        appName: 'Xobiya CRM',
        entries: crmItems.map((i) => ({
          key: `crm-${i.tab}`,
          label: i.label,
          path: `/crm?tab=${i.tab}`,
          icon: i.icon,
          active: crmTab === i.tab,
        })),
        quickActions: [
          { label: 'Add Lead', path: '/crm?tab=leads', icon: Plus },
          { label: 'Log Activity', path: '/crm?tab=activities', icon: Activity },
          { label: 'View Pipeline', path: '/crm?tab=pipeline', icon: GitBranch },
        ],
      };
    }

    // 2. Human Resources App
    if (HR_PATHS.includes(pathname)) {
      const hrIds = ['employees', 'recruitment', 'attendance', 'time-off', 'calendar', 'performance', 'shifts', 'payroll', 'biometric'];
      return {
        appName: 'Human Resources',
        entries: APP_NAV_ITEMS.filter((i) => hrIds.includes(i.id) && canAccess(i.id)).map((i) => ({
          key: i.id,
          label: i.label,
          path: i.path,
          icon: i.icon,
          active: pathname === i.path,
        })),
        quickActions: [
          { label: 'Add Employee', path: '/workers', icon: Plus },
          { label: 'Leave Requests', path: '/absences', icon: Calendar },
          { label: 'Open Requisitions', path: '/requisitions', icon: FileText },
        ],
      };
    }

    // 3. Finance & Procurement App
    if (FINANCE_PATHS.includes(pathname)) {
      const ids = ['accounting', 'purchase', 'expense'];
      return {
        appName: 'Finance & Purchase',
        entries: APP_NAV_ITEMS.filter((i) => ids.includes(i.id) && canAccess(i.id)).map((i) => ({
          key: i.id,
          label: i.label,
          path: i.path,
          icon: i.icon,
          active: pathname === i.path,
        })),
        quickActions: [
          { label: 'Purchase Orders', path: '/procurement', icon: ShoppingCart },
          { label: 'Chart of Accounts', path: '/accounting', icon: BarChart3 },
        ],
      };
    }

    // 4. Sales App
    if (SALES_PATHS.includes(pathname)) {
      const ids = ['sales', 'contacts', 'crm'];
      return {
        appName: 'Sales Suite',
        entries: APP_NAV_ITEMS.filter((i) => ids.includes(i.id) && canAccess(i.id)).map((i) => ({
          key: i.id,
          label: i.label,
          path: i.path,
          icon: i.icon,
          active: pathname === i.path,
        })),
        quickActions: [
          { label: 'Open Sales', path: '/sales', icon: Plus },
          { label: 'Open CRM', path: '/crm', icon: Handshake },
        ],
      };
    }

    // 5. Operations App
    if (OPS_PATHS.includes(pathname)) {
      const ids = ['operations', 'products', 'inventory', 'logistics', 'projects', 'assets', 'manufacturing', 'help-desk'];
      return {
        appName: 'Operations',
        entries: APP_NAV_ITEMS.filter((i) => ids.includes(i.id) && canAccess(i.id)).map((i) => ({
          key: i.id,
          label: i.label,
          path: i.path,
          icon: i.icon,
          active: pathname === i.path,
        })),
        quickActions: [
          { label: 'ERP Ecosystem', path: '/ecosystem', icon: LayoutGrid },
          { label: 'Inventory', path: '/modules/inventory', icon: Plus },
        ],
      };
    }

    // 6. Communication & Documents App
    if (COMM_PATHS.includes(pathname)) {
      const ids = ['documents', 'chat', 'front-desk'];
      return {
        appName: 'Workspace Docs',
        entries: APP_NAV_ITEMS.filter((i) => ids.includes(i.id) && canAccess(i.id)).map((i) => ({
          key: i.id,
          label: i.label,
          path: i.path,
          icon: i.icon,
          active: pathname === i.path,
        })),
        quickActions: [{ label: 'Documents', path: '/modules/documents', icon: FileText }],
      };
    }

    // 7. Default: Global Dashboard Overview (clean focused list matching screenshot)
    const homeIds = ['dashboard', 'employees', 'time-off', 'crm', 'sales', 'purchase', 'accounting', 'operations', 'documents', 'settings'];
    return {
      appName: 'xobiyaERP',
      entries: APP_NAV_ITEMS.filter((i) => homeIds.includes(i.id) && canAccess(i.id)).map((i) => ({
        key: i.id,
        label: i.label,
        path: i.path,
        icon: i.icon,
        active: pathname === i.path,
      })),
      quickActions: [
        { label: 'Add Employee', path: '/workers', icon: Plus },
        { label: 'Review Time Off', path: '/absences', icon: Calendar },
        ...(canAccess('crm') ? [{ label: 'Add Lead', path: '/crm?tab=leads', icon: Handshake }] : []),
        ...(canAccess('purchase') ? [{ label: 'New Purchase', path: '/procurement', icon: ShoppingCart }] : []),
      ],
    };
  }, [location.pathname, location.search, user?.role, admin]);

  const handleNavigate = (path: string) => {
    navigate(path);
    onCloseMobile();
  };

  const handleLogout = () => {
    logout();
    navigate('/');
  };

  const sidebarContent = (isCollapsed: boolean) => (
    <div className="h-full bg-[#0F172A] text-slate-100 flex flex-col border-r border-slate-800/80 select-none">
      {/* App Header */}
      <div
        className={cn(
          'h-16 px-4 flex items-center justify-between border-b border-white/10 shrink-0',
          isCollapsed && 'justify-center px-2'
        )}
      >
        <button
          type="button"
          onClick={() => handleNavigate('/dashboard')}
          className="flex items-center gap-2.5 cursor-pointer rounded-md p-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]"
          title={context.appName}
        >
          <BrandLogo />
          {!isCollapsed && (
            <span className="font-bold tracking-tight text-[15px] text-white truncate">
              {context.appName}
            </span>
          )}
        </button>

        {!isCollapsed && (
          <button
            type="button"
            onClick={onToggleCollapse}
            aria-label="Collapse sidebar"
            className="hidden lg:flex p-1.5 rounded-md text-slate-300 hover:text-white hover:bg-white/10 transition-colors cursor-pointer"
          >
            <ChevronLeft size={15} />
          </button>
        )}

        <button
          type="button"
          onClick={onCloseMobile}
          aria-label="Close navigation drawer"
          className="lg:hidden p-2 rounded-md text-slate-300 hover:text-white hover:bg-white/10 cursor-pointer"
        >
          <X size={18} />
        </button>
      </div>

      {isCollapsed && (
        <div className="hidden lg:flex justify-center py-2 border-b border-white/10">
          <button
            type="button"
            onClick={onToggleCollapse}
            aria-label="Expand sidebar"
            className="p-2 rounded-md text-slate-300 hover:text-white hover:bg-white/10 transition-colors cursor-pointer"
          >
            <ChevronRight size={15} />
          </button>
        </div>
      )}

      {/* App Switcher Trigger */}
      {onOpenLauncher && (
        <div className={cn('px-3 pt-3 pb-1 shrink-0', isCollapsed && 'px-2 flex justify-center')}>
          <button
            type="button"
            onClick={() => {
              onCloseMobile();
              onOpenLauncher();
            }}
            title={isCollapsed ? 'All Apps' : undefined}
            className={cn(
              'w-full flex items-center gap-2.5 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 text-[12px] font-medium text-slate-200 transition-colors cursor-pointer',
              isCollapsed ? 'justify-center p-2.5' : 'px-3 py-2'
            )}
          >
            <LayoutGrid size={15} className="text-[#FF7438] shrink-0" />
            {!isCollapsed && <span>All Apps</span>}
          </button>
        </div>
      )}

      {/* Contextual Menu Entries (ONLY selected app's items) */}
      <nav
        aria-label={`${context.appName} navigation`}
        className="flex-1 overflow-y-auto px-3 py-3 space-y-1 [scrollbar-width:none] [-ms-overflow-style:none] [&::-webkit-scrollbar]:hidden"
      >
        {context.entries.map((entry) => {
          const Icon = entry.icon;
          return (
            <button
              key={entry.key}
              type="button"
              onClick={() => handleNavigate(entry.path)}
              title={isCollapsed ? entry.label : undefined}
              aria-current={entry.active ? 'page' : undefined}
              className={cn(
                'w-full flex items-center gap-3 rounded-lg text-[13px] transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]',
                isCollapsed ? 'justify-center py-2.5 px-0' : 'px-3 py-2',
                entry.active
                  ? 'bg-[#FE4E00] text-white font-semibold shadow-sm'
                  : 'text-slate-300 hover:text-white hover:bg-white/10 font-medium'
              )}
            >
              <Icon size={16} className="shrink-0" />
              {!isCollapsed && <span className="truncate">{entry.label}</span>}
            </button>
          );
        })}

        {/* Quick Actions for Active App */}
        {!isCollapsed && context.quickActions.length > 0 && (
          <div className="pt-4 mt-4 border-t border-white/10 space-y-1">
            <div className="px-3 pb-1 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-slate-400">
              <span>Quick Actions</span>
              <Plus size={12} />
            </div>
            {context.quickActions.map((qa) => (
              <button
                key={qa.label}
                type="button"
                onClick={() => handleNavigate(qa.path)}
                className="w-full flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[12px] text-slate-300 hover:text-white hover:bg-white/10 transition-colors cursor-pointer"
              >
                <qa.icon size={14} className="shrink-0 text-[#FF7438]" />
                <span className="truncate">{qa.label}</span>
              </button>
            ))}
          </div>
        )}
      </nav>

      {/* User Footer */}
      <div className="mt-auto p-3 border-t border-white/10 shrink-0">
        {user && (
          <div
            className={cn(
              'flex items-center gap-2.5 p-2 rounded-lg bg-white/5',
              isCollapsed && 'justify-center p-1.5 bg-transparent'
            )}
          >
            <div className="w-8 h-8 bg-[#FE4E00] rounded-full flex items-center justify-center text-white text-xs font-bold shrink-0">
              {user.displayName.charAt(0).toUpperCase()}
            </div>
            {!isCollapsed && (
              <>
                <div className="flex-1 min-w-0">
                  <p className="text-xs font-semibold truncate text-white">{user.displayName}</p>
                  <p className="text-[11px] text-slate-300 truncate capitalize">{user.role}</p>
                </div>
                <button
                  type="button"
                  onClick={handleLogout}
                  title="Sign Out"
                  aria-label="Sign Out"
                  className="p-1.5 rounded-md text-slate-300 hover:text-rose-300 hover:bg-white/10 transition-colors cursor-pointer"
                >
                  <LogOut size={15} />
                </button>
              </>
            )}
          </div>
        )}
      </div>
    </div>
  );

  return (
    <>
      <motion.aside
        initial={false}
        animate={{ width: collapsed ? 72 : 240 }}
        transition={{ duration: 0.2, ease: 'easeInOut' }}
        className="hidden lg:block shrink-0 z-20 relative h-screen"
      >
        {sidebarContent(collapsed)}
      </motion.aside>

      <AnimatePresence>
        {mobileOpen && (
          <div className="fixed inset-0 z-50 lg:hidden flex">
            <motion.div
              initial={{ opacity: 0 }}
              animate={{ opacity: 1 }}
              exit={{ opacity: 0 }}
              onClick={onCloseMobile}
              className="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"
            />
            <motion.aside
              initial={{ x: '-100%' }}
              animate={{ x: 0 }}
              exit={{ x: '-100%' }}
              transition={{ type: 'spring', damping: 28, stiffness: 320 }}
              className="relative w-64 max-w-[85vw] h-full z-10"
            >
              {sidebarContent(false)}
            </motion.aside>
          </div>
        )}
      </AnimatePresence>
    </>
  );
}
