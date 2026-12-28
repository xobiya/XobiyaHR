import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Lock, Search, X } from 'lucide-react';
import {
  APP_NAV_ITEMS,
  isNavItemPermitted,
  type AppNavItem,
} from '../../data/erpCatalog';
import { useAuth } from '../../lib/AuthContext';
import { ModuleSvgIcon } from '../landing/ModuleSvgIcons';
import BrandLogo from '../BrandLogo';
import { cn } from '../../lib/utils';

interface AppLauncherProps {
  open: boolean;
  onClose: () => void;
  pinnedIds: string[];
  onTogglePin: (id: string) => void;
}

/**
 * Odoo-style full-screen App Switcher grid using custom flat-vector SVG icons.
 * Selecting an app opens only that app's contextual sidebar and workspace.
 */
export default function AppLauncher({ open, onClose }: AppLauncherProps) {
  const { user, company, getModuleStatus } = useAuth();
  const navigate = useNavigate();
  const [query, setQuery] = useState('');

  useEffect(() => {
    if (!open) return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [open, onClose]);

  const items = useMemo(() => {
    const q = query.trim().toLowerCase();
    return APP_NAV_ITEMS.filter((item) => {
      if (!q) return true;
      return (
        item.label.toLowerCase().includes(q) ||
        item.description.toLowerCase().includes(q)
      );
    });
  }, [query]);

  if (!open) return null;

  const launch = (item: AppNavItem, canLaunch: boolean) => {
    if (!canLaunch) return;
    navigate(item.path);
    onClose();
  };

  const iconIdFor = (item: AppNavItem) => {
    const map: Record<string, string> = {
      dashboard: 'financial-reports',
      expense: 'expenses',
      operations: 'projects',
      settings: 'assets',
      'front-desk': 'help-desk',
      shifts: 'attendance',
      biometric: 'attendance',
    };
    return map[item.id] ?? item.id;
  };

  return (
    <div
      className="fixed inset-0 z-50 flex flex-col bg-gradient-to-br from-[#F4F6FB] via-[#FFFFFF] to-[#EEF4FF] dark:from-[#07131F] dark:via-[#0B1928] dark:to-[#0F172A] overflow-y-auto"
      role="dialog"
      aria-modal="true"
      aria-label="XobiyaERP Applications"
    >
      {/* Top Bar */}
      <div className="sticky top-0 z-10 flex items-center justify-between gap-4 border-b border-slate-200/70 bg-white/80 px-4 py-3 backdrop-blur-md dark:border-slate-800/80 dark:bg-slate-950/70 sm:px-8">
        <div className="flex items-center gap-2.5">
          <BrandLogo />
          <div className="leading-tight">
            <p className="text-sm font-bold text-slate-900 dark:text-white">xobiyaERP</p>
            {company?.name && (
              <p className="text-[11px] text-slate-500 dark:text-slate-400">{company.name}</p>
            )}
          </div>
        </div>

        <div className="relative w-full max-w-md">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            autoFocus
            type="text"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Search apps..."
            aria-label="Search applications"
            className="w-full rounded-full border border-slate-200 bg-white py-2 pl-9 pr-4 text-sm text-slate-900 shadow-xs placeholder:text-slate-400 focus:border-[#FE4E00] focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white"
          />
        </div>

        <button
          type="button"
          onClick={onClose}
          aria-label="Close app launcher"
          className="flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 cursor-pointer"
        >
          <X className="h-4 w-4" />
        </button>
      </div>

      {/* Centered Odoo-Style App Icon Grid */}
      <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col items-center justify-center px-6 py-10 sm:py-14">
        <div className="grid w-full grid-cols-3 gap-x-4 gap-y-8 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6">
          {items.map((item) => {
            const permitted = isNavItemPermitted(item, user?.role);
            const activation = getModuleStatus(item.id);
            const canLaunch = permitted && activation !== 'disabled' && activation !== 'not_activated';

            return (
              <button
                key={item.id}
                type="button"
                onClick={() => launch(item, canLaunch)}
                disabled={!canLaunch}
                title={item.description}
                className={cn(
                  'group flex flex-col items-center gap-2.5 text-center transition-transform focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00] rounded-xl p-1',
                  canLaunch ? 'cursor-pointer hover:-translate-y-1' : 'cursor-not-allowed opacity-50'
                )}
              >
                <div className="relative flex h-[74px] w-[74px] sm:h-[82px] sm:w-[82px] items-center justify-center rounded-2xl border border-slate-200/80 bg-white shadow-[0_8px_24px_rgba(15,23,42,0.06)] transition-shadow group-hover:shadow-[0_14px_30px_rgba(15,23,42,0.12)] dark:border-slate-800 dark:bg-slate-900">
                  <ModuleSvgIcon id={iconIdFor(item)} />
                  {!permitted && (
                    <span className="absolute -right-1 -top-1 flex h-5 w-5 items-center justify-center rounded-full bg-slate-800 text-white shadow">
                      <Lock className="h-3 w-3" />
                    </span>
                  )}
                </div>
                <span className="text-xs sm:text-[13px] font-medium text-slate-800 dark:text-slate-100 leading-tight">
                  {item.label}
                </span>
              </button>
            );
          })}
        </div>

        {items.length === 0 && (
          <p className="py-12 text-sm text-slate-500">
            No applications match &ldquo;{query}&rdquo;.
          </p>
        )}
      </div>
    </div>
  );
}
