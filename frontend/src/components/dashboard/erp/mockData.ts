export type OrderStatus = 'Completed' | 'Processing' | 'Pending' | 'Cancelled';

export interface ErpKpiMetric {
  id: string;
  label: string;
  value: string;
  change: string;
  positive: boolean;
  sparkline: { v: number }[];
  tone: 'indigo' | 'emerald' | 'amber' | 'rose';
}

export interface MonthlyTrendPoint {
  month: string;
  revenue: number;
  expenses: number;
}

export interface CategorySalesPoint {
  category: string;
  sales: number;
}

export interface OrderStatusPoint {
  name: OrderStatus;
  value: number;
  color: string;
}

export interface TopProductPoint {
  name: string;
  revenue: number;
}

export interface DepartmentTarget {
  department: string;
  achieved: number;
  target: number;
}

export interface RecentOrder {
  id: string;
  customer: string;
  category: string;
  date: string;
  amount: number;
  status: OrderStatus;
  items: number;
}

export interface LowStockAlert {
  id: string;
  sku: string;
  product: string;
  warehouse: string;
  remaining: number;
  reorderLevel: number;
}

export interface PendingApproval {
  id: string;
  type: 'Purchase Order' | 'Leave Request' | 'Expense Claim' | 'Invoice';
  title: string;
  requester: string;
  amount?: string;
  submitted: string;
}

export interface ActivityEvent {
  id: string;
  actor: string;
  action: string;
  target: string;
  time: string;
  tone: 'indigo' | 'emerald' | 'amber' | 'rose';
}

export const ERP_KPIS: ErpKpiMetric[] = [
  {
    id: 'revenue',
    label: 'Total Revenue',
    value: '$1,284,500',
    change: '+14.2%',
    positive: true,
    tone: 'indigo',
    sparkline: [{ v: 82 }, { v: 94 }, { v: 88 }, { v: 105 }, { v: 112 }, { v: 121 }, { v: 118 }, { v: 134 }],
  },
  {
    id: 'orders',
    label: 'Total Orders',
    value: '3,482',
    change: '+8.6%',
    positive: true,
    tone: 'emerald',
    sparkline: [{ v: 210 }, { v: 245 }, { v: 230 }, { v: 270 }, { v: 285 }, { v: 300 }, { v: 295 }, { v: 325 }],
  },
  {
    id: 'expenses',
    label: 'Total Expenses',
    value: '$642,180',
    change: '+3.1%',
    positive: false,
    tone: 'amber',
    sparkline: [{ v: 52 }, { v: 49 }, { v: 55 }, { v: 53 }, { v: 58 }, { v: 56 }, { v: 54 }, { v: 59 }],
  },
  {
    id: 'profit',
    label: 'Net Profit',
    value: '$642,320',
    change: '+22.4%',
    positive: true,
    tone: 'emerald',
    sparkline: [{ v: 30 }, { v: 45 }, { v: 33 }, { v: 52 }, { v: 54 }, { v: 65 }, { v: 64 }, { v: 75 }],
  },
];

export const REVENUE_VS_EXPENSES: MonthlyTrendPoint[] = [
  { month: 'Jan', revenue: 88000, expenses: 49000 },
  { month: 'Feb', revenue: 92000, expenses: 51000 },
  { month: 'Mar', revenue: 101000, expenses: 52500 },
  { month: 'Apr', revenue: 97000, expenses: 50000 },
  { month: 'May', revenue: 108000, expenses: 54000 },
  { month: 'Jun', revenue: 112000, expenses: 55000 },
  { month: 'Jul', revenue: 106000, expenses: 53000 },
  { month: 'Aug', revenue: 115000, expenses: 56000 },
  { month: 'Sep', revenue: 119000, expenses: 57500 },
  { month: 'Oct', revenue: 114000, expenses: 54500 },
  { month: 'Nov', revenue: 121000, expenses: 56500 },
  { month: 'Dec', revenue: 131500, expenses: 58180 },
];

export const SALES_BY_CATEGORY: CategorySalesPoint[] = [
  { category: 'Electronics', sales: 342000 },
  { category: 'Industrial', sales: 268000 },
  { category: 'Office', sales: 194000 },
  { category: 'Software', sales: 285000 },
  { category: 'Accessories', sales: 195500 },
];

export const ORDER_STATUS_BREAKDOWN: OrderStatusPoint[] = [
  { name: 'Completed', value: 2140, color: '#10B981' },
  { name: 'Processing', value: 682, color: '#4F46E5' },
  { name: 'Pending', value: 490, color: '#F59E0B' },
  { name: 'Cancelled', value: 170, color: '#EF4444' },
];

