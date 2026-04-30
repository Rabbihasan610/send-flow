export interface EmailTemplate {
  id: number
  account_id: number
  name: string
  category: string | null
  subject: string
  from_name: string | null
  from_email: string
  html_body: string
  text_body: string | null
  is_active: boolean
  created_by: number | null
  created_at: string
  updated_at: string
}

export interface TemplateVersion {
  id: number
  email_template_id: number
  version_no: number
  subject: string
  html_body: string
  text_body: string | null
  change_note: string | null
  created_by: number | null
  created_at: string
  updated_at: string
}

export interface TemplateListResponse {
  data: EmailTemplate[]
  meta: {
    current_page: number
    per_page: number
    total: number
    last_page: number
  }
}

export interface TemplateDetailResponse {
  template: EmailTemplate
  versions: TemplateVersion[]
}

export interface TemplateFormPayload {
  name: string
  category?: string | null
  subject: string
  from_name?: string | null
  from_email: string
  html_body: string
  text_body?: string | null
  is_active?: boolean
  change_note?: string | null
}

