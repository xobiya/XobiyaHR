import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useApi } from '@/lib/api';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHeader, TableRow } from '@/components/ui/table';
import { useToast } from '@/components/ui/use-toast';
import { Plus } from 'lucide-react';

interface CrmPartnersViewProps {
  mode: 'customers' | 'contacts';
}

/** JSDoc: Shared customer/contact hierarchy management on res_partners. */
export default function CrmPartnersView({ mode }: CrmPartnersViewProps) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [showForm, setShowForm] = useState(false);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [draft, setDraft] = useState({
    name: '',
    email: '',
    phone: '',
    industry: '',
    city: '',
    country: 'Ethiopia',
    billing_address: '',
    function: '',
    parent_id: '',
  });

  const listQuery = useQuery({
    queryKey: ['erp', 'crm', mode],
    queryFn: async ({ signal }) => {
      const res = await api.get(`/api/crm/${mode}`, { per_page: 50 }, { signal });
      return (res?.data?.data ?? []) as Record<string, any>[];
    },
  });

  const detailQuery = useQuery({
    queryKey: ['erp', 'crm', 'customer-detail', selectedId],
    enabled: mode === 'customers' && selectedId !== null,
    queryFn: async ({ signal }) => {
      const res = await api.get(`/api/crm/customers/${selectedId}`, {}, { signal });
      return res?.data as { customer: Record<string, any>; related: Record<string, any[]> };
    },
  });

  const createPartner = async () => {
    if (!draft.name.trim()) {
      toast({ title: 'Name is required', variant: 'destructive' });
      return;
    }
    try {
      await api.post(`/api/crm/${mode}`, {
        name: draft.name.trim(),
        is_company: mode === 'customers',
        email: draft.email.trim() || null,
        phone: draft.phone.trim() || null,
        industry: draft.industry.trim() || null,
        city: draft.city.trim() || null,
        country: draft.country.trim() || 'Ethiopia',
        billing_address: draft.billing_address.trim() || null,
        function: draft.function.trim() || null,
        parent_id: draft.parent_id ? Number(draft.parent_id) : null,
      });
      setDraft({
        name: '',
        email: '',
        phone: '',
        industry: '',
        city: '',
        country: 'Ethiopia',
        billing_address: '',
        function: '',
        parent_id: '',
      });
      setShowForm(false);
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm', mode] });
      toast({ title: `${mode === 'customers' ? 'Customer' : 'Contact'} created` });
    } catch (err) {
      toast({ title: 'Failed to save', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const rows = listQuery.data ?? [];

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader className="flex flex-row items-center justify-between">
          <div>
            <CardTitle className="text-base">{mode === 'customers' ? 'Customers & Accounts' : 'Contacts'}</CardTitle>
            <p className="text-xs text-slate-500">Shared partner directory synced with Sales and Accounting</p>
          </div>
          <Button size="sm" onClick={() => setShowForm((v) => !v)}>
            <Plus className="mr-1 h-4 w-4" /> New {mode === 'customers' ? 'Customer' : 'Contact'}
          </Button>
        </CardHeader>

        {showForm && (
          <CardContent className="border-t border-slate-200 bg-slate-50/70 pt-4 dark:border-slate-700 dark:bg-slate-800/40">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <Input placeholder="Name *" value={draft.name} onChange={(e) => setDraft((d) => ({ ...d, name: e.target.value }))} />
              <Input placeholder="Email" value={draft.email} onChange={(e) => setDraft((d) => ({ ...d, email: e.target.value }))} />
              <Input placeholder="Phone" value={draft.phone} onChange={(e) => setDraft((d) => ({ ...d, phone: e.target.value }))} />
              {mode === 'customers' ? (
                <Input placeholder="Industry" value={draft.industry} onChange={(e) => setDraft((d) => ({ ...d, industry: e.target.value }))} />
              ) : (
                <Input placeholder="Job Title / Role" value={draft.function} onChange={(e) => setDraft((d) => ({ ...d, function: e.target.value }))} />
              )}
              <Input placeholder="City" value={draft.city} onChange={(e) => setDraft((d) => ({ ...d, city: e.target.value }))} />
              <Input placeholder="Country" value={draft.country} onChange={(e) => setDraft((d) => ({ ...d, country: e.target.value }))} />
              {mode === 'customers' && (
                <Input placeholder="Billing Address" value={draft.billing_address} onChange={(e) => setDraft((d) => ({ ...d, billing_address: e.target.value }))} />
              )}
            </div>
            <div className="mt-3 flex justify-end gap-2">
              <Button variant="outline" size="sm" onClick={() => setShowForm(false)}>Cancel</Button>
              <Button size="sm" onClick={createPartner}>Save</Button>
            </div>
          </CardContent>
        )}

        <CardContent className="p-0">
          <Table>
            <TableHeader>
              <TableRow>
                <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Name</th>
                <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Email / Phone</th>
                <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">
                  {mode === 'customers' ? 'Industry' : 'Account / Role'}
                </th>
                <th className="px-4 py-2 text-left text-xs font-medium text-slate-500">Location</th>
                <th className="px-4 py-2 text-right text-xs font-medium text-slate-500">Status</th>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.map((row) => (
                <TableRow
                  key={row.id}
                  className={mode === 'customers' ? 'cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40' : ''}
                  onClick={() => mode === 'customers' && setSelectedId(row.id)}
                >
                  <TableCell className="font-medium text-slate-900 dark:text-white">{row.name}</TableCell>
                  <TableCell className="text-xs text-slate-600 dark:text-slate-300">
                    <div>{row.email || '—'}</div>
                    <div className="text-slate-400">{row.phone || ''}</div>
                  </TableCell>
                  <TableCell className="text-xs">
                    {mode === 'customers' ? (row.industry || '—') : `${row.parent?.name || 'Independent'} · ${row.function || 'Contact'}`}
                  </TableCell>
                  <TableCell className="text-xs text-slate-500">
                    {[row.city, row.country].filter(Boolean).join(', ') || '—'}
                  </TableCell>
                  <TableCell className="text-right">
                    <Badge variant="outline">{row.active ? 'Active' : 'Inactive'}</Badge>
                  </TableCell>
                </TableRow>
              ))}
              {rows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={5} className="py-10 text-center text-sm text-slate-500">
                    No {mode} found.
                  </TableCell>
                </TableRow>
              )}
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      {mode === 'customers' && detailQuery.data && (
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle className="text-sm">360° Customer View: {detailQuery.data.customer.name}</CardTitle>
            <Button size="sm" variant="outline" onClick={() => setSelectedId(null)}>Close</Button>
          </CardHeader>
          <CardContent className="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
            <div className="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
              <p className="text-slate-500">Contacts</p>
              <p className="mt-1 text-lg font-bold">{detailQuery.data.related.contacts?.length ?? 0}</p>
            </div>
            <div className="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
              <p className="text-slate-500">Opportunities</p>
              <p className="mt-1 text-lg font-bold">{detailQuery.data.related.opportunities?.length ?? 0}</p>
            </div>
            <div className="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
              <p className="text-slate-500">Sales Orders</p>
              <p className="mt-1 text-lg font-bold">{detailQuery.data.related.sales_orders?.length ?? 0}</p>
            </div>
            <div className="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
              <p className="text-slate-500">Invoices</p>
              <p className="mt-1 text-lg font-bold">{detailQuery.data.related.invoices?.length ?? 0}</p>
            </div>
          </CardContent>
        </Card>
      )}
    </div>
  );
}