export const TOP_PRODUCTS: TopProductPoint[] = [
  { name: 'ERP Cloud Suite Pro', revenue: 184200 },
  { name: 'Industrial Sensor X9', revenue: 142800 },
  { name: 'Smart Barcode Terminal', revenue: 118400 },
  { name: 'Precision Drive Unit', revenue: 96300 },
  { name: 'Enterprise Router M4', revenue: 84900 },
];

export const DEPARTMENT_TARGETS: DepartmentTarget[] = [
  { department: 'Sales & Revenue', achieved: 482000, target: 500000 },
  { department: 'Operations', achieved: 196000, target: 220000 },
  { department: 'Procurement Savings', achieved: 68000, target: 80000 },
  { department: 'Customer Success', achieved: 94, target: 100 },
];

export const RECENT_ORDERS: RecentOrder[] = [
  { id: 'ORD-2026-1042', customer: 'Apex Manufacturing', category: 'Industrial', date: '2026-12-28', amount: 18400, status: 'Completed', items: 14 },
  { id: 'ORD-2026-1041', customer: 'Meridian Logistics', category: 'Electronics', date: '2026-12-27', amount: 12950, status: 'Processing', items: 8 },
  { id: 'ORD-2026-1040', customer: 'Northwind Traders', category: 'Software', date: '2026-12-27', amount: 24000, status: 'Completed', items: 1 },
  { id: 'ORD-2026-1039', customer: 'Summit Healthcare', category: 'Office', date: '2026-12-26', amount: 6420, status: 'Pending', items: 22 },
  { id: 'ORD-2026-1038', customer: 'Vanguard Retail', category: 'Accessories', date: '2026-12-26', amount: 3890, status: 'Cancelled', items: 11 },
  { id: 'ORD-2026-1037', customer: 'BluePeak Energy', category: 'Industrial', date: '2026-12-25', amount: 31200, status: 'Completed', items: 6 },
  { id: 'ORD-2026-1036', customer: 'Crestline Pharma', category: 'Software', date: '2026-12-25', amount: 15600, status: 'Processing', items: 3 },
  { id: 'ORD-2026-1035', customer: 'Horizon Foods', category: 'Office', date: '2026-12-24', amount: 8740, status: 'Pending', items: 19 },
  { id: 'ORD-2026-1034', customer: 'Orion Construction', category: 'Industrial', date: '2026-12-23', amount: 27300, status: 'Completed', items: 9 },
  { id: 'ORD-2026-1033', customer: 'Kestrel Telecom', category: 'Electronics', date: '2026-12-22', amount: 19850, status: 'Completed', items: 12 },
];

export const LOW_STOCK_ALERTS: LowStockAlert[] = [
  { id: 'ls-1', sku: 'IND-4421', product: 'Industrial Sensor X9', warehouse: 'Main Hub', remaining: 6, reorderLevel: 20 },
  { id: 'ls-2', sku: 'NET-1190', product: 'Enterprise Router M4', warehouse: 'East Depot', remaining: 3, reorderLevel: 15 },
  { id: 'ls-3', sku: 'POS-8824', product: 'Smart Barcode Terminal', warehouse: 'Main Hub', remaining: 8, reorderLevel: 25 },
];

export const PENDING_APPROVALS: PendingApproval[] = [
  { id: 'pa-1', type: 'Purchase Order', title: 'PO-2026-412 · Raw Aluminum', requester: 'Dawit Girma', amount: '$14,800', submitted: '2h ago' },
  { id: 'pa-2', type: 'Expense Claim', title: 'Q4 Trade Show Travel', requester: 'Sara Tesfaye', amount: '$2,450', submitted: '5h ago' },
  { id: 'pa-3', type: 'Leave Request', title: 'Annual Leave (5 days)', requester: 'Hanna Bekele', submitted: '1d ago' },
  { id: 'pa-4', type: 'Invoice', title: 'INV-8841 · BluePeak Energy', requester: 'Finance Desk', amount: '$31,200', submitted: '1d ago' },
];

export const ACTIVITY_TIMELINE: ActivityEvent[] = [
  { id: 'ac-1', actor: 'Sara Tesfaye', action: 'confirmed sales order', target: 'ORD-2026-1042', time: '12m ago', tone: 'emerald' },
  { id: 'ac-2', actor: 'Dawit Girma', action: 'submitted purchase order', target: 'PO-2026-412', time: '2h ago', tone: 'indigo' },
  { id: 'ac-3', actor: 'Inventory Bot', action: 'flagged low stock on', target: 'IND-4421', time: '3h ago', tone: 'amber' },
  { id: 'ac-4', actor: 'Hanna Bekele', action: 'cancelled order', target: 'ORD-2026-1038', time: '6h ago', tone: 'rose' },
  { id: 'ac-5', actor: 'Abel Kebede', action: 'reconciled invoice', target: 'INV-8835', time: '1d ago', tone: 'emerald' },
];
