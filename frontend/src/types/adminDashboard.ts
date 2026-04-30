export interface BreakdownItem {
  status: string
  count: number
}

export interface DashboardKpis {
  campaigns_total: number
  campaigns_active: number
  emails_sent_24h: number
  emails_failed_24h: number
  failure_rate_24h: number
  subscribers_total: number
  recipients_total: number
  verified_domains: number
}

export interface DashboardUsage {
  hourly_sent: number
  monthly_sent: number
}

export interface DashboardLimits {
  hourly_limit: number
  monthly_limit: number
  per_minute_limit: number
}

export interface DashboardQuota {
  ses_max_24h_send: number
  ses_sent_last_24h: number
  ses_max_send_rate: number
  fetched_at: string
}

export interface DashboardAlert {
  level: 'warning' | 'critical' | 'info'
  message: string
}

export interface RecentCampaign {
  id: number
  name: string
  status: string
  type: string
  scheduled_at?: string | null
  sent_count: number
  failed_count: number
  created_at: string
}

export interface AdminDashboardOverview {
  kpis: DashboardKpis
  campaign_status_breakdown: BreakdownItem[]
  delivery_status_breakdown: BreakdownItem[]
  usage: DashboardUsage
  limits: DashboardLimits
  quota: DashboardQuota | null
  alerts: DashboardAlert[]
  recent_campaigns: RecentCampaign[]
}

export interface DashboardActivityItem {
  type: string
  label: string
  entity: string
  entity_id: string
  timestamp: string
}

export interface AdminDashboardActivityResponse {
  timeline: DashboardActivityItem[]
}

export interface AdminDashboardHealthResponse {
  database: 'ok' | 'down'
  queues: Record<string, { name: string; size: number | null }>
  generated_at: string
}

