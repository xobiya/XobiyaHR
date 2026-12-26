import { useEffect, useMemo, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { motion, AnimatePresence } from 'motion/react';
import {
  LogOut,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  Search,
  Star,
  Clock,
  X,
} from 'lucide-react';
import BrandLogo from '../BrandLogo';
import {
  APP_NAV_GROUPS,
  APP_NAV_ITEMS,
  isNavItemPermitted,
  type AppNavItem,
} from '../../data/erpCatalog';
import { useAuth } from '../../lib/AuthContext';
import { cn } from '../../lib/utils';

interface AppSidebarProps {
  collapsed: boolean;
  onToggleCollapse: () => void;
  mobileOpen: boolean;
  onCloseMobile: () => void;
  pinnedIds: string[];
  onTogglePin: (id: string) => void;
  recentIds: string[];
}

export default function AppSidebar({
  collapsed,
  onToggleCollapse,
  mobileOpen,
  onCloseMobile,
  pinnedIds,
  onTogglePin,
  recentIds,
}: AppSidebarProps) {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();

  const [filter, setFilter] = useState('');
  const [openGroups, setOpenGroups] = useState<Record<string, boolean>>(() =>
    APP_NAV_GROUPS.reduce<Record<string, boolean>>((acc, g) => {
      acc[g.id] = Boolean(g.defaultOpen);
      return acc;
    }, {})
  );

  const permittedItems = useMemo(
    () => APP_NAV_ITEMS.filter((item) => isNavItemPermitted(item, user?.role)),
    [user?.role]
  );

  // Automatically expand the group containing the active route
  useEffect(() => {
    const active = permittedItems.find((i) => location.pathname === i.path);
    if (active) {
      setOpenGroups((prev) => (prev[active.group] ? prev : { ...prev, [active.group]: true }));
    }
  }, [location.pathname, permittedItems]);

  const filteredItems = useMemo(() => {
    const q = filter.trim().toLowerCase();
    if (!q) return permittedItems;
    return permittedItems.filter(
      (item) =>
        item.label.toLowerCase().includes(q) ||
        item.description.toLowerCase().includes(q)
    );
  }, [filter, permittedItems]);

  const pinnedItems = useMemo(
    () =>
      pinnedIds
        .map((id) => permittedItems.find((i) => i.id === id))
        .filter((i): i is AppNavItem => Boolean(i)),
    [pinnedIds, permittedItems]
  );

  const recentItems = useMemo(
    () =>
      recentIds
        .filter((id) => !pinnedIds.includes(id))
        .slice(0, 3)
        .map((id) => permittedItems.find((i) => i.id === id))
        .filter((i): i is AppNavItem => Boolean(i)),
    [recentIds, pinnedIds, permittedItems]
  );

  const handleNavigate = (path: string) => {
    navigate(path);
    onCloseMobile();
  };

  const handleLogout = () => {
    logout();
    navigate('/');
  };

  const toggleGroup = (groupId: string) => {
    setOpenGroups((prev) => ({ ...prev, [groupId]: !prev[groupId] }));
  };

  const renderNavItem = (item: AppNavItem, isCollapsed: boolean) => {
    const active = location.pathname === item.path;
    const isPinned = pinnedIds.includes(item.id);

    return (
      <div key={item.id} className="relative group/item flex items-center">
        <button
          type="button"
          onClick={() => handleNavigate(item.path)}
          title={isCollapsed ? `${item.label} — ${item.description}` : undefined}
          aria-current={active ? 'page' : undefined}
          className={cn(
            'w-full flex items-center gap-3 px-3 min-h-[38px] py-1.5 text-[13px] transition-colors rounded-lg cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]',
            isCollapsed && 'justify-center px-0 min-h-[42px]',
            active
              ? 'bg-[#FE4E00] text-[#0F172A] font-semibold shadow-xs'
              : 'text-slate-300 hover:text-white hover:bg-slate-800/80 font-medium'
          )}
        >
          <item.icon size={17} className="shrink-0" />
          {!isCollapsed && (
            <span className="truncate flex-1 text-left pr-6">{item.label}</span>
          )}
        </button>

        {!isCollapsed && (
          <button
            type="button"
            onClick={(e) => {
              e.stopPropagation();
              onTogglePin(item.id);
            }}
            aria-label={isPinned ? `Unpin ${item.label}` : `Pin ${item.label}`}
            className={cn(
              'absolute right-1.5 p-1.5 rounded transition-opacity cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]',
              active
                ? 'opacity-100 text-[#0F172A]/80 hover:text-[#0F172A]'
                : isPinned
                  ? 'opacity-100 text-amber-400 hover:text-amber-300'
                  : 'opacity-0 group-hover/item:opacity-100 focus-visible:opacity-100 text-slate-400 hover:text-amber-400'
            )}
          >
            <Star size={12} fill={isPinned ? 'currentColor' : 'none'} />
          </button>
        )}

        {isCollapsed && (
          <div className="pointer-events-none opacity-0 group-hover/item:opacity-100 transition-opacity absolute left-full ml-3 px-2.5 py-1.5 rounded-md bg-slate-900 text-white text-xs font-medium whitespace-nowrap shadow-lg border border-slate-700 z-50">
            {item.label}
          </div>
        )}
      </div>
    );
  };

  const sidebarContent = (isCollapsed: boolean) => (
    <div className="h-full bg-[#0F172A] dark:bg-slate-950 text-slate-100 flex flex-col border-r border-slate-800 select-none">
      {/* Brand Header */}
      <div
        className={cn(
          'h-16 px-4 flex items-center justify-between border-b border-slate-800/80 shrink-0',
          isCollapsed && 'justify-center px-2'
        )}
      >
        <button
          type="button"
          onClick={() => handleNavigate('/dashboard')}
          className="flex items-center gap-2.5 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00] rounded-md p-1"
          title="xobiyaERP Dashboard"
        >
          <BrandLogo />
          {!isCollapsed && (
            <span className="font-bold tracking-tight text-base text-white">
              xobiyaERP
            </span>
          )}
        </button>

        {!isCollapsed && (
          <button
            type="button"
            onClick={onToggleCollapse}
            aria-label="Collapse sidebar"
            className="hidden lg:flex p-1.5 rounded-md text-slate-400 hover:text-white hover:bg-slate-800 transition-colors cursor-pointer"
          >
            <ChevronLeft size={16} />
          </button>
        )}

        <button
          type="button"
          onClick={onCloseMobile}
          aria-label="Close navigation drawer"
          className="lg:hidden p-2 rounded-md text-slate-400 hover:text-white hover:bg-slate-800 cursor-pointer"
        >
          <X size={18} />
        </button>
      </div>

      {isCollapsed && (
        <div className="hidden lg:flex justify-center py-2 border-b border-slate-800/60">
          <button
            type="button"
            onClick={onToggleCollapse}
            aria-label="Expand sidebar"
            className="p-2 rounded-md text-slate-400 hover:text-white hover:bg-slate-800 transition-colors cursor-pointer"
          >
            <ChevronRight size={16} />
          </button>
        </div>
      )}

      {/* Search Filter */}
      {!isCollapsed && (
        <div className="px-3 pt-3 pb-1">
          <div className="relative">
            <Search size={14} className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
            <input
              type="text"
              value={filter}
              onChange={(e) => setFilter(e.target.value)}
              placeholder="Search modules..."
              aria-label="Filter sidebar modules"
              className="w-full pl-8 pr-7 py-2 rounded-lg bg-slate-900 border border-slate-700/80 text-xs text-slate-100 placeholder:text-slate-400 focus:outline-none focus:border-[#FE4E00]"
            />
            {filter && (
              <button
                type="button"
                onClick={() => setFilter('')}
                aria-label="Clear module filter"
                className="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white cursor-pointer"
              >
                <X size={13} />
              </button>
            )}
          </div>
        </div>
      )}

      {/* Grouped Navigation */}
      <nav aria-label="ERP modules" className="flex-1 overflow-y-auto px-3 py-3 space-y-4">
        {!isCollapsed && !filter && pinnedItems.length > 0 && (
          <div>
            <div className="px-2 pb-1.5 flex items-center gap-1.5 text-[11px] font-semibold text-amber-400">
              <Star size={11} fill="currentColor" />
              <span>Pinned</span>
            </div>
            <div className="space-y-0.5">
              {pinnedItems.map((item) => renderNavItem(item, false))}
            </div>
          </div>
        )}

        {!isCollapsed && !filter && recentItems.length > 0 && (
          <div>
            <div className="px-2 pb-1.5 flex items-center gap-1.5 text-[11px] font-semibold text-slate-400">
              <Clock size={11} />
              <span>Recent</span>
            </div>
            <div className="space-y-0.5">
              {recentItems.map((item) => renderNavItem(item, false))}
            </div>
          </div>
        )}

        {APP_NAV_GROUPS.map((group) => {
          const groupItems = filteredItems.filter((i) => i.group === group.id);
          if (groupItems.length === 0) return null;
          const isOpen = filter ? true : Boolean(openGroups[group.id]);

          return (
            <div key={group.id}>
              {!isCollapsed && (
                <button
                  type="button"
                  aria-expanded={isOpen}
                  onClick={() => toggleGroup(group.id)}
                  className="w-full px-2 py-1.5 flex items-center justify-between text-[11px] font-semibold text-slate-400 hover:text-slate-200 cursor-pointer rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]"
                >
                  <span className="truncate">{group.label}</span>
                  <ChevronDown
                    size={13}
                    className={cn(
                      'shrink-0 transition-transform duration-150',
                      !isOpen && '-rotate-90'
                    )}
                  />
                </button>
              )}
              {(isOpen || isCollapsed) && (
                <div className="space-y-0.5 mt-0.5">
                  {groupItems.map((item) => renderNavItem(item, isCollapsed))}
                </div>
              )}
            </div>
          );
        })}

        {filteredItems.length === 0 && !isCollapsed && (
          <p className="px-2 py-6 text-center text-xs text-slate-400">
            No modules match &ldquo;{filter}&rdquo;
          </p>
        )}
      </nav>

      {/* User Footer */}
      <div className="mt-auto p-3 border-t border-slate-800 space-y-2 shrink-0">
        {user && (
          <div
            className={cn(
              'flex items-center gap-3 p-2 bg-slate-800/60 rounded-lg',
              isCollapsed && 'justify-center p-1.5'
            )}
          >
            <div className="w-8 h-8 bg-[#FE4E00] rounded-full flex items-center justify-center text-[#0F172A] text-xs font-bold shrink-0">
              {user.displayName.charAt(0).toUpperCase()}
            </div>
            {!isCollapsed && (
              <div className="flex-1 min-w-0">
                <p className="text-xs font-bold truncate text-white">{user.displayName}</p>
                <p className="text-[11px] text-slate-400 truncate capitalize">
                  {user.role}
                </p>
              </div>
            )}
          </div>
        )}

        <button
          type="button"
          onClick={handleLogout}
          title={isCollapsed ? 'Sign Out' : undefined}
          className={cn(
            'w-full flex items-center gap-3 px-3 min-h-[38px] text-[13px] text-slate-300 hover:text-red-400 hover:bg-slate-800/60 rounded-lg transition-colors cursor-pointer',
            isCollapsed && 'justify-center px-0'
          )}
        >
          <LogOut size={16} />
          {!isCollapsed && <span className="font-medium">Sign Out</span>}
        </button>
      </div>
    </div>
  );

  return (
    <>
      <motion.aside
        initial={false}
        animate={{ width: collapsed ? 72 : 268 }}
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
              initial={{ x: -280 }}
              animate={{ x: 0 }}
              exit={{ x: -280 }}
              transition={{ duration: 0.2, ease: 'easeOut' }}
              className="relative z-10 w-[268px] h-full"
            >
              {sidebarContent(false)}
            </motion.aside>
          </div>
        )}
      </AnimatePresence>
    </>
  );
}
