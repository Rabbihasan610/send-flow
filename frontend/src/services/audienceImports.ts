import { api } from './api'
import type { AudienceImport, AudienceImportResponse } from '../types/audienceImport'

export async function fetchAudienceImports(params?: {
  type?: 'recipients' | 'subscribers'
  page?: number
  per_page?: number
}) {
  const response = await api.get('/accounts/current/audience/imports', { params })
  return response.data as {
    data: AudienceImport[]
    meta: {
      current_page: number
      per_page: number
      total: number
      last_page: number
    }
  }
}

export async function uploadAudienceCsvImport(payload: {
  type: 'recipients' | 'subscribers'
  file: File
  list_id?: number
  default_status?: string
  default_source?: string
}) {
  const formData = new FormData()
  formData.append('type', payload.type)
  formData.append('file', payload.file)

  if (payload.list_id !== undefined) {
    formData.append('list_id', String(payload.list_id))
  }

  if (payload.default_status) {
    formData.append('default_status', payload.default_status)
  }

  if (payload.default_source) {
    formData.append('default_source', payload.default_source)
  }

  const response = await api.post('/accounts/current/audience/imports/csv', formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })

  return response.data as AudienceImportResponse
}
