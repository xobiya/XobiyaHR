export type CacheResource =
  | 'module-metadata'
  | 'navigation'
  | 'reference'
  | 'catalog'
  | 'dashboard'
  | 'search'
  | 'stock'
  | 'financial'
  | 'payroll'
  | 'permissions'
  | 'notifications';

export const CACHE_POLICY: Record<CacheResource, { staleTime: number; gcTime: number }> = {
  'module-metadata': { staleTime: 30 * 60_000, gcTime: 60 * 60_000 },
  navigation: { staleTime: 15 * 60_000, gcTime: 30 * 60_000 },
  reference: { staleTime: 10 * 60_000, gcTime: 30 * 60_000 },
  catalog: { staleTime: 5 * 60_000, gcTime: 15 * 60_000 },
  dashboard: { staleTime: 30_000, gcTime: 5 * 60_000 },
  search: { staleTime: 20_000, gcTime: 2 * 60_000 },
  stock: { staleTime: 5_000, gcTime: 60_000 },
  financial: { staleTime: 0, gcTime: 5 * 60_000 },
  payroll: { staleTime: 0, gcTime: 60_000 },
  permissions: { staleTime: 30_000, gcTime: 2 * 60_000 },
  notifications: { staleTime: 10_000, gcTime: 60_000 },
};
