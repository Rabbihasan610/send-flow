export interface ClientPanelOverviewResponse {
  workspace: {
    usage: {
      hourly_sent: number
      monthly_sent: number
    }
    limits: {
      hourly_limit: number
      monthly_limit: number
      per_minute_limit: number
    }
    usage_percent: {
      monthly: number
      hourly: number
    }
    deliverability: {
      sent_24h: number
      failed_24h: number
      failure_rate_24h: number
    }
    domains: {
      total: number
      verified: number
      pending: number
    }
    recent_campaigns: Array<{
      id: number
      name: string
      status: string
      type: string
      scheduled_at: string | null
      sent_count: number
      failed_count: number
      created_at: string
    }>
  }
}

export interface ClientDeliverabilityResponse {
  window_days: number
  message_status: Array<{
    status: string
    count: number
  }>
  events: Array<{
    event: string
    count: number
  }>
}

export interface ClientActivityResponse {
  timeline: Array<{
    type: string
    title: string
    context: string
    timestamp: string
  }>
}

export interface DomainIdentityItem {
  id: number
  domain: string
  status: string
  spf_verified: boolean
  dkim_verified: boolean
  dmarc_verified: boolean
  created_at: string
}

export interface ApiKeyItem {
  id: number
  name: string
  prefix: string
  scopes: string[]
  revoked_at: string | null
}

