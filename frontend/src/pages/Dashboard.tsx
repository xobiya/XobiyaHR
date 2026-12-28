import { useState } from 'react';
import { Calendar, Plus, RefreshCw } from 'lucide-react';
import { useAuth } from '../lib/AuthContext';
import { useToast } from '../components/ui/use-toast';
import { Button } from '../components/ui/button';
import { ModulePageSkeleton } from '../components/loading/Skeleton';
import KpiSparklineCards from '../components/dashboard/erp/KpiSparklineCards';
import ErpChartsGrid from '../components/dashboard/erp/ErpChartsGrid';
import RecentOrdersTable from '../components/dashboard/erp/RecentOrdersTable';
import OperationsSidePanels from '../components/dashboard/erp/OperationsSidePanels';
import { ERP_KPIS } from '../components/dashboard/erp/mockData';

type RangeKey = '7d' | '30d' | 'quarter' | 'year';

export default function Dashboard() {
  const { user, company } = useAuth();
  const { toast } = useToast();
  const [range, setRange] = useState<RangeKey>('year');
  const [loading, setLoading] = useState(false);

  const handleRefresh = () => {
    setLoading(true);
    window.setTimeout(() => {
      setLoading(false);
      toast({ title: 'Dashboard refreshed', description: 'Displaying latest sample metrics.' });
    }, 450);
  };

  if (loading) {
    return <ModulePageSkeleton />;
  }

  const firstName = (user?.displayName || 'Alex').split(' ')[0];

  return (
    <div className="mx-auto max-w-[1440px] space-y-6">
      {/* Header Row */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
            Welcome back, {firstName}
          </h1>
          <p className="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
            {company?.name || 'XobiyaERP Mid-Market Suite'} · Executive Operations Overview (sample preview data)
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <div className="relative inline-flex items-center">
            <Calendar className="pointer-events-none absolute left-2.5 h-3.5 w-3.5 text-slate-400" />
            <select
              value={range}
              onChange={(e) => setRange(e.target.value as RangeKey)}
              aria-label="Date range"
              className="h-9 rounded-lg border border-slate-200 bg-white pl-8 pr-3 text-xs font-medium text-slate-700 shadow-2xs focus:border-[#4F46E5] focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
            >
              <option value="7d">Last 7 days</option>
              <option value="30d">Last 30 days</option>
              <option value="quarter">This quarter</option>
              <option value="year">This year</option>
            </select>
          </div>

          <Button size="sm" variant="outline" onClick={handleRefresh}>
            <RefreshCw className="mr-1.5 h-3.5 w-3.5" /> Refresh
          </Button>

          <Button
            size="sm"
            variant="primary"
            className="bg-[#4F46E5] hover:bg-[#4338CA] text-white"
            onClick={() =>
              toast({
                title: 'Quick Create',
                description: 'Use the All Apps grid or Ctrl+K to jump to any module form.',
              })
            }
          >
            <Plus className="mr-1.5 h-3.5 w-3.5" /> Quick Create
          </Button>
        </div>
      </div>

      {/* 1. Four KPI Cards with Sparklines */}
      <KpiSparklineCards metrics={ERP_KPIS} />

      {/* 2-6. Revenue vs Expenses, Order Status Donut, Sales by Category, Top 5 Products, Department Targets */}
      <ErpChartsGrid />

      {/* 7. Recent Orders Table */}
      <RecentOrdersTable />

      {/* 8. Low-Stock Alerts, Pending Approvals, Activity Timeline */}
      <OperationsSidePanels />
    </div>
  );
}
