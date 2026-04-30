import { api } from './api'
import type {
  TemplateDetailResponse,
  TemplateFormPayload,
  TemplateListResponse,
  TemplateVersion,
} from '../types/template'

export async function fetchTemplates(params?: {
  page?: number
  search?: string
  category?: string
  active?: 'true' | 'false' | ''
  per_page?: number
}) {
  const response = await api.get('/accounts/current/templates', { params })
  return response.data as TemplateListResponse
}

export async function fetchTemplate(templateId: number) {
  const response = await api.get(`/accounts/current/templates/${templateId}`)
  return response.data as TemplateDetailResponse
}

export async function createTemplate(payload: TemplateFormPayload) {
  const response = await api.post('/accounts/current/templates', payload)
  return response.data as { message: string; template: TemplateDetailResponse['template'] }
}

export async function updateTemplate(templateId: number, payload: TemplateFormPayload) {
  const response = await api.put(`/accounts/current/templates/${templateId}`, payload)
  return response.data as { message: string; template: TemplateDetailResponse['template'] }
}

export async function deleteTemplate(templateId: number) {
  const response = await api.delete(`/accounts/current/templates/${templateId}`)
  return response.data as { message: string }
}

export async function setTemplateStatus(templateId: number, isActive: boolean) {
  const response = await api.post(`/accounts/current/templates/${templateId}/status`, {
    is_active: isActive,
  })
  return response.data as { message: string; template: TemplateDetailResponse['template'] }
}

export async function fetchTemplateVersions(templateId: number) {
  const response = await api.get(`/accounts/current/templates/${templateId}/versions`)
  return response.data as { versions: TemplateVersion[] }
}

export async function restoreTemplateVersion(templateId: number, versionId: number, changeNote?: string) {
  const response = await api.post(`/accounts/current/templates/${templateId}/restore-version`, {
    version_id: versionId,
    change_note: changeNote ?? null,
  })
  return response.data as { message: string; template: TemplateDetailResponse['template'] }
}

