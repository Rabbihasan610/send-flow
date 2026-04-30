export type CampaignStatus =
  | 'draft'
  | 'scheduled'
  | 'queued'
  | 'sending'
  | 'completed'
  | 'failed'
  | 'canceled'

export type CampaignType = 'bulk' | 'transactional'

export interface Campaign {
  id: number
  account_id: number
  name: string
  type: CampaignType
  email_template_id: number | null
  subject_override: string | null
  from_name: string | null
  from_email: string
  reply_to: string | null
  status: CampaignStatus
  scheduled_at: string | null
  started_at: string | null
  completed_at: string | null
  target_count: number
  queued_count: number
  sent_count: number
  failed_count: number
  created_by: number | null
  created_at: string
  updated_at: string
}

export interface CampaignListMeta {
  current_page: number
  per_page: number
  total: number
  last_page: number
}

export interface CampaignListResponse {
  data: Campaign[]
  meta: CampaignListMeta
}

export interface CampaignDetailResponse {
  campaign: Campaign
  message_stats: Array<{
    status: string
    count: number
  }>
}

export interface CampaignFormPayload {
  name: string
  type: CampaignType
  email_template_id?: number | null
  subject_override?: string | null
  from_name?: string | null
  from_email: string
  reply_to?: string | null
}

