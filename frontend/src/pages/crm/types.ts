/** CRM section identifiers and API record shapes shared by all CRM views. */
export type CrmSectionId =
  | 'dashboard'
  | 'leads'
  | 'opportunities'
  | 'pipeline'
  | 'customers'
  | 'contacts'
  | 'teams'
  | 'activities'
  | 'lost'
  | 'sources'
  | 'communication'
  | 'reports'
  | 'configuration';

export interface CrmStageRecord {
  id: number;
  name: string;
  sequence: number;
  probability: number;
  is_won: boolean;
  fold?: boolean;
  active: boolean;
}

export interface CrmLeadRecord {
  id: number;
  reference?: string;
  name: string;
  type: 'lead' | 'opportunity';
  status: 'new' | 'qualified' | 'converted' | 'lost';
  won_status?: 'pending' | 'won' | 'lost';
  partner_id?: number | null;
  partner_name?: string | null;
  contact_name?: string | null;
  email?: string | null;
  phone?: string | null;
  stage_id?: number | null;
  stage?: CrmStageRecord | null;
  user_id?: number | null;
  user?: { id: number; name: string; email?: string } | null;
  team_id?: number | null;
  team?: { id: number; name: string } | null;
  lost_reason_id?: number | null;
  lost_reason?: { id: number; name: string } | null;
  expected_revenue?: number | string;
  weighted_revenue?: number | string;
  probability?: number | string;
  priority?: string;
  source?: string | null;
  medium?: string | null;
  campaign?: string | null;
  source_id?: number | null;
  campaign_id?: number | null;
  date_deadline?: string | null;
  date_conversion?: string | null;
  next_activity_at?: string | null;
  active: boolean;
  description?: string | null;
  created_at?: string;
}

export interface CrmDashboardData {
  kpis: {
    total_leads: number;
    total_opportunities: number;
    open_opportunities: number;
    won_opportunities: number;
    lost_opportunities: number;
    pipeline_value: number;
    weighted_pipeline_value: number;
    won_revenue: number;
    lost_revenue: number;
    conversion_rate: number;
    win_rate: number;
    average_deal_size: number;
    average_sales_cycle_days: number;
    active_customers: number;
    planned_activities: number;
    overdue_activities: number;
    completed_activities: number;
  };
  pipeline_by_stage: {
    stage_id: number;
    name: string;
    sequence: number;
    probability: number;
    is_won: boolean;
    deal_count: number;
    expected_revenue: number;
    weighted_revenue: number;
  }[];
  won_vs_lost: { label: string; count: number; revenue: number }[];
  top_sources: {
    source_name: string;
    total_count: number;
    converted_count: number;
    won_count: number;
    won_revenue: number;
  }[];
}
