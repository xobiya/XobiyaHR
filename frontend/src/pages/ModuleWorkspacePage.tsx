import { Link, Navigate, useNavigate, useParams } from 'react-router-dom';
import { ArrowRight, ArrowLeft, ShieldAlert, Layers, ExternalLink } from 'lucide-react';
import { APP_NAV_ITEMS, APP_NAV_GROUPS, isNavItemPermitted } from '../data/erpCatalog';
import { useAuth } from '../lib/AuthContext';
import { cn } from '../lib/utils';

const RELATED_LIVE_ROUTES: Record<string, { label: string; path: string }[]> = {
  chat: [{ label: 'ERP Ecosystem', path: '/ecosystem' }, { label: 'Dashboard', path: '/dashboard' }],
  documents: [{ label: 'Employees', path: '/workers' }, { label: 'ERP Ecosystem', path: '/ecosystem' }],
  'front-desk': [{ label: 'Employees', path: '/workers' }, { label: 'Dashboard', path: '/dashboard' }],
  calendar: [{ label: 'Time Off', path: '/absences' }, { label: 'Attendance', path: '/assignments' }],
  shifts: [{ label: 'Attendance', path: '/assignments' }, { label: 'Time Off', path: '/absences' }],
  payroll: [{ label: 'Employees', path: '/workers' }, { label: 'Accounting', path: '/accounting' }],
  biometric: [{ label: 'Attendance', path: '/assignments' }, { label: 'Employees', path: '/workers' }],
  contacts: [{ label: 'CRM', path: '/crm' }, { label: 'Sales', path: '/sales' }],
  expense: [{ label: 'Purchase', path: '/procurement' }, { label: 'Accounting', path: '/accounting' }],
  products: [{ label: 'Sales', path: '/sales' }, { label: 'Purchase', path: '/procurement' }],
  manufacturing: [{ label: 'Purchase', path: '/procurement' }, { label: 'Operations', path: '/ecosystem' }],
  inventory: [{ label: 'Purchase', path: '/procurement' }, { label: 'Sales', path: '/sales' }],
  logistics: [{ label: 'Purchase', path: '/procurement' }, { label: 'Sales', path: '/sales' }],
  projects: [{ label: 'Attendance', path: '/assignments' }, { label: 'Employees', path: '/workers' }],
  assets: [{ label: 'Attendance', path: '/assignments' }, { label: 'Purchase', path: '/procurement' }],
  'help-desk': [{ label: 'Employees', path: '/workers' }, { label: 'Dashboard', path: '/dashboard' }],
  settings: [{ label: 'Dashboard', path: '/dashboard' }, { label: 'Operations', path: '/ecosystem' }],
};

export default function ModuleWorkspacePage() {
  const { moduleId } = useParams<{ moduleId: string }>();
  const { user } = useAuth();
  const navigate = useNavigate();

  const item = APP_NAV_ITEMS.find((i) => i.id === moduleId);
  if (!item) {
    return <Navigate to="/dashboard" replace />;
  }

  if (!isNavItemPermitted(item, user?.role)) {
    return (
      <div className="card-swiss max-w-xl mx-auto py-12 text-center space-y-4">
        <div className="w-12 h-12 rounded-full bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 flex items-center justify-center mx-auto">
          <ShieldAlert size={24} />
        </div>
        <h1 className="font-display text-xl font-bold text-slate-900 dark:text-white">
          Access restricted
        </h1>
        <p className="text-sm text-slate-600 dark:text-slate-400">
          Your current role (<span className="font-semibold capitalize">{user?.role || 'employee'}</span>) does not have permission to open <strong>{item.label}</strong>.
        </p>
        <button
          type="button"
          onClick={() => navigate('/dashboard')}
          className="btn-secondary inline-flex items-center gap-2"
        >
          <ArrowLeft size={15} />
          Back to Dashboard
        </button>
      </div>
    );
  }

  const groupLabel = APP_NAV_GROUPS.find((g) => g.id === item.group)?.label || 'Modules';
  const related = RELATED_LIVE_ROUTES[item.id] || [{ label: 'Dashboard', path: '/dashboard' }];
  const Icon = item.icon;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div className="flex items-start gap-4">
          <div className="w-12 h-12 rounded-xl bg-orange-50 dark:bg-orange-950/60 text-[#C23B00] dark:text-[#FF7438] flex items-center justify-center shrink-0">
            <Icon size={24} />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="font-display text-2xl sm:text-3xl font-extrabold tracking-[-0.025em] text-slate-900 dark:text-white">
                {item.label}
              </h1>
              <span
                className={cn(
                  'px-2.5 py-0.5 rounded-full text-xs font-semibold',
                  item.availability === 'connected'
                    ? 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300'
                    : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'
                )}
              >
                {item.availability === 'connected' ? 'Connected workflow' : 'Planned module'}
              </span>
            </div>
            <p className="text-sm text-slate-600 dark:text-slate-400 mt-1">
              {groupLabel} · {item.description}
            </p>
          </div>
        </div>

        <button
          type="button"
          onClick={() => navigate('/dashboard')}
          className="btn-secondary inline-flex items-center gap-2 self-start sm:self-auto"
        >
          <ArrowLeft size={15} />
          Dashboard
        </button>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div className="lg:col-span-8 card-swiss space-y-4">
          <div className="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white">
            <Layers size={16} className="text-[#C23B00] dark:text-[#FF7438]" />
            <span>Module status</span>
          </div>
          <p className="text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
            {item.availability === 'connected'
              ? `${item.label} is connected through xobiyaERP's shared database and existing module screens. Use the linked workspaces on the right to manage live records while the dedicated ${item.label.toLowerCase()} interface is completed.`
              : `${item.label} is part of the xobiyaERP navigation blueprint and is not yet enabled as a standalone workspace. No sample records are shown here.`}
          </p>
          <div className="pt-2 flex flex-wrap gap-3">
            {related.map((rel) => (
              <button
                key={rel.path}
                type="button"
                onClick={() => navigate(rel.path)}
                className="btn-primary inline-flex items-center gap-2"
              >
                <span>Open {rel.label}</span>
                <ArrowRight size={15} />
              </button>
            ))}
          </div>
        </div>

        <div className="lg:col-span-4 card-swiss flex flex-col justify-between gap-4">
          <div className="space-y-2">
            <h2 className="text-sm font-bold text-slate-900 dark:text-white">
              Module overview
            </h2>
            <p className="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
              Review the public product page to see how {item.label} connects with other departments across xobiyaERP.
            </p>
          </div>
          <Link
            to={`/products/${item.id === 'expense' ? 'expenses' : item.id === 'employees' ? 'employees' : item.id}`}
            className="btn-secondary inline-flex items-center justify-center gap-2"
          >
            <span>Product details</span>
            <ExternalLink size={14} />
          </Link>
        </div>
      </div>
    </div>
  );
}
