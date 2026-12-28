import { useMemo, useState } from 'react';
import {
  ArrowUpDown,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  Eye,
  MoreHorizontal,
} from 'lucide-react';
import { Badge } from '../../ui/badge';
import { Button } from '../../ui/button';
import { useToast } from '../../ui/use-toast';
import ErpFacetSearch from '../../search/ErpFacetSearch';
import {
  applyFacetSearch,
  groupRecordsNested,
  type CustomFilterRule,
  type ErpSearchConfig,
  type FacetChip,
  type GroupChip,
  type MatchMode,
  type NestedGroupNode,
} from '../../search/types';
import { cn } from '../../../lib/utils';
import { RECENT_ORDERS, type OrderStatus, type RecentOrder } from './mockData';

type SortKey = 'date' | 'amount' | 'customer';

const STATUS_BADGE: Record<OrderStatus, string> = {
  Completed: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800',
  Processing: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800',
  Pending: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
  Cancelled: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800',
};

const ORDERS_SEARCH_CONFIG: ErpSearchConfig = {
  moduleId: 'sales_orders',
  placeholder: 'Search orders (try "apex", "industrial", or open filters)...',
  numericTotalField: 'amount',
  fields: [
    { id: 'customer', label: 'Customer', type: 'text' },
    { id: 'id', label: 'Order No.', type: 'text' },
    { id: 'category', label: 'Category', type: 'text' },
    { id: 'status', label: 'Status', type: 'text' },
    { id: 'amount', label: 'Amount', type: 'number' },
  ],
  filters: [
    { id: 'completed', label: 'Completed', field: 'status', operator: 'eq', value: 'Completed' },
    { id: 'processing', label: 'Processing', field: 'status', operator: 'eq', value: 'Processing' },
    { id: 'pending', label: 'Pending', field: 'status', operator: 'eq', value: 'Pending' },
    { id: 'cancelled', label: 'Cancelled', field: 'status', operator: 'eq', value: 'Cancelled' },
    { id: 'this-month', label: 'This Month', field: 'date_period', operator: 'eq', value: 'month', category: 'date' },
    { id: 'this-quarter', label: 'This Quarter', field: 'date_period', operator: 'eq', value: 'quarter', category: 'date' },
    { id: 'this-year', label: 'This Year', field: 'date_period', operator: 'eq', value: 'year', category: 'date' },
  ],
  groups: [
    { id: 'g-status', label: 'Status', field: 'status' },
    { id: 'g-category', label: 'Category', field: 'category' },
    { id: 'g-customer', label: 'Customer', field: 'customer' },
  ],
};

const PAGE_SIZE = 5;

