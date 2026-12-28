import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { api, setToken } from './api';
import { clearSessionCache } from './query-client';

export interface WorkspaceCompany {
  id: number;
  name: string;
  code: string;
  currency_code: string;
  is_active: boolean;
}

export interface ActivatedModuleRecord {
  module_id: string;
  status: 'active' | 'pending_config' | 'disabled';
  activated_at?: string | null;
}

interface User {
  id: number;
  email: string;
  displayName: string;
  photoURL?: string;
  role: string;
  tenantId?: string | number;
  companyId?: string | number;
  isSuperAdmin?: boolean;
  permissions?: string[];
}

interface AuthContextType {
  user: User | null;
  company: WorkspaceCompany | null;
  activatedModules: ActivatedModuleRecord[];
  onboardingComplete: boolean;
  unreadNotificationsCount: number;
  loading: boolean;
  login: (email: string, password: string) => Promise<void>;
  register: (email: string, password: string, displayName: string) => Promise<void>;
  logout: () => void;
  refreshWorkspace: () => Promise<void>;
  getModuleStatus: (moduleId: string) => 'active' | 'pending_config' | 'disabled' | 'not_activated';
}

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [company, setCompany] = useState<WorkspaceCompany | null>(null);
  const [activatedModules, setActivatedModules] = useState<ActivatedModuleRecord[]>([]);
  const [onboardingComplete, setOnboardingComplete] = useState(true);
  const [unreadNotificationsCount, setUnreadNotificationsCount] = useState(0);
  const [loading, setLoading] = useState(true);

  const hydrateWorkspace = useCallback(async () => {
    try {
      const res = await api.get('/api/workspace/bootstrap');
      const payload = res?.data;
      if (payload?.user) {
        setUser(payload.user);
        setCompany(payload.company ?? null);
        setActivatedModules(payload.activatedModules ?? []);
        setOnboardingComplete(Boolean(payload.onboardingComplete ?? true));
        setUnreadNotificationsCount(Number(payload.unreadNotificationsCount ?? 0));
        return;
      }
    } catch {
      // Fall back to /api/auth/me if bootstrap is unavailable
    }

    const me = await api.getMe();
    setUser(me);
  }, []);

  useEffect(() => {
    const token = localStorage.getItem('xobiya_token');
    if (token) {
      hydrateWorkspace()
        .catch((error) => {
          setUser(null);
          console.error('[xobiya] Failed to restore the current session:', error);
        })
        .finally(() => setLoading(false));
    } else {
      setLoading(false);
    }
  }, [hydrateWorkspace]);

  const login = async (email: string, password: string) => {
    clearSessionCache();
    const data = await api.login(email, password);
    setToken(data.token);
    setUser(data.user);
    await hydrateWorkspace().catch(() => undefined);
  };

  const register = async (email: string, password: string, displayName: string) => {
    clearSessionCache();
    const data = await api.register(email, password, displayName);
    setToken(data.token);
    setUser(data.user);
    await hydrateWorkspace().catch(() => undefined);
  };

  const logout = () => {
    clearSessionCache();
    api.logout().catch((error) => {
      console.error('[xobiya] Failed to invalidate server session during logout:', error);
    });
    setToken(null);
    setUser(null);
    setCompany(null);
    setActivatedModules([]);
  };

  const getModuleStatus = useCallback(
    (moduleId: string): 'active' | 'pending_config' | 'disabled' | 'not_activated' => {
      if (activatedModules.length === 0) return 'active';
      const found = activatedModules.find((m) => m.module_id === moduleId);
      return found ? found.status : 'not_activated';
    },
    [activatedModules]
  );

  return (
    <AuthContext.Provider
      value={{
        user,
        company,
        activatedModules,
        onboardingComplete,
        unreadNotificationsCount,
        loading,
        login,
        register,
        logout,
        refreshWorkspace: hydrateWorkspace,
        getModuleStatus,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (context === undefined) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return context;
}
