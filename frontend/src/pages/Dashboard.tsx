import { useCallback, useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  Users,
  Briefcase,
  CalendarClock,
  TrendingUp,
  ArrowUpRight,
  RefreshCw,
  Search,
  CheckCircle2,
  AlertCircle,
  Bell,
  ShoppingCart,
  BadgeDollarSign,
  Plus,
  FileText,
  Layers,
  BookOpen,
  Handshake,
} from 'lucide-react';
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
  Legend,
} from 'recharts';
import { api } from '../lib/api';
import { useAuth } from '../lib/AuthContext';
import {
  APP_NAV_GROUPS,
  APP_NAV_ITEMS,
  isNavItemPermitted,
  isRoleAdmin,
} from '../data/erpCatalog';
import { cn, formatCurrency, formatDate } from '../lib/utils';

type ReportingPeriod = 'month' | '30d' | 'quarter' | 'ytd';

const PERIOD_OPTIONS: { id: ReportingPeriod; label: string }[] = [
  { id: 'month', label: 'This month' },
  { id: '30d', label: 'Last 30 days' },
  { id: 'quarter', label: 'This quarter' },
  { id: 'ytd', label: 'Year to date' },
];

interface DashboardStats {
  totalWorkers: number;
  activeWorkers: number;
  vacantPositions: number;
  totalPositions: number;
  pendingAbsences: number;
  openRequisitions: number;
  totalAssignments: number;
  departmentDistribution: { name: string; count: number }[];
  recentPendingAbsences: {
    id: string;
    workerName: string;
    type: string;
    startDate: string;
    endDate: string;
  }[];
}

interface NotificationItem {
  id: number | string;
  title?: string;
  message?: string;
  type?: string;
  read?: boolean;
  is_read?: boolean;
  createdAt?: string;
  created_at?: string;
}

interface OrderRecord {
  id: number | string;
  orderNumber?: string;
  order_number?: string;
  invoiceNumber?: string;
  invoice_number?: string;
  poNumber?: string;
  po_number?: string;
  customerName?: string;
  customer_name?: string;
  supplierName?: string;
  supplier_name?: string;
  title?: string;
  totalAmount?: number;
  total_amount?: number;
  total?: number;
  amount?: number;
  status?: string;
  createdAt?: string;
  created_at?: string;
  orderDate?: string;
  order_date?: string;
}

function getPeriodStart(period: ReportingPeriod): Date {
  const now = new Date();
  if (period === 'month') {
    return new Date(now.getFullYear(), now.getMonth(), 1);
  }
  if (period === '30d') {
    const d = new Date(now);
    d.setDate(d.getDate() - 30);
    return d;
  }
  if (period === 'quarter') {
    const qStart = Math.floor(now.getMonth() / 3) * 3;
    return new Date(now.getFullYear(), qStart, 1);
  }
  return new Date(now.getFullYear(), 0, 1);
}

function parseAmount(rec: OrderRecord): number {
  const val = rec.totalAmount ?? rec.total_amount ?? rec.total ?? rec.amount ?? 0;
  const num = Number(val);
  return Number.isFinite(num) ? num : 0;
}

function parseDateValue(rec: OrderRecord): Date | null {
  const raw = rec.orderDate || rec.order_date || rec.createdAt || rec.created_at;
  if (!raw) return null;
  const d = new Date(raw);
  return Number.isNaN(d.getTime()) ? null : d;
}

function asArray<T>(val: unknown): T[] {
  if (Array.isArray(val)) return val as T[];
  if (val && typeof val === 'object' && 'data' in val && Array.isArray((val as { data: unknown }).data)) {
    return (val as { data: T[] }).data;
  }
  return [];
}

function statusBadgeClass(status?: string): string {
  const s = (status || '').toLowerCase();
  if (s === 'paid' || s === 'approved' || s === 'fulfilled' || s === 'received' || s === 'completed') {
    return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300';
  }
  if (s === 'pending' || s === 'submitted' || s === 'draft' || s === 'in_progress') {
    return 'bg-amber-50 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300';
  }
  if (s === 'cancelled' || s === 'rejected' || s === 'overdue') {
    return 'bg-red-50 text-red-700 dark:bg-red-950/70 dark:text-red-300';
  }
  return 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300';
}

