import { useState } from 'react';
import { Sparkles, CheckCircle2 } from 'lucide-react';
import { api } from '../../lib/api';
import { useAuth } from '../../lib/AuthContext';
import { Button } from '../ui/button';
import { Input } from '../ui/input';
import { useToast } from '../ui/use-toast';

export default function OnboardingBanner() {
  const { company, refreshWorkspace } = useAuth();
  const { toast } = useToast();
  const [companyName, setCompanyName] = useState(company?.name || '');
  const [currencyCode, setCurrencyCode] = useState(company?.currency_code || 'ETB');
  const [saving, setSaving] = useState(false);

  const complete = async () => {
    setSaving(true);
    try {
      await api.post('/api/workspace/onboarding', {
        company_name: companyName.trim() || undefined,
        currency_code: currencyCode.trim() || 'ETB',
      });
      await refreshWorkspace();
      toast({ title: 'Organization setup completed' });
    } catch (err) {
      toast({
        title: 'Setup failed',
        description: err instanceof Error ? err.message : undefined,
        variant: 'destructive',
      });
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="rounded-xl border border-orange-200 bg-orange-50/70 p-4 sm:p-5 dark:border-orange-900/60 dark:bg-orange-950/30">
      <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-[#FE4E00] text-white">
            <Sparkles className="h-5 w-5" />
          </div>
          <div>
            <h3 className="text-sm font-bold text-slate-900 dark:text-white">
              Complete Your XobiyaERP Organization Setup
            </h3>
            <p className="mt-0.5 text-xs text-slate-600 dark:text-slate-300">
              Confirm your company name and reporting currency to finish initializing your workspace.
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Input
            placeholder="Company name"
            value={companyName}
            onChange={(e) => setCompanyName(e.target.value)}
            className="h-9 w-48 bg-white dark:bg-slate-900"
          />
          <Input
            placeholder="Currency (ETB)"
            value={currencyCode}
            onChange={(e) => setCurrencyCode(e.target.value)}
            className="h-9 w-24 bg-white dark:bg-slate-900"
          />
          <Button size="sm" onClick={complete} disabled={saving}>
            <CheckCircle2 className="mr-1.5 h-4 w-4" />
            {saving ? 'Saving...' : 'Complete Setup'}
          </Button>
        </div>
      </div>
    </div>
  );
}
