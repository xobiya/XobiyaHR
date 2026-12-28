import { useState } from 'react';
import { Navigate, useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ArrowRight, ExternalLink, Layers, Plus, ShieldAlert } from 'lucide-react';
import { APP_NAV_GROUPS, APP_NAV_ITEMS, isNavItemPermitted, isRoleAdmin } from '../data/erpCatalog';
import { useAuth } from '../lib/AuthContext';
import { useApi } from '../lib/api';
import { useToast } from '../components/ui/use-toast';
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/card';
import { Badge } from '../components/ui/badge';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { Table, TableBody, TableCell, TableHeader, TableRow } from '../components/ui/table';
import { ModulePageSkeleton } from '../components/loading/Skeleton';
import ErrorState from '../components/states/ErrorState';
import { cn, formatCurrency, formatDate } from '../lib/utils';

const RELATED_LIVE_ROUTES: Record<string, { label: string; path: string }[]> = {
  chat: [{ label: 'ERP Ecosystem', path: '/ecosystem' }, { label: 'Dashboard', path: '/dashboard' }],
  documents: [{ label: 'Employees', path: '/workers' }, { label: 'CRM Notes', path: '/crm?tab=communication' }],
  'front-desk': [{ label: 'Employees', path: '/workers' }, { label: 'Dashboard', path: '/dashboard' }],
  calendar: [{ label: 'Time Off', path: '/absences' }, { label: 'Attendance', path: '/assignments' }],
  shifts: [{ label: 'Attendance', path: '/assignments' }, { label: 'Time Off', path: '/absences' }],
  payroll: [{ label: 'Employees', path: '/workers' }, { label: 'Accounting', path: '/accounting' }],
  biometric: [{ label: 'Attendance', path: '/assignments' }, { label: 'Employees', path: '/workers' }],
  contacts: [{ label: 'CRM', path: '/crm' }, { label: 'Sales', path: '/sales' }],
  expense: [{ label: 'Purchase', path: '/procurement' }, { label: 'Accounting', path: '/accounting' }],
  products: [{ label: 'Inventory', path: '/modules/inventory' }, { label: 'Sales', path: '/sales' }],
  manufacturing: [{ label: 'Inventory', path: '/modules/inventory' }, { label: 'Purchase', path: '/procurement' }],
  inventory: [{ label: 'Products', path: '/modules/products' }, { label: 'Purchase', path: '/procurement' }],
  logistics: [{ label: 'Inventory', path: '/modules/inventory' }, { label: 'Sales', path: '/sales' }],
  projects: [{ label: 'Attendance', path: '/assignments' }, { label: 'Employees', path: '/workers' }],
  assets: [{ label: 'Attendance', path: '/assignments' }, { label: 'Purchase', path: '/procurement' }],
  'help-desk': [{ label: 'Employees', path: '/workers' }, { label: 'Dashboard', path: '/dashboard' }],
  settings: [{ label: 'Dashboard', path: '/dashboard' }, { label: 'Operations', path: '/ecosystem' }],
};

function asRows(payload: unknown): Record<string, any>[] {
  if (Array.isArray(payload)) return payload as Record<string, any>[];
  if (payload && typeof payload === 'object') {
    const obj = payload as Record<string, any>;
    if (Array.isArray(obj.data)) return obj.data;
    if (obj.data && Array.isArray(obj.data.data)) return obj.data.data;
  }
  return [];
}

