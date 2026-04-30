export interface AudienceImport {
  id: number
  account_id: number
  type: 'recipients' | 'subscribers'
  file_path: string
  status: string
  total_rows: number
  processed_rows: number
  failed_rows: number
  created_by: number | null
  created_at: string
  updated_at: string
}

export interface AudienceImportSummaryError {
  row_number: number
  message: string
}

export interface AudienceImportSummary {
  total_rows: number
  processed_rows: number
  failed_rows: number
  created_rows: number
  updated_rows: number
  errors: AudienceImportSummaryError[]
}

export interface AudienceImportResponse {
  message: string
  import: AudienceImport
  summary: AudienceImportSummary
}
