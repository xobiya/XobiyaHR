import { lazy, Suspense, useEffect, useState, type ReactNode } from 'react';
import { BrowserRouter, Routes, Route, Navigate, useLocation } from 'react-router-dom';
import { AuthProvider, useAuth } from './lib/AuthContext';
import { ThemeProvider, useTheme } from './lib/ThemeContext';
import { Menu, Search, Sun, Moon, Command, LayoutGrid, Plus, Bell } from 'lucide-react';
import { motion, AnimatePresence, MotionConfig } from 'motion/react';
import { APP_NAV_ITEMS } from './data/erpCatalog';
import AppSidebar from './components/app/AppSidebar';
import AppLauncher from './components/app/AppLauncher';
import CommandPalette from './components/app/CommandPalette';
import { ToastProvider } from './components/ui/use-toast';

import LandingPage from './pages/LandingPage';
import ProductsOverviewPage from './pages/ProductsOverviewPage';
import ModuleLandingPage from './pages/ModuleLandingPage';
import SolutionsPage from './pages/SolutionsPage';
import IndustriesPage from './pages/IndustriesPage';
import PricingPage from './pages/PricingPage';
import AboutPage from './pages/AboutPage';
import ContactPage from './pages/ContactPage';
import ResourcesPage from './pages/ResourcesPage';
import LoginPage from './pages/LoginPage';
import { QueryClientProvider } from '@tanstack/react-query';
import { queryClient } from './lib/query-client';
import { ModulePageSkeleton } from './components/loading/Skeleton';

const AccountingPageLazy = lazy(() => import('./pages/accounting/Accounting'));
const CrmLazy = lazy(() => import('./pages/crm/Crm'));
const DashboardLazy = lazy(() => import('./pages/Dashboard'));
const WorkersLazy = lazy(() => import('./pages/Workers'));
const PositionsLazy = lazy(() => import('./pages/Positions'));
const AbsencesLazy = lazy(() => import('./pages/Absences'));
const AssignmentsLazy = lazy(() => import('./pages/Assignments'));
const RequisitionsLazy = lazy(() => import('./pages/Requisitions'));
const ProcurementLazy = lazy(() => import('./pages/Procurement'));
const SalesLazy = lazy(() => import('./pages/Sales'));
const EcosystemLazy = lazy(() => import('./pages/Ecosystem'));
const ModuleWorkspaceLazy = lazy(() => import('./pages/ModuleWorkspacePage'));

function ModuleRoute({ children }: { children: ReactNode }) {
  return (
    <Suspense fallback={<ModulePageSkeleton />}>
      {children}
    </Suspense>
  );
}

const PINNED_STORAGE_KEY = 'xobiya_pinned_modules';
const RECENT_STORAGE_KEY = 'xobiya_recent_modules';

function AppShellSkeleton() {
  return (
    <div className="h-screen flex bg-[#F4F6F9] dark:bg-[#0B1120] overflow-hidden" role="status" aria-label="Loading workspace">
      <div className="hidden lg:flex w-60 flex-col bg-[#0F172A] p-4 gap-3 shrink-0">
        <div className="h-9 w-36 rounded-lg bg-white/10 animate-pulse" />
        <div className="h-9 w-full rounded-lg bg-white/10 animate-pulse mt-2" />
        <div className="space-y-2 mt-4">
          {Array.from({ length: 8 }).map((_, i) => (
            <div key={i} className="h-8 w-full rounded-lg bg-white/5 animate-pulse" />
          ))}
        </div>
      </div>
      <div className="flex-1 flex flex-col min-w-0">
        <div className="h-16 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 px-6 flex items-center justify-between">
          <div className="h-9 w-64 rounded-lg bg-slate-200 dark:bg-slate-800 animate-pulse" />
          <div className="flex items-center gap-3">
            <div className="h-8 w-8 rounded-full bg-slate-200 dark:bg-slate-800 animate-pulse" />
            <div className="h-8 w-28 rounded-lg bg-slate-200 dark:bg-slate-800 animate-pulse" />
          </div>
        </div>
        <div className="flex-1 p-6">
          <ModulePageSkeleton />
        </div>
      </div>
    </div>
  );
}