function ContactsWorkspace() {
  const { api } = useApi();
  const { toast } = useToast();
  const qc = useQueryClient();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');

  const q = useQuery({
    queryKey: ['erp', 'module', 'contacts'],
    queryFn: ({ signal }) => api.get('/api/crm/contacts', { per_page: 50 }, { signal }),
  });

  const add = async () => {
    if (!name.trim()) return;
    try {
      await api.post('/api/crm/contacts', { name: name.trim(), email: email.trim() || null, phone: phone.trim() || null });
      setName('');
      setEmail('');
      setPhone('');
      await qc.invalidateQueries({ queryKey: ['erp', 'module', 'contacts'] });
      toast({ title: 'Contact added' });
    } catch (err) {
      toast({ title: 'Failed to add contact', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  if (q.isPending) return <ModulePageSkeleton />;
  if (q.isError) return <ErrorState message={q.error instanceof Error ? q.error.message : 'Unable to load contacts'} onRetry={() => q.refetch()} />;

  const rows = asRows(q.data);
  return (
    <Card>
      <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
        <CardTitle className="text-base">Contacts Directory ({rows.length})</CardTitle>
        <div className="flex flex-wrap gap-2">
          <Input placeholder="Full name *" value={name} onChange={(e) => setName(e.target.value)} className="h-9 w-40" />
          <Input placeholder="Email" value={email} onChange={(e) => setEmail(e.target.value)} className="h-9 w-44" />
          <Input placeholder="Phone" value={phone} onChange={(e) => setPhone(e.target.value)} className="h-9 w-36" />
          <Button size="sm" onClick={add}><Plus className="mr-1 h-4 w-4" /> Add</Button>
        </div>
      </CardHeader>
      <CardContent className="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Name</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Email</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Phone</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Account</th>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r) => (
              <TableRow key={r.id}>
                <TableCell className="font-medium">{r.name}</TableCell>
                <TableCell className="text-xs text-slate-500">{r.email || '—'}</TableCell>
                <TableCell className="text-xs text-slate-500">{r.phone || '—'}</TableCell>
                <TableCell className="text-xs">{r.parent?.name || 'Independent'}</TableCell>
              </TableRow>
            ))}
            {rows.length === 0 && (
              <TableRow><TableCell colSpan={4} className="py-10 text-center text-sm text-slate-500">No contacts found.</TableCell></TableRow>
            )}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
}

function ProductsWorkspace() {
  const { api } = useApi();
  const q = useQuery({
    queryKey: ['erp', 'module', 'products'],
    queryFn: ({ signal }) => api.get('/api/inventory/products', { per_page: 50 }, { signal }),
  });

  if (q.isPending) return <ModulePageSkeleton />;
  if (q.isError) return <ErrorState message={q.error instanceof Error ? q.error.message : 'Unable to load products'} onRetry={() => q.refetch()} />;

  const rows = asRows(q.data);
  return (
    <Card>
      <CardHeader><CardTitle className="text-base">Product Catalog ({rows.length})</CardTitle></CardHeader>
      <CardContent className="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">SKU</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Name</th>
              <th className="px-4 py-2 text-right text-xs font-medium text-slate-500">Sale Price</th>
              <th className="px-4 py-2 text-right text-xs font-medium text-slate-500">On Hand</th>
              <th className="px-4 py-2 text-right text-xs font-medium text-slate-500">Status</th>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r) => (
              <TableRow key={r.id}>
                <TableCell className="font-mono text-xs">{r.sku || '—'}</TableCell>
                <TableCell className="font-medium">{r.name}</TableCell>
                <TableCell className="text-right tabular-nums">{formatCurrency(Number(r.sale_price || 0))}</TableCell>
                <TableCell className="text-right tabular-nums">{r.stock_quantity ?? 0}</TableCell>
                <TableCell className="text-right"><Badge variant="outline">{r.is_active ? 'Active' : 'Inactive'}</Badge></TableCell>
              </TableRow>
            ))}
            {rows.length === 0 && (
              <TableRow><TableCell colSpan={5} className="py-10 text-center text-sm text-slate-500">No products recorded yet.</TableCell></TableRow>
            )}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
}

