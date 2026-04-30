export interface Subscriber {
  id: number
  account_id: number
  email: string
  normalized_email: string
  status: 'subscribed' | 'unsubscribed' | 'suppressed'
  opt_in_at: string | null
  opt_in_ip: string | null
  unsubscribed_at: string | null
  tags_json: string[] | null
  created_at: string
  updated_at: string
}

export interface SubscriberListResponse {
  data: Subscriber[]
  meta: {
    current_page: number
    per_page: number
    total: number
    last_page: number
  }
}