export default function RecentOrdersTable() {
  const { toast } = useToast();
  const [chips, setChips] = useState<FacetChip[]>([]);
  const [customRules, setCustomRules] = useState<CustomFilterRule[]>([]);
  const [matchMode, setMatchMode] = useState<MatchMode>('all');
  const [collapsedGroups, setCollapsedGroups] = useState<Record<string, boolean>>({});
  const [sortKey, setSortKey] = useState<SortKey>('date');
  const [sortAsc, setSortAsc] = useState(false);
  const [page, setPage] = useState(1);

  const toggleSort = (key: SortKey) => {
    if (sortKey === key) setSortAsc((prev) => !prev);
    else {
      setSortKey(key);
      setSortAsc(key === 'customer');
    }
    setPage(1);
  };

  const filtered = useMemo(() => {
    return applyFacetSearch(RECENT_ORDERS, chips, customRules, matchMode).sort((a, b) => {
      const dir = sortAsc ? 1 : -1;
      if (sortKey === 'amount') return (a.amount - b.amount) * dir;
      if (sortKey === 'customer') return a.customer.localeCompare(b.customer) * dir;
      return a.date.localeCompare(b.date) * dir;
    });
  }, [chips, customRules, matchMode, sortKey, sortAsc]);

  const groupChips = useMemo(
    () => chips.filter((c): c is GroupChip => c.kind === 'group'),
    [chips]
  );

  const nestedGroups = useMemo(
    () => groupRecordsNested(filtered, groupChips, 'amount'),
    [filtered, groupChips]
  );

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
  const safePage = Math.min(page, totalPages);
  const pageRows = filtered.slice((safePage - 1) * PAGE_SIZE, safePage * PAGE_SIZE);

  const inspectOrder = (order: RecentOrder) => {
    toast({
      title: `${order.id} — ${order.customer}`,
      description: `${order.status} · ${order.items} items · $${order.amount.toLocaleString()}`,
    });
  };

  const toggleGroupCollapse = (key: string) => {
    setCollapsedGroups((prev) => ({ ...prev, [key]: !prev[key] }));
  };

  const renderOrderRow = (order: RecentOrder) => (
    <tr key={order.id} className="transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/30">
      <td className="whitespace-nowrap px-5 py-3 font-mono text-xs font-semibold text-indigo-600 dark:text-indigo-400">
        {order.id}
      </td>
      <td className="whitespace-nowrap px-4 py-3 font-medium text-slate-900 dark:text-white">
        {order.customer}
      </td>
      <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-500 dark:text-slate-400">
        {order.category}
      </td>
      <td className="whitespace-nowrap px-4 py-3 text-xs tabular-nums text-slate-500 dark:text-slate-400">
        {order.date}
      </td>
      <td className="whitespace-nowrap px-4 py-3">
        <Badge variant="outline" className={cn('text-[11px] font-semibold', STATUS_BADGE[order.status])}>
          {order.status}
        </Badge>
      </td>
      <td className="whitespace-nowrap px-4 py-3 text-right text-xs font-semibold tabular-nums text-slate-900 dark:text-white">
        ${order.amount.toLocaleString()}
      </td>
      <td className="whitespace-nowrap px-5 py-3 text-right">
        <div className="inline-flex items-center gap-1">
          <button
            type="button"
            onClick={() => inspectOrder(order)}
            aria-label={`View ${order.id}`}
            className="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-indigo-600 dark:hover:bg-slate-800 cursor-pointer"
          >
            <Eye className="h-4 w-4" />
          </button>
          <button
            type="button"
            onClick={() => inspectOrder(order)}
            aria-label={`More actions for ${order.id}`}
            className="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 cursor-pointer"
          >
            <MoreHorizontal className="h-4 w-4" />
          </button>
        </div>
      </td>
    </tr>
  );

  const renderGroupNodes = (nodes: NestedGroupNode<RecentOrder>[]) => {
    return nodes.map((node) => {
      const isCollapsed = Boolean(collapsedGroups[node.key]);
      return (
        <div key={node.key} className="border-t border-slate-100 dark:border-slate-800">
          <button
            type="button"
            onClick={() => toggleGroupCollapse(node.key)}
            style={{ paddingLeft: `${20 + node.depth * 20}px` }}
            className="flex w-full items-center justify-between bg-slate-50/80 py-2.5 pr-5 text-left text-xs font-semibold text-slate-800 hover:bg-slate-100/80 dark:bg-slate-800/40 dark:text-slate-100 dark:hover:bg-slate-800/70 cursor-pointer"
          >
            <span className="flex items-center gap-2">
              <ChevronDown className={cn('h-3.5 w-3.5 transition-transform', isCollapsed && '-rotate-90')} />
              <span>{node.field}: {node.label}</span>
              <Badge variant="outline" className="text-[10px]">{node.count}</Badge>
            </span>
            <span className="tabular-nums text-indigo-600 dark:text-indigo-400">
              ${node.total.toLocaleString()}
            </span>
          </button>
          {!isCollapsed &&
            (node.children.length > 0 ? (
              renderGroupNodes(node.children)
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                    {node.items.map(renderOrderRow)}
                  </tbody>
                </table>
              </div>
            ))}
        </div>
      );
    });
  };

  return (
    <div className="rounded-xl border border-slate-200/80 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.04)] dark:border-slate-800 dark:bg-slate-900">
      <div className="flex flex-col gap-3 border-b border-slate-200/80 p-5 dark:border-slate-800">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 className="text-sm font-bold text-slate-900 dark:text-white">Recent Orders</h2>
            <p className="text-xs text-slate-500 dark:text-slate-400">
              Faceted search with OR/AND logic, nested grouping, URL sync, and saved favorites
            </p>
          </div>
          <span className="text-xs font-medium tabular-nums text-slate-500">
            {filtered.length} matching records
          </span>
        </div>

        <ErpFacetSearch
          config={ORDERS_SEARCH_CONFIG}
          chips={chips}
          onChipsChange={(next) => {
            setChips(next);
            setPage(1);
          }}
          customRules={customRules}
          onCustomRulesChange={(next) => {
            setCustomRules(next);
            setPage(1);
          }}
          matchMode={matchMode}
          onMatchModeChange={setMatchMode}
        />
      </div>

      {groupChips.length > 0 ? (
        <div>
          {nestedGroups.length > 0 ? (
            renderGroupNodes(nestedGroups)
          ) : (
            <div className="px-5 py-10 text-center text-xs text-slate-500">
              No orders match your current search filters.
            </div>
          )}
        </div>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="border-b border-slate-200/80 bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800/40 dark:text-slate-400">
                <tr>
                  <th className="px-5 py-3">Order ID</th>
                  <th className="px-4 py-3">
                    <button type="button" onClick={() => toggleSort('customer')} className="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                      Customer <ArrowUpDown className="h-3 w-3" />
                    </button>
                  </th>
                  <th className="px-4 py-3">Category</th>
                  <th className="px-4 py-3">
                    <button type="button" onClick={() => toggleSort('date')} className="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                      Date <ArrowUpDown className="h-3 w-3" />
                    </button>
                  </th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">
                    <button type="button" onClick={() => toggleSort('amount')} className="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                      Amount <ArrowUpDown className="h-3 w-3" />
                    </button>
                  </th>
                  <th className="px-5 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                {pageRows.map(renderOrderRow)}
                {pageRows.length === 0 && (
                  <tr>
                    <td colSpan={7} className="px-5 py-10 text-center text-xs text-slate-500">
                      No orders match your current search filters.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          <div className="flex items-center justify-between border-t border-slate-200/80 px-5 py-3 text-xs text-slate-500 dark:border-slate-800">
            <span>
              Showing {pageRows.length} of {filtered.length} orders (Page {safePage} of {totalPages})
            </span>
            <div className="flex items-center gap-1.5">
              <Button size="sm" variant="outline" disabled={safePage <= 1} onClick={() => setPage((p) => Math.max(1, p - 1))}>
                <ChevronLeft className="h-3.5 w-3.5" />
              </Button>
              <Button size="sm" variant="outline" disabled={safePage >= totalPages} onClick={() => setPage((p) => Math.min(totalPages, p + 1))}>
                <ChevronRight className="h-3.5 w-3.5" />
              </Button>
            </div>
          </div>
        </>
      )}
    </div>
  );
}