function InventoryWorkspace() {
  const { api } = useApi();
  const { toast } = useToast();
  const qc = useQueryClient();
  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [city, setCity] = useState('');

  const q = useQuery({
    queryKey: ['erp', 'module', 'warehouses'],
    queryFn: ({ signal }) => api.get('/api/warehouses', { per_page: 50 }, { signal }),
  });

  const add = async () => {
    if (!name.trim()) return;
    try {
      await api.post('/api/warehouses', { name: name.trim(), code: code.trim() || null, city: city.trim() || null, is_active: true });
      setName('');
      setCode('');
      setCity('');
      await qc.invalidateQueries({ queryKey: ['erp', 'module', 'warehouses'] });
      toast({ title: 'Warehouse created' });
    } catch (err) {
      toast({ title: 'Failed to create warehouse', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  if (q.isPending) return <ModulePageSkeleton />;
  if (q.isError) return <ErrorState message={q.error instanceof Error ? q.error.message : 'Unable to load warehouses'} onRetry={() => q.refetch()} />;

  const rows = asRows(q.data);
  return (
    <Card>
      <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
        <CardTitle className="text-base">Warehouses ({rows.length})</CardTitle>
        <div className="flex flex-wrap gap-2">
          <Input placeholder="Warehouse name *" value={name} onChange={(e) => setName(e.target.value)} className="h-9 w-44" />
          <Input placeholder="Code" value={code} onChange={(e) => setCode(e.target.value)} className="h-9 w-24" />
          <Input placeholder="City" value={city} onChange={(e) => setCity(e.target.value)} className="h-9 w-36" />
          <Button size="sm" onClick={add}><Plus className="mr-1 h-4 w-4" /> Add</Button>
        </div>
      </CardHeader>
      <CardContent className="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Code</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Name</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">City</th>
              <th className="px-4 py-2 text-right text-xs font-medium text-slate-500">Status</th>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r) => (
              <TableRow key={r.id}>
                <TableCell className="font-mono text-xs">{r.code || '—'}</TableCell>
                <TableCell className="font-medium">{r.name}</TableCell>
                <TableCell className="text-xs text-slate-500">{r.city || '—'}</TableCell>
                <TableCell className="text-right"><Badge variant="outline">{r.is_active ? 'Active' : 'Inactive'}</Badge></TableCell>
              </TableRow>
            ))}
            {rows.length === 0 && (
              <TableRow><TableCell colSpan={4} className="py-10 text-center text-sm text-slate-500">No warehouses configured yet.</TableCell></TableRow>
            )}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
}

function PayrollWorkspace() {
  const { api } = useApi();
  const periodsQuery = useQuery({
    queryKey: ['erp', 'module', 'payroll-periods'],
    queryFn: ({ signal }) => api.get('/api/hr/payroll-periods', {}, { signal }),
  });

  if (periodsQuery.isPending) return <ModulePageSkeleton />;
  if (periodsQuery.isError) return <ErrorState message={periodsQuery.error instanceof Error ? periodsQuery.error.message : 'Unable to load payroll periods'} onRetry={() => periodsQuery.refetch()} />;

  const rows = asRows(periodsQuery.data);
  return (
    <Card>
      <CardHeader><CardTitle className="text-base">Payroll Periods ({rows.length})</CardTitle></CardHeader>
      <CardContent className="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Period</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Start</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">End</th>
              <th className="px-4 py-2 text-right text-xs font-medium text-slate-500">Status</th>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r) => (
              <TableRow key={r.id}>
                <TableCell className="font-medium">{r.name || `Period #${r.id}`}</TableCell>
                <TableCell className="text-xs">{r.start_date ? formatDate(r.start_date) : '—'}</TableCell>
                <TableCell className="text-xs">{r.end_date ? formatDate(r.end_date) : '—'}</TableCell>
                <TableCell className="text-right"><Badge variant="outline" className="capitalize">{r.status || 'draft'}</Badge></TableCell>
              </TableRow>
            ))}
            {rows.length === 0 && (
              <TableRow><TableCell colSpan={4} className="py-10 text-center text-sm text-slate-500">No payroll periods created yet.</TableCell></TableRow>
            )}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
}