export default function Dashboard() {
  const { user } = useAuth();
  const navigate = useNavigate();

  const [period, setPeriod] = useState<ReportingPeriod>('ytd');
  const [stats, setStats] = useState<DashboardStats | null>(null);
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);
  const [invoices, setInvoices] = useState<OrderRecord[]>([]);
  const [salesOrders, setSalesOrders] = useState<OrderRecord[]>([]);
  const [purchaseOrders, setPurchaseOrders] = useState<OrderRecord[]>([]);
  const [purchaseRequests, setPurchaseRequests] = useState<OrderRecord[]>([]);

  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [menuQuery, setMenuQuery] = useState('');

  const userRole = user?.role?.toLowerCase() || 'employee';
  const admin = isRoleAdmin(userRole);
  const canViewSales = admin || userRole === 'manager' || userRole === 'sales' || userRole === 'accountant';
  const canViewProcurement = admin || userRole === 'manager' || userRole === 'accountant';

  const loadData = useCallback(
    async (isRefresh = false) => {
      if (isRefresh) setRefreshing(true);
      else setLoading(true);
      setError(null);

      try {
        const statsRes = await api.getDashboardStats();
        setStats(statsRes);

        const settled = await Promise.allSettled([
          api.getNotifications(),
          canViewSales ? api.getInvoices() : Promise.resolve([]),
          canViewSales ? api.getSalesOrders() : Promise.resolve([]),
          canViewProcurement ? api.getPurchaseOrders() : Promise.resolve([]),
          canViewProcurement ? api.getPurchaseRequests() : Promise.resolve([]),
        ]);

        if (settled[0].status === 'fulfilled') setNotifications(asArray<NotificationItem>(settled[0].value));
        if (settled[1].status === 'fulfilled') setInvoices(asArray<OrderRecord>(settled[1].value));
        if (settled[2].status === 'fulfilled') setSalesOrders(asArray<OrderRecord>(settled[2].value));
        if (settled[3].status === 'fulfilled') setPurchaseOrders(asArray<OrderRecord>(settled[3].value));
        if (settled[4].status === 'fulfilled') setPurchaseRequests(asArray<OrderRecord>(settled[4].value));
      } catch (err) {
        setError(err instanceof Error ? err.message : 'Failed to load dashboard data');
      } finally {
        setLoading(false);
        setRefreshing(false);
      }
    },
    [canViewSales, canViewProcurement]
  );

  useEffect(() => {
    loadData();
  }, [loadData]);

  const handleMarkRead = async (id: number | string) => {
    try {
      await api.markNotificationRead(id);
      setNotifications((prev) =>
        prev.map((n) => (n.id === id ? { ...n, read: true, is_read: true } : n))
      );
    } catch {
      // keep UI quiet if endpoint is unavailable
    }
  };

  const periodStart = useMemo(() => getPeriodStart(period), [period]);

  const filteredSalesOrders = useMemo(
    () =>
      salesOrders.filter((rec) => {
        const d = parseDateValue(rec);
        return !d || d >= periodStart;
      }),
    [salesOrders, periodStart]
  );

  const filteredInvoices = useMemo(
    () =>
      invoices.filter((rec) => {
        const d = parseDateValue(rec);
        return !d || d >= periodStart;
      }),
    [invoices, periodStart]
  );

  const filteredPurchaseOrders = useMemo(
    () =>
      purchaseOrders.filter((rec) => {
        const d = parseDateValue(rec);
        return !d || d >= periodStart;
      }),
    [purchaseOrders, periodStart]
  );

  const totalRevenue = useMemo(
    () =>
      filteredInvoices.length > 0
        ? filteredInvoices.reduce((sum, r) => sum + parseAmount(r), 0)
        : filteredSalesOrders.reduce((sum, r) => sum + parseAmount(r), 0),
    [filteredInvoices, filteredSalesOrders]
  );

  const totalExpenses = useMemo(
    () => filteredPurchaseOrders.reduce((sum, r) => sum + parseAmount(r), 0),
    [filteredPurchaseOrders]
  );

  // Build monthly Sales vs Purchase comparison chart from real records
  const cashflowSeries = useMemo(() => {
    const map = new Map<string, { label: string; revenue: number; expense: number }>();
    const add = (rec: OrderRecord, field: 'revenue' | 'expense') => {
      const d = parseDateValue(rec);
      const key = d
        ? `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
        : 'Current';
      const label = d
        ? d.toLocaleDateString('en-US', { month: 'short', year: '2-digit' })
        : 'Current';
      const entry = map.get(key) || { label, revenue: 0, expense: 0 };
      entry[field] += parseAmount(rec);
      map.set(key, entry);
    };

    const revSource = filteredInvoices.length > 0 ? filteredInvoices : filteredSalesOrders;
    revSource.forEach((r) => add(r, 'revenue'));
    filteredPurchaseOrders.forEach((r) => add(r, 'expense'));

    return Array.from(map.entries())
      .sort(([a], [b]) => a.localeCompare(b))
      .map(([, v]) => ({
        month: v.label,
        Revenue: Math.round(v.revenue),
        Expense: Math.round(v.expense),
      }));
  }, [filteredInvoices, filteredSalesOrders, filteredPurchaseOrders]);

  // Unified recent transactions from real Sales / Invoices / POs
  const recentTransactions = useMemo(() => {
    const rows: {
      id: string;
      reference: string;
      party: string;
      kind: 'Sale' | 'Invoice' | 'Purchase';
      amount: number;
      status: string;
      date: string;
      sortTime: number;
      path: string;
    }[] = [];

    invoices.slice(0, 6).forEach((inv) => {
      const d = parseDateValue(inv);
      rows.push({
        id: `inv-${inv.id}`,
        reference: inv.invoiceNumber || inv.invoice_number || `INV-${inv.id}`,
        party: inv.customerName || inv.customer_name || 'Customer',
        kind: 'Invoice',
        amount: parseAmount(inv),
        status: inv.status || 'issued',
        date: d ? formatDate(d) : '—',
        sortTime: d ? d.getTime() : 0,
        path: '/sales',
      });
    });

    salesOrders.slice(0, 6).forEach((so) => {
      const d = parseDateValue(so);
      rows.push({
        id: `so-${so.id}`,
        reference: so.orderNumber || so.order_number || `SO-${so.id}`,
        party: so.customerName || so.customer_name || 'Customer',
        kind: 'Sale',
        amount: parseAmount(so),
        status: so.status || 'draft',
        date: d ? formatDate(d) : '—',
        sortTime: d ? d.getTime() : 0,
        path: '/sales',
      });
    });

    purchaseOrders.slice(0, 6).forEach((po) => {
      const d = parseDateValue(po);
      rows.push({
        id: `po-${po.id}`,
        reference: po.poNumber || po.po_number || `PO-${po.id}`,
        party: po.supplierName || po.supplier_name || 'Supplier',
        kind: 'Purchase',
        amount: parseAmount(po),
        status: po.status || 'draft',
        date: d ? formatDate(d) : '—',
        sortTime: d ? d.getTime() : 0,
        path: '/procurement',
      });
    });

    return rows.sort((a, b) => b.sortTime - a.sortTime).slice(0, 7);
  }, [invoices, salesOrders, purchaseOrders]);

  const pendingPurchaseRequests = useMemo(
    () =>
      purchaseRequests.filter((r) => {
        const s = (r.status || '').toLowerCase();
        return s === 'submitted' || s === 'pending' || s === 'draft';
      }),
    [purchaseRequests]
  );

  const permittedModules = useMemo(() => {
    const q = menuQuery.trim().toLowerCase();
    return APP_NAV_ITEMS.filter((item) => {
      if (!isNavItemPermitted(item, userRole)) return false;
      if (!q) return true;
      return (
        item.label.toLowerCase().includes(q) ||
        item.description.toLowerCase().includes(q)
      );
    });
  }, [userRole, menuQuery]);

  const quickActions = useMemo(() => {
    const all = [
      { label: 'Add employee', path: '/workers', icon: Plus, show: true },
      { label: 'Review time off', path: '/absences', icon: CalendarClock, show: true },
      { label: 'Open requisitions', path: '/requisitions', icon: FileText, show: true },
      { label: 'New purchase order', path: '/procurement', icon: ShoppingCart, show: canViewProcurement },
      { label: 'Open CRM', path: '/crm', icon: Handshake, show: admin || userRole === 'manager' || userRole === 'sales' },
      { label: 'Open accounting', path: '/accounting', icon: BookOpen, show: canViewProcurement },
      { label: 'ERP ecosystem', path: '/ecosystem', icon: Layers, show: true },
    ];
    return all.filter((a) => a.show);
  }, [admin, userRole, canViewProcurement]);

  if (loading) {
    return (
      <div className="space-y-6 animate-pulse" aria-busy="true" aria-label="Loading dashboard">
        <div className="h-12 w-72 bg-slate-200 dark:bg-slate-800 rounded-lg" />
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {[1, 2, 3, 4].map((i) => (
            <div key={i} className="h-28 bg-slate-200 dark:bg-slate-800 rounded-xl" />
          ))}
        </div>
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <div className="lg:col-span-8 h-80 bg-slate-200 dark:bg-slate-800 rounded-xl" />
          <div className="lg:col-span-4 h-80 bg-slate-200 dark:bg-slate-800 rounded-xl" />
        </div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="card-swiss text-center py-14 space-y-4">
        <div className="w-12 h-12 rounded-full bg-red-50 dark:bg-red-950/60 text-red-600 dark:text-red-400 flex items-center justify-center mx-auto">
          <AlertCircle size={24} />
        </div>
        <div>
          <h1 className="text-xl font-bold text-slate-900 dark:text-white">
            Unable to load dashboard
          </h1>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{error}</p>
        </div>
        <button
          type="button"
          onClick={() => loadData()}
          className="btn-primary inline-flex items-center gap-2"
        >
          <RefreshCw size={15} />
          Retry dashboard
        </button>
      </div>
    );
  }

  const kpis = [
    {
      label: 'Active employees',
      value: `${stats?.activeWorkers ?? 0}`,
      detail: `${stats?.totalWorkers ?? 0} total`,
      icon: Users,
      path: '/workers',
      tint: 'text-[#C23B00] dark:text-[#FF7438] bg-orange-50 dark:bg-orange-950/60',
    },
    {
      label: 'Open positions',
      value: `${stats?.vacantPositions ?? 0}`,
      detail: `${stats?.totalPositions ?? 0} total seats`,
      icon: Briefcase,
      path: '/positions',
      tint: 'text-emerald-700 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/60',
    },
    {
      label: 'Pending approvals',
      value: `${(stats?.pendingAbsences ?? 0) + pendingPurchaseRequests.length}`,
      detail: `${stats?.pendingAbsences ?? 0} leave · ${pendingPurchaseRequests.length} purchase`,
      icon: CalendarClock,
      path: '/absences',
      tint: 'text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/60',
    },
    ...(canViewSales
      ? [
          {
            label: 'Revenue recorded',
            value: formatCurrency(totalRevenue),
            detail: `${filteredInvoices.length || filteredSalesOrders.length} records`,
            icon: BadgeDollarSign,
            path: '/sales',
            tint: 'text-sky-700 dark:text-sky-400 bg-sky-50 dark:bg-sky-950/60',
          },
        ]
      : [
          {
            label: 'Open requisitions',
            value: `${stats?.openRequisitions ?? 0}`,
            detail: `${stats?.totalAssignments ?? 0} assignments`,
            icon: TrendingUp,
            path: '/requisitions',
            tint: 'text-sky-700 dark:text-sky-400 bg-sky-50 dark:bg-sky-950/60',
          },
        ]),
    ...(canViewProcurement
      ? [
          {
            label: 'Purchase commitments',
            value: formatCurrency(totalExpenses),
            detail: `${filteredPurchaseOrders.length} orders`,
            icon: ShoppingCart,
            path: '/procurement',
            tint: 'text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-800',
          },
        ]
      : []),
  ];

  const departments = stats?.departmentDistribution ?? [];
  const pendingAbsences = stats?.recentPendingAbsences ?? [];
  const unreadCount = notifications.filter((n) => !n.read && !n.is_read).length;
  const todayLabel = new Date().toLocaleDateString('en-US', {
    weekday: 'long',
    month: 'long',
    day: 'numeric',
    year: 'numeric',
  });

  return (
    <div className="space-y-6">
      {/* Welcome & Reporting Period Bar */}
      <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
        <div>
          <p className="text-xs font-medium text-slate-500 dark:text-slate-400">{todayLabel}</p>
          <h1 className="font-display text-2xl sm:text-3xl font-extrabold tracking-[-0.025em] text-slate-900 dark:text-white mt-0.5">
            Welcome back, {user?.displayName || 'User'}
          </h1>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <div
            role="tablist"
            aria-label="Reporting period"
            className="inline-flex items-center p-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800"
          >
            {PERIOD_OPTIONS.map((opt) => (
              <button
                key={opt.id}
                type="button"
                role="tab"
                aria-selected={period === opt.id}
                onClick={() => setPeriod(opt.id)}
                className={cn(
                  'px-3 py-1.5 rounded-md text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap',
                  period === opt.id
                    ? 'bg-[#0F172A] dark:bg-[#FE4E00] text-white dark:text-[#0F172A]'
                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                )}
              >
                {opt.label}
              </button>
            ))}
          </div>

          <button
            type="button"
            onClick={() => loadData(true)}
            disabled={refreshing}
            className="btn-secondary inline-flex items-center gap-1.5"
          >
            <RefreshCw size={14} className={cn(refreshing && 'animate-spin')} />
            <span>{refreshing ? 'Refreshing' : 'Refresh'}</span>
          </button>
        </div>
      </div>

      {/* Quick Action Shortcuts */}
      <div className="flex flex-wrap items-center gap-2">
        {quickActions.map((action) => (
          <button
            key={action.label}
            type="button"
            onClick={() => navigate(action.path)}
            className="inline-flex items-center gap-2 px-3.5 py-2 min-h-[40px] rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 hover:border-[#FE4E00]/60 text-xs font-semibold text-slate-800 dark:text-slate-200 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]"
          >
            <action.icon size={14} className="text-[#C23B00] dark:text-[#FF7438]" />
            <span>{action.label}</span>
          </button>
        ))}
      </div>

      {/* KPI Strip */}
      <div
        className={cn(
          'grid grid-cols-1 sm:grid-cols-2 gap-4',
          kpis.length >= 5 ? 'xl:grid-cols-5' : 'lg:grid-cols-4'
        )}
      >
        {kpis.map((kpi) => (
          <button
            key={kpi.label}
            type="button"
            onClick={() => navigate(kpi.path)}
            className="group text-left p-5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 hover:border-[#FE4E00]/60 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]"
          >
            <div className="flex items-center justify-between gap-2">
              <span className="text-xs font-medium text-slate-500 dark:text-slate-400">
                {kpi.label}
              </span>
              <span className={cn('w-8 h-8 rounded-lg flex items-center justify-center shrink-0', kpi.tint)}>
                <kpi.icon size={16} />
              </span>
            </div>
            <p className="mt-3 text-2xl font-bold tabular-nums text-slate-900 dark:text-white tracking-tight">
              {kpi.value}
            </p>
            <div className="mt-1 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
              <span className="truncate">{kpi.detail}</span>
              <ArrowUpRight
                size={13}
                className="shrink-0 opacity-0 group-hover:opacity-100 text-[#C23B00] dark:text-[#FF7438] transition-opacity"
              />
            </div>
          </button>
        ))}
      </div>

      {/* Primary Analytics + Pending Tasks & Approvals */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {/* Revenue vs Expense & Sales/Purchase Analytics */}
        <div className="lg:col-span-8 card-swiss space-y-5">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 className="font-display text-base font-bold text-slate-900 dark:text-white">
                {canViewSales || canViewProcurement
                  ? 'Revenue & purchase overview'
                  : 'Headcount by department'}
              </h2>
              <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                {canViewSales || canViewProcurement
                  ? 'Grouped from live sales, invoice, and purchase order records for the selected period.'
                  : 'Active employee distribution across departments.'}
              </p>
            </div>
            {(canViewSales || canViewProcurement) && (
              <div className="flex items-center gap-4 text-xs tabular-nums">
                {canViewSales && (
                  <div>
                    <span className="text-slate-500 dark:text-slate-400">Revenue </span>
                    <span className="font-bold text-slate-900 dark:text-white">
                      {formatCurrency(totalRevenue)}
                    </span>
                  </div>
                )}
                {canViewProcurement && (
                  <div>
                    <span className="text-slate-500 dark:text-slate-400">Purchases </span>
                    <span className="font-bold text-slate-900 dark:text-white">
                      {formatCurrency(totalExpenses)}
                    </span>
                  </div>
                )}
              </div>
            )}
          </div>

          {canViewSales || canViewProcurement ? (
            cashflowSeries.length === 0 ? (
              <div className="h-64 rounded-lg border border-dashed border-slate-200 dark:border-slate-800 flex flex-col items-center justify-center text-center px-6">
                <p className="text-sm font-semibold text-slate-700 dark:text-slate-300">
                  No sales or purchase transactions in this period
                </p>
                <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                  Create a sales order or purchase order to populate this chart.
                </p>
              </div>
            ) : (
              <div className="h-72 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart data={cashflowSeries} margin={{ top: 8, right: 8, left: 0, bottom: 0 }}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" vertical={false} />
                    <XAxis dataKey="month" tick={{ fontSize: 11, fill: '#64748B' }} axisLine={false} tickLine={false} />
                    <YAxis tick={{ fontSize: 11, fill: '#64748B' }} axisLine={false} tickLine={false} />
                    <Tooltip
                      formatter={(value) => formatCurrency(Number(value))}
                      contentStyle={{ borderRadius: '8px', border: '1px solid #E2E8F0', fontSize: '12px' }}
                    />
                    <Legend wrapperStyle={{ fontSize: '12px' }} />
                    {canViewSales && <Bar dataKey="Revenue" fill="#0F172A" radius={[4, 4, 0, 0]} />}
                    {canViewProcurement && <Bar dataKey="Expense" fill="#FE4E00" radius={[4, 4, 0, 0]} />}
                  </BarChart>
                </ResponsiveContainer>
              </div>
            )
          ) : departments.length === 0 ? (
            <div className="h-64 flex items-center justify-center text-sm text-slate-400">
              No department distribution data yet.
            </div>
          ) : (
            <div className="h-72 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={departments} margin={{ top: 8, right: 8, left: -16, bottom: 0 }}>
                  <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" vertical={false} />
                  <XAxis dataKey="name" tick={{ fontSize: 11, fill: '#64748B' }} axisLine={false} tickLine={false} />
                  <YAxis allowDecimals={false} tick={{ fontSize: 11, fill: '#64748B' }} axisLine={false} tickLine={false} />
                  <Tooltip contentStyle={{ borderRadius: '8px', border: '1px solid #E2E8F0', fontSize: '12px' }} />
                  <Bar dataKey="count" fill="#FE4E00" radius={[4, 4, 0, 0]} />
                </BarChart>
              </ResponsiveContainer>
            </div>
          )}
        </div>

        {/* Pending Tasks & Approvals */}
        <div className="lg:col-span-4 card-swiss flex flex-col">
          <div className="flex items-center justify-between gap-2 mb-4">
            <h2 className="font-display text-base font-bold text-slate-900 dark:text-white">
              Pending approvals
            </h2>
            <span className="px-2 py-0.5 rounded-full text-xs font-bold tabular-nums bg-amber-50 dark:bg-amber-950/70 text-amber-800 dark:text-amber-300">
              {pendingAbsences.length + pendingPurchaseRequests.length}
            </span>
          </div>

          {pendingAbsences.length === 0 && pendingPurchaseRequests.length === 0 ? (
            <div className="flex-1 flex flex-col items-center justify-center py-10 text-center gap-2">
              <CheckCircle2 size={24} className="text-emerald-600 dark:text-emerald-400" />
              <p className="text-sm font-semibold text-slate-800 dark:text-slate-200">All caught up</p>
              <p className="text-xs text-slate-500 dark:text-slate-400">No leave or purchase requests waiting.</p>
            </div>
          ) : (
            <div className="divide-y divide-slate-100 dark:divide-slate-800">
              {pendingAbsences.slice(0, 4).map((abs) => (
                <button
                  key={`abs-${abs.id}`}
                  type="button"
                  onClick={() => navigate('/absences')}
                  className="w-full py-3 flex items-center justify-between gap-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 rounded px-1 -mx-1 transition-colors cursor-pointer"
                >
                  <div className="min-w-0">
                    <p className="text-sm font-semibold text-slate-900 dark:text-white truncate">
                      {abs.workerName}
                    </p>
                    <p className="text-xs text-slate-500 dark:text-slate-400 truncate">
                      {abs.type} · {formatDate(abs.startDate)}
                    </p>
                  </div>
                  <span className="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300 shrink-0">
                    Leave
                  </span>
                </button>
              ))}
              {pendingPurchaseRequests.slice(0, 3).map((pr) => (
                <button
                  key={`pr-${pr.id}`}
                  type="button"
                  onClick={() => navigate('/procurement')}
                  className="w-full py-3 flex items-center justify-between gap-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 rounded px-1 -mx-1 transition-colors cursor-pointer"
                >
                  <div className="min-w-0">
                    <p className="text-sm font-semibold text-slate-900 dark:text-white truncate">
                      {pr.title || pr.poNumber || `PR-${pr.id}`}
                    </p>
                    <p className="text-xs text-slate-500 dark:text-slate-400 truncate tabular-nums">
                      {parseAmount(pr) > 0 ? formatCurrency(parseAmount(pr)) : 'Purchase request'}
                    </p>
                  </div>
                  <span className="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-orange-50 text-[#B83800] dark:bg-orange-950/70 dark:text-[#FF8A57] shrink-0">
                    Purchase
                  </span>
                </button>
              ))}
            </div>
          )}
        </div>
      </div>

      {/* Recent Transactions + Notifications & Activity */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div className="lg:col-span-8 card-swiss p-0 overflow-hidden">
          <div className="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
            <div>
              <h2 className="font-display text-base font-bold text-slate-900 dark:text-white">
                Recent transactions
              </h2>
              <p className="text-xs text-slate-500 dark:text-slate-400">
                Latest invoices, sales orders, and purchase orders
              </p>
            </div>
            {canViewSales && (
              <button
                type="button"
                onClick={() => navigate('/sales')}
                className="text-xs font-semibold text-[#C23B00] dark:text-[#FF7438] hover:underline cursor-pointer"
              >
                View sales
              </button>
            )}
          </div>

          {recentTransactions.length === 0 ? (
            <div className="px-6 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
              {canViewSales || canViewProcurement
                ? 'No recent transactions recorded yet.'
                : 'Transaction history is restricted to sales, finance, and management roles.'}
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="table-swiss">
                <thead>
                  <tr>
                    <th>Reference</th>
                    <th>Party</th>
                    <th>Type</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th className="text-right">Amount</th>
                  </tr>
                </thead>
                <tbody>
                  {recentTransactions.map((tx) => (
                    <tr
                      key={tx.id}
                      onClick={() => navigate(tx.path)}
                      className="cursor-pointer"
                    >
                      <td className="font-semibold text-slate-900 dark:text-white whitespace-nowrap">
                        {tx.reference}
                      </td>
                      <td className="truncate max-w-[180px]">{tx.party}</td>
                      <td>{tx.kind}</td>
                      <td className="whitespace-nowrap">{tx.date}</td>
                      <td>
                        <span
                          className={cn(
                            'inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize',
                            statusBadgeClass(tx.status)
                          )}
                        >
                          {tx.status.replace(/_/g, ' ')}
                        </span>
                      </td>
                      <td className="text-right font-semibold text-slate-900 dark:text-white tabular-nums whitespace-nowrap">
                        {formatCurrency(tx.amount)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        {/* Recent Activities & Notifications */}
        <div className="lg:col-span-4 card-swiss flex flex-col">
          <div className="flex items-center justify-between gap-2 mb-4">
            <div className="flex items-center gap-2">
              <Bell size={16} className="text-slate-500" />
              <h2 className="font-display text-base font-bold text-slate-900 dark:text-white">
                Activity &amp; alerts
              </h2>
            </div>
            {unreadCount > 0 && (
              <span className="px-2 py-0.5 rounded-full text-xs font-bold tabular-nums bg-orange-50 dark:bg-orange-950 text-[#B83800] dark:text-[#FF8A57]">
                {unreadCount} new
              </span>
            )}
          </div>

          {notifications.length === 0 ? (
            <div className="flex-1 flex flex-col items-center justify-center py-10 text-center">
              <p className="text-sm font-medium text-slate-600 dark:text-slate-400">
                No recent notifications
              </p>
            </div>
          ) : (
            <div className="divide-y divide-slate-100 dark:divide-slate-800">
              {notifications.slice(0, 6).map((n) => {
                const isUnread = !n.read && !n.is_read;
                const d = n.createdAt || n.created_at;
                return (
                  <button
                    key={n.id}
                    type="button"
                    onClick={() => isUnread && handleMarkRead(n.id)}
                    className="w-full py-3 flex items-start gap-2.5 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 rounded px-1 -mx-1 transition-colors cursor-pointer"
                  >
                    <span
                      className={cn(
                        'w-2 h-2 rounded-full mt-1.5 shrink-0',
                        isUnread ? 'bg-[#FE4E00]' : 'bg-slate-300 dark:bg-slate-700'
                      )}
                    />
                    <div className="min-w-0 flex-1">
                      <p className="text-xs font-semibold text-slate-900 dark:text-white truncate">
                        {n.title || 'Workspace notification'}
                      </p>
                      {n.message && (
                        <p className="text-xs text-slate-500 dark:text-slate-400 line-clamp-2 mt-0.5">
                          {n.message}
                        </p>
                      )}
                      {d && (
                        <p className="text-[11px] text-slate-400 mt-1">{formatDate(d)}</p>
                      )}
                    </div>
                  </button>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* Authorized Module Directory */}
      <section aria-labelledby="module-directory-heading" className="card-swiss space-y-5">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div>
            <h2
              id="module-directory-heading"
              className="font-display text-base font-bold text-slate-900 dark:text-white"
            >
              All authorized modules
            </h2>
            <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
              {permittedModules.length} modules available for your {user?.role || 'employee'} role
            </p>
          </div>

          <div className="relative w-full sm:w-64">
            <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input
              type="text"
              value={menuQuery}
              onChange={(e) => setMenuQuery(e.target.value)}
              placeholder="Filter modules..."
              aria-label="Filter authorized modules"
              className="input-swiss pl-9"
            />
          </div>
        </div>

        {permittedModules.length === 0 ? (
          <p className="py-8 text-center text-sm text-slate-500 dark:text-slate-400">
            No modules match &ldquo;{menuQuery}&rdquo;.
          </p>
        ) : (
          <div className="space-y-6">
            {APP_NAV_GROUPS.map((group) => {
              const items = permittedModules.filter((i) => i.group === group.id);
              if (items.length === 0) return null;
              return (
                <div key={group.id}>
                  <h3 className="text-xs font-bold text-slate-500 dark:text-slate-400 mb-3">
                    {group.label}
                  </h3>
                  <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                    {items.map((item) => (
                      <button
                        key={item.id}
                        type="button"
                        onClick={() => navigate(item.path)}
                        className="group flex items-start gap-3 p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-950/60 border border-slate-200/80 dark:border-slate-800 hover:bg-white dark:hover:bg-slate-900 hover:border-[#FE4E00]/50 transition-colors text-left cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]"
                      >
                        <div className="w-9 h-9 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-[#C23B00] dark:text-[#FF7438] flex items-center justify-center shrink-0">
                          <item.icon size={17} />
                        </div>
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center justify-between gap-2">
                            <span className="text-sm font-semibold text-slate-900 dark:text-white group-hover:text-[#C23B00] dark:group-hover:text-[#FF7438] truncate">
                              {item.label}
                            </span>
                            {item.availability !== 'live' && (
                              <span className="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-200/70 dark:bg-slate-800 text-slate-600 dark:text-slate-300 shrink-0 capitalize">
                                {item.availability}
                              </span>
                            )}
                          </div>
                          <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5 line-clamp-1">
                            {item.description}
                          </p>
                        </div>
                      </button>
                    ))}
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </section>
    </div>
  );
}
