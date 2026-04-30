import { api } from './api'
import type {
  CampaignDetailResponse,
  CampaignFormPayload,
  CampaignListResponse,
} from '../types/campaign'

export async function fetchCampaigns(params?: {
  page?: number
  search?: string
  status?: string
  type?: string
  per_page?: number
}) {
  const response = await api.get('/accounts/current/campaigns', { params })
  return response.data as CampaignListResponse
}

export async function fetchCampaign(campaignId: number) {
  const response = await api.get(`/accounts/current/campaigns/${campaignId}`)
  return response.data as CampaignDetailResponse
}

export async function createCampaign(payload: CampaignFormPayload) {
  const response = await api.post('/accounts/current/campaigns', payload)
  return response.data as {
    message: string
    campaign: CampaignDetailResponse['campaign']
  }
}

export async function updateCampaign(campaignId: number, payload: CampaignFormPayload) {
  const response = await api.put(`/accounts/current/campaigns/${campaignId}`, payload)
  return response.data as {
    message: string
    campaign: CampaignDetailResponse['campaign']
  }
}

export async function deleteCampaign(campaignId: number) {
  const response = await api.delete(`/accounts/current/campaigns/${campaignId}`)
  return response.data as { message: string }
}

export async function scheduleCampaign(campaignId: number, scheduledAtIso: string) {
  const response = await api.post(`/accounts/current/campaigns/${campaignId}/schedule`, {
    scheduled_at: scheduledAtIso,
  })
  return response.data as {
    message: string
    campaign: CampaignDetailResponse['campaign']
  }
}

export async function sendCampaignNow(campaignId: number) {
  const response = await api.post(`/accounts/current/campaigns/${campaignId}/send`)
  return response.data as {
    message: string
    campaign: CampaignDetailResponse['campaign']
  }
}

export async function cancelCampaign(campaignId: number) {
  const response = await api.post(`/accounts/current/campaigns/${campaignId}/cancel`)
  return response.data as {
    message: string
    campaign: CampaignDetailResponse['campaign']
  }
}