function ExpenseWorkspace() {
  const { api } = useApi();
  const q = useQuery({
    queryKey: ['erp', 'module', 'expenses'],
    queryFn: ({ signal }) => api.get('/api/hr/expenses', {}, { signal }),
  });

  if (q.isPending) return <ModulePageSkeleton />;
  if (q.isError) return <ErrorState message={q.error instanceof Error ? q.error.message : 'Unable to load expenses'} onRetry={() => q.refetch()} />;

  const rows = asRows(q.data);
  return (
    <Card>
      <CardHeader><CardTitle className="text-base">Expense Claims ({rows.length})</CardTitle></CardHeader>
      <CardContent className="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Title</th>
              <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Date</th>
              <th className="px-4 py-2 text-right text-xs font-medium text-slate-500">Amount</th>
              <th className="px-4 py-2 text-right text-xs font-medium text-slate-500">Status</th>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r) => (
              <TableRow key={r.id}>
                <TableCell className="font-medium">{r.title || r.description || `Expense #${r.id}`}</TableCell>
                <TableCell className="text-xs">{r.expense_date ? formatDate(r.expense_date) : '—'}</TableCell>
                <TableCell className="text-right tabular-nums">{formatCurrency(Number(r.amount || 0))}</TableCell>
                <TableCell className="text-right"><Badge variant="outline" className="capitalize">{r.status || 'submitted'}</Badge></TableCell>
              </TableRow>
            ))}
            {rows.length === 0 && (
              <TableRow><TableCell colSpan={4} className="py-10 text-center text-sm text-slate-500">No expense claims submitted yet.</TableCell></TableRow>
            )}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
}

function CalendarWorkspace() {
  const { api } = useApi();
  const q = useQuery({
    queryKey: ['erp', 'module', 'calendar'],
    queryFn: ({ signal }) => api.get('/api/hr/leave-calendar', {}, { signal }),
  });

  if (q.isPending) return <ModulePageSkeleton />;
  if (q.isError) return <ErrorState message={q.error instanceof Error ? q.error.message : 'Unable to load calendar'} onRetry={() => q.refetch()} />;

  const rows = asRows(q.data);
  return (
    <Card>
      <CardHeader><CardTitle className="text-base">Team Leave &amp; Availability Calendar ({rows.length})</CardTitle></CardHeader>
      <CardContent className="space-y-2">
        {rows.map((r, i) => (
          <div key={r.id ?? i} className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-800">
            <div>
              <p className="font-medium text-slate-900 dark:text-white">{r.employee_name || r.employee?.first_name || 'Team Member'}</p>
              <p className="text-xs text-slate-500">{r.start_date ? formatDate(r.start_date) : ''} — {r.end_date ? formatDate(r.end_date) : ''}</p>
            </div>
            <Badge variant="outline" className="capitalize">{r.status || 'approved'}</Badge>
          </div>
        ))}
        {rows.length === 0 && <p className="py-8 text-center text-sm text-slate-500">No scheduled leave events.</p>}
      </CardContent>
    </Card>
  );
}