function AppShell({ children }: { children: ReactNode }) {
  const { user, company, unreadNotificationsCount, loading } = useAuth();
  const { resolvedTheme, toggleTheme } = useTheme();
  const location = useLocation();

  const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
  const [mobileDrawerOpen, setMobileDrawerOpen] = useState(false);
  const [commandOpen, setCommandOpen] = useState(false);
  const [launcherOpen, setLauncherOpen] = useState(false);

  const [pinnedIds, setPinnedIds] = useState<string[]>(() => {
    try {
      const raw = localStorage.getItem(PINNED_STORAGE_KEY);
      return raw ? JSON.parse(raw) : ['dashboard', 'employees', 'sales', 'purchase'];
    } catch {
      return ['dashboard', 'employees', 'sales', 'purchase'];
    }
  });

  const [recentIds, setRecentIds] = useState<string[]>(() => {
    try {
      const raw = localStorage.getItem(RECENT_STORAGE_KEY);
      return raw ? JSON.parse(raw) : [];
    } catch {
      return [];
    }
  });

  const activeItem =
    APP_NAV_ITEMS.find((i) => location.pathname === i.path) ||
    APP_NAV_ITEMS.find((i) => i.id === 'dashboard') ||
    APP_NAV_ITEMS[0];

  // Track recently accessed modules
  useEffect(() => {
    if (!activeItem) return;
    setRecentIds((prev) => {
      const next = [activeItem.id, ...prev.filter((id) => id !== activeItem.id)].slice(0, 5);
      localStorage.setItem(RECENT_STORAGE_KEY, JSON.stringify(next));
      return next;
    });
  }, [activeItem?.id]);

  // Global Cmd+K / Ctrl+K shortcut for Command Palette
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setCommandOpen((prev) => !prev);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);

  const handleTogglePin = (id: string) => {
    setPinnedIds((prev) => {
      const next = prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id];
      localStorage.setItem(PINNED_STORAGE_KEY, JSON.stringify(next));
      return next;
    });
  };

  if (loading) {
    return <AppShellSkeleton />;
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  return (
    <div className="h-screen flex bg-[#F8FAFC] dark:bg-[#0B1120] text-slate-800 dark:text-slate-100 overflow-hidden font-sans">
      <AppSidebar
        collapsed={sidebarCollapsed}
        onToggleCollapse={() => setSidebarCollapsed((c) => !c)}
        mobileOpen={mobileDrawerOpen}
        onCloseMobile={() => setMobileDrawerOpen(false)}
        onOpenLauncher={() => setLauncherOpen(true)}
        pinnedIds={pinnedIds}
        onTogglePin={handleTogglePin}
        recentIds={recentIds}
      />

      <main className="flex-1 flex flex-col relative overflow-hidden min-w-0">
        <header className="h-16 bg-white dark:bg-slate-900 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between px-4 sm:px-6 shrink-0 z-10 gap-3">
          <div className="flex items-center gap-2.5 min-w-0 flex-1 max-w-xl">
            <button
              type="button"
              onClick={() => setMobileDrawerOpen(true)}
              aria-label="Open navigation menu"
              className="lg:hidden p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-md transition-colors text-slate-600 dark:text-slate-300 cursor-pointer"
            >
              <Menu size={20} />
            </button>

            <button
              type="button"
              onClick={() => setLauncherOpen(true)}
              aria-label="Open Application Launcher"
              title="All Apps"
              className="p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg transition-colors text-slate-600 dark:text-slate-300 cursor-pointer shrink-0"
            >
              <LayoutGrid size={18} />
            </button>

            <button
              type="button"
              onClick={() => setCommandOpen(true)}
              aria-label="Open global search and command palette"
              className="flex items-center gap-2.5 px-3 py-1.5 bg-slate-50 dark:bg-slate-800/80 hover:bg-slate-100 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-500 dark:text-slate-400 transition-colors cursor-pointer flex-1 max-w-sm justify-between"
            >
              <span className="flex items-center gap-2 truncate">
                <Search size={14} className="shrink-0" />
                <span className="hidden sm:inline truncate">Search deals, employees, modules...</span>
              </span>
              <kbd className="hidden sm:inline-flex items-center gap-0.5 px-1.5 py-0.5 text-[10px] font-mono rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500">
                <Command size={10} />K
              </kbd>
            </button>
          </div>

          <div className="flex items-center gap-2 sm:gap-3 shrink-0">
            <button
              type="button"
              onClick={() => setLauncherOpen(true)}
              aria-label="Quick open app"
              title="Open app or quick action"
              className="w-8 h-8 rounded-full bg-[#FE4E00] hover:bg-[#D64000] text-white flex items-center justify-center shadow-xs transition-colors cursor-pointer"
            >
              <Plus size={16} />
            </button>

            <button
              type="button"
              onClick={() => setCommandOpen(true)}
              aria-label="Notifications"
              title="Notifications"
              className="relative p-2 rounded-lg text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
            >
              <Bell size={17} />
              {unreadNotificationsCount > 0 && (
                <span className="absolute top-1 right-1 w-2 h-2 rounded-full bg-rose-500" />
              )}
            </button>

            <button
              type="button"
              onClick={toggleTheme}
              aria-label={`Switch to ${resolvedTheme === 'dark' ? 'light' : 'dark'} theme`}
              className="p-2 rounded-lg text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
            >
              {resolvedTheme === 'dark' ? <Sun size={17} /> : <Moon size={17} />}
            </button>

            {user && (
              <div className="hidden sm:flex items-center gap-2.5 pl-3 border-l border-slate-200 dark:border-slate-800">
                <div className="w-8 h-8 rounded-full bg-[#0F172A] dark:bg-[#FE4E00] text-white text-xs font-bold flex items-center justify-center shrink-0">
                  {user.displayName.charAt(0).toUpperCase()}
                </div>
                <div className="leading-tight">
                  <p className="text-xs font-semibold text-slate-900 dark:text-white">{user.displayName}</p>
                  <p className="text-[11px] text-slate-500 dark:text-slate-400 capitalize">
                    {user.role}{company?.code ? ` · ${company.code}` : ''}
                  </p>
                </div>
              </div>
            )}
          </div>
        </header>

        <div className="flex-1 overflow-y-auto p-4 sm:p-6 bg-[#F8FAFC] dark:bg-[#0B1120]">
          <AnimatePresence mode="wait">
            <motion.div
              key={location.pathname}
              initial={{ opacity: 0, y: 10 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, y: -10 }}
              transition={{ duration: 0.2, ease: 'easeOut' }}
              className="max-w-7xl mx-auto"
            >
              {children}
            </motion.div>
          </AnimatePresence>

          <footer className="flex flex-col sm:flex-row items-center justify-between gap-2 border-t border-slate-200 dark:border-slate-800 pt-8 mt-12 pb-4">
            <div className="flex gap-4 items-center">
              <span className="text-[9px] font-bold text-slate-400 uppercase tracking-widest">XobiyaERP v1.0</span>
              <span className="w-1 h-1 bg-slate-200 dark:bg-slate-700 rounded-full" />
              <span className="text-[9px] font-bold text-slate-400 uppercase tracking-widest">Environment: Production</span>
            </div>
            <div className="text-[9px] text-slate-400 font-mono">
              Last Sync: {new Date().toISOString().split('T')[0]} | MySQL Cluster
            </div>
          </footer>
        </div>
      </main>

      <CommandPalette
        open={commandOpen}
        onClose={() => setCommandOpen(false)}
        recentIds={recentIds}
      />
      <AppLauncher
        open={launcherOpen}
        onClose={() => setLauncherOpen(false)}
        pinnedIds={pinnedIds}
        onTogglePin={handleTogglePin}
      />
    </div>
  );
}

