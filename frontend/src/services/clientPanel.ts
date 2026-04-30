import { api } from './api'
import type {
  ApiKeyItem,
  ClientActivityResponse,
  ClientDeliverabilityResponse,
  ClientPanelOverviewResponse,
  DomainIdentityItem,
} from '../types/clientPanel'

export async function fetchClientOverview() {
  const response = await api.get('/accounts/current/panel/overview')
  return response.data as ClientPanelOverviewResponse
}

export async function fetchClientDeliverability() {
  const response = await api.get('/accounts/current/panel/deliverability')
  return response.data as ClientDeliverabilityResponse
}

export async function fetchClientActivity() {
  const response = await api.get('/accounts/current/panel/activity')
  return response.data as ClientActivityResponse
}

export async function fetchClientDomains() {
  const response = await api.get('/accounts/current/domain-identities')
  return response.data as { domains: DomainIdentityItem[] }
}

export async function createClientDomain(domain: string) {
  const response = await api.post('/accounts/current/domain-identities', { domain })
  return response.data as { domain: DomainIdentityItem }
}

export async function fetchClientApiKeys() {
  const response = await api.get('/accounts/current/api-keys')
  return response.data as { api_keys: ApiKeyItem[] }
}

export async function createClientApiKey(name: string, scopes: string[]) {
  const response = await api.post('/accounts/current/api-keys', { name, scopes })
  return response.data as { message: string; key: string; prefix: string }
}

