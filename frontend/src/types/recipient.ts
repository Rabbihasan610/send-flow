export interface Recipient {
  id: number
  account_id: number
  email: string
  normalized_email: string
  first_name: string | null
  last_name: string | null
  attributes_json: Record<string, unknown> | null
  status: string
  source: string
  created_at: string
  updated_at: string
  lists?: Array<{ id: number; name: string }>
  lists_count?: number
}

export interface RecipientListItem {
  id: number
  account_id: number
  name: string
  description: string | null
  is_dynamic: boolean
  filter_json: Record<string, unknown> | null
  created_by: number | null
  created_at: string
  updated_at: string
  recipients_count?: number
}

export interface RecipientListResponse {
  data: Recipient[]
  meta: {
    current_page: number
    per_page: number
    total: number
    last_page: number
  }
}

