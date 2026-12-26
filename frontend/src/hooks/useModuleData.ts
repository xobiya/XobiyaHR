import { useQuery, type UseQueryOptions } from '@tanstack/react-query';
import { useAuth } from '@/lib/AuthContext';
import { CACHE_POLICY, type CacheResource } from '@/config/cache-policy';

interface ModuleDataOptions<T> {
  module: string;
  resource: string;
  recordId?: string | number;
  params?: Record<string, unknown>;
  permissionContext?: string;
  policy?: CacheResource;
  queryFn: ({ signal }: { signal: AbortSignal }) => Promise<T>;
  enabled?: boolean;
  additionalOptions?: Omit<UseQueryOptions<T, Error>, 'queryKey' | 'queryFn' | 'enabled'>;
}

export function useModuleData<T>({
  module,
  resource,
  recordId,
  params,
  permissionContext,
  policy = 'reference',
  queryFn,
  enabled = true,
  additionalOptions,
}: ModuleDataOptions<T>) {
  const { user } = useAuth();
  const tenantScope = user?.tenantId ?? user?.companyId ?? String(user?.id ?? 'anonymous');
  const cachePolicy = CACHE_POLICY[policy];

  const normalizedParams = params
    ? Object.fromEntries(Object.entries(params).filter(([, value]) => value !== undefined && value !== null && value !== ''))
    : {};

  const queryKey = [
    'erp',
    tenantScope,
    module,
    resource,
    recordId ?? null,
    normalizedParams,
    permissionContext ?? user?.role ?? 'unknown',
  ] as const;

  return useQuery<T, Error>({
    queryKey,
    queryFn,
    enabled: enabled && Boolean(user),
    staleTime: cachePolicy.staleTime,
    gcTime: cachePolicy.gcTime,
    ...additionalOptions,
  });
}