function SettingsWorkspace() {
  const { api } = useApi();
  const { getModuleStatus, refreshWorkspace } = useAuth();
  const { toast } = useToast();

  const toggle = async (moduleId: string) => {
    const current = getModuleStatus(moduleId);
    const nextStatus = current === 'active' ? 'disabled' : 'active';
    try {
      await api.post('/api/workspace/modules/toggle', { module_id: moduleId, status: nextStatus });
      await refreshWorkspace();
      toast({ title: `${moduleId} set to ${nextStatus}` });
    } catch (err) {
      toast({ title: 'Update failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Organization Module Activation</CardTitle>
        <p className="text-xs text-slate-500">Activate or disable ERP modules for your organization. User role permissions are enforced separately.</p>
      </CardHeader>
      <CardContent className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {APP_NAV_ITEMS.filter((m) => m.id !== 'dashboard' && m.id !== 'settings').map((m) => {
          const status = getModuleStatus(m.id);
          const isActive = status === 'active';
          return (
            <div key={m.id} className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 p-3 dark:border-slate-800">
              <div className="min-w-0">
                <p className="truncate text-sm font-semibold text-slate-900 dark:text-white">{m.label}</p>
                <p className="truncate text-[11px] text-slate-500 capitalize">{status.replace('_', ' ')}</p>
              </div>
              <Button size="sm" variant={isActive ? 'outline' : 'primary'} onClick={() => toggle(m.id)}>
                {isActive ? 'Disable' : 'Activate'}
              </Button>
            </div>
          );
        })}
      </CardContent>
    </Card>
  );
}

export default function ModuleWorkspacePage() {
  const { moduleId } = useParams<{ moduleId: string }>();
  const { user } = useAuth();
  const navigate = useNavigate();

  const item = APP_NAV_ITEMS.find((i) => i.id === moduleId);
  if (!item) {
    return <Navigate to="/dashboard" replace />;
  }

  const permitted = isNavItemPermitted(item, user?.role) || isRoleAdmin(user?.role);
  if (!permitted) {
    return (
      <div className="card-swiss max-w-xl mx-auto py-12 text-center space-y-4">
        <div className="w-12 h-12 rounded-full bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 flex items-center justify-center mx-auto">
          <ShieldAlert size={24} />
        </div>
        <h1 className="font-display text-xl font-bold text-slate-900 dark:text-white">Access restricted</h1>
        <p className="text-sm text-slate-600 dark:text-slate-400">
          Your current role (<span className="font-semibold capitalize">{user?.role || 'employee'}</span>) does not have permission to open <strong>{item.label}</strong>.
        </p>
        <button type="button" onClick={() => navigate('/dashboard')} className="btn-secondary inline-flex items-center gap-2">
          <ArrowLeft size={15} /> Back to Dashboard
        </button>
      </div>
    );
  }

  const groupLabel = APP_NAV_GROUPS.find((g) => g.id === item.group)?.label || 'Modules';
  const related = RELATED_LIVE_ROUTES[item.id] || [{ label: 'Dashboard', path: '/dashboard' }];
  const Icon = item.icon;

  const renderLiveModule = () => {
    switch (item.id) {
      case 'contacts': return <ContactsWorkspace />;
      case 'products': return <ProductsWorkspace />;
      case 'inventory': return <InventoryWorkspace />;
      case 'payroll': return <PayrollWorkspace />;
      case 'expense': return <ExpenseWorkspace />;
      case 'calendar': return <CalendarWorkspace />;
      case 'settings': return <SettingsWorkspace />;
      default:
        return (
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div className="lg:col-span-8 card-swiss space-y-4">
              <div className="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white">
                <Layers size={16} className="text-[#FE4E00]" />
                <span>Connected workspace</span>
              </div>
              <p className="text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                {item.availability === 'connected'
                  ? `${item.label} is wired into xobiyaERP's shared database and related module screens. Use the linked live workspaces to operate on real records.`
                  : `${item.label} is registered in the xobiyaERP application catalog as a planned module.`}
              </p>
              <div className="pt-2 flex flex-wrap gap-3">
                {related.map((rel) => (
                  <button key={rel.path} type="button" onClick={() => navigate(rel.path)} className="btn-secondary inline-flex items-center gap-2 text-xs">
                    <span>Open {rel.label}</span>
                    <ArrowRight size={14} />
                  </button>
                ))}
              </div>
            </div>
            <div className="lg:col-span-4 card-swiss space-y-3">
              <h2 className="text-sm font-bold text-slate-900 dark:text-white">Related Live Modules</h2>
              {related.map((rel) => (
                <button
                  key={rel.path}
                  type="button"
                  onClick={() => navigate(rel.path)}
                  className="flex w-full items-center justify-between rounded-lg border border-slate-200 px-3 py-2.5 text-sm hover:border-[#FE4E00] dark:border-slate-800 cursor-pointer"
                >
                  <span>{rel.label}</span>
                  <ExternalLink size={14} className="text-slate-400" />
                </button>
              ))}
            </div>
          </div>
        );
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div className="flex items-start gap-4">
          <div className="w-12 h-12 rounded-xl bg-orange-50 dark:bg-orange-950/60 text-[#FE4E00] flex items-center justify-center shrink-0">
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
                  item.availability === 'planned'
                    ? 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'
                    : 'bg-orange-50 dark:bg-orange-950/60 text-[#C23B00] dark:text-[#FF7438]'
                )}
              >
                {item.availability === 'planned' ? 'Planned module' : 'Live & connected'}
              </span>
            </div>
            <p className="text-sm text-slate-600 dark:text-slate-400 mt-1">
              {groupLabel} · {item.description}
            </p>
          </div>
        </div>

        <button type="button" onClick={() => navigate('/dashboard')} className="btn-secondary inline-flex items-center gap-2 self-start sm:self-auto">
          <ArrowLeft size={15} /> Dashboard
        </button>
      </div>

      {renderLiveModule()}
    </div>
  );
}