function LoginRoute() {
  const { user, loading } = useAuth();
  if (loading) {
    return <AppShellSkeleton />;
  }
  if (user) {
    return <Navigate to="/dashboard" replace />;
  }
  return <LoginPage />;
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <MotionConfig reducedMotion="user">
          <ToastProvider>
            <AuthProvider>
              <BrowserRouter>
                <Routes>
                  <Route path="/" element={<LandingPage />} />
                  <Route path="/products" element={<ProductsOverviewPage />} />
                  <Route path="/products/:slug" element={<ModuleLandingPage />} />
                  <Route path="/solutions" element={<SolutionsPage />} />
                  <Route path="/industries" element={<IndustriesPage />} />
                  <Route path="/pricing" element={<PricingPage />} />
                  <Route path="/about" element={<AboutPage />} />
                  <Route path="/contact" element={<ContactPage />} />
                  <Route path="/resources" element={<ResourcesPage />} />
                  <Route path="/login" element={<LoginRoute />} />
                  <Route path="/dashboard" element={<AppShell><ModuleRoute><DashboardLazy /></ModuleRoute></AppShell>} />
                  <Route path="/crm" element={<AppShell><ModuleRoute><CrmLazy /></ModuleRoute></AppShell>} />
                  <Route path="/accounting" element={<AppShell><ModuleRoute><AccountingPageLazy /></ModuleRoute></AppShell>} />
                  <Route path="/ecosystem" element={<AppShell><ModuleRoute><EcosystemLazy /></ModuleRoute></AppShell>} />
                  <Route path="/workers" element={<AppShell><ModuleRoute><WorkersLazy /></ModuleRoute></AppShell>} />
                  <Route path="/positions" element={<AppShell><ModuleRoute><PositionsLazy /></ModuleRoute></AppShell>} />
                  <Route path="/absences" element={<AppShell><ModuleRoute><AbsencesLazy /></ModuleRoute></AppShell>} />
                  <Route path="/assignments" element={<AppShell><ModuleRoute><AssignmentsLazy /></ModuleRoute></AppShell>} />
                  <Route path="/requisitions" element={<AppShell><ModuleRoute><RequisitionsLazy /></ModuleRoute></AppShell>} />
                  <Route path="/procurement" element={<AppShell><ModuleRoute><ProcurementLazy /></ModuleRoute></AppShell>} />
                  <Route path="/sales" element={<AppShell><ModuleRoute><SalesLazy /></ModuleRoute></AppShell>} />
                  <Route path="/modules/:moduleId" element={<AppShell><ModuleRoute><ModuleWorkspaceLazy /></ModuleRoute></AppShell>} />
                  <Route path="*" element={<Navigate to="/" replace />} />
                </Routes>
              </BrowserRouter>
            </AuthProvider>
          </ToastProvider>
        </MotionConfig>
      </ThemeProvider>
    </QueryClientProvider>
  );
}
