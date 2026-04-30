import { api } from './api'
import type { Recipient, RecipientListItem, RecipientListResponse } from '../types/recipient'

export async function fetchRecipients(params?: {
  page?: number
  search?: string
  status?: string
  list_id?: number | null
  per_page?: number
}) {
  const response = await api.get('/accounts/current/recipients', { params })
  return response.data as RecipientListResponse
}

export async function createRecipient(payload: {
  email: string
  first_name?: string | null
  last_name?: string | null
  status?: string
  source?: string
  attributes_json?: Record<string, unknown>
  list_ids?: number[]
}) {
  const response = await api.post('/accounts/current/recipients', payload)
  return response.data as { message: string; recipient: Recipient }
}

export async function updateRecipient(recipientId: number, payload: {
  email: string
  first_name?: string | null
  last_name?: string | null
  status?: string
  source?: string
  attributes_json?: Record<string, unknown>
  list_ids?: number[]
}) {
  const response = await api.put(`/accounts/current/recipients/${recipientId}`, payload)
  return response.data as { message: string; recipient: Recipient }
}

export async function deleteRecipient(recipientId: number) {
  const response = await api.delete(`/accounts/current/recipients/${recipientId}`)
  return response.data as { message: string }
}

export async function fetchRecipientLists() {
  const response = await api.get('/accounts/current/recipient-lists')
  return response.data as { lists: RecipientListItem[] }
}

export async function createRecipientList(payload: {
  name: string
  description?: string | null
  is_dynamic?: boolean
  filter_json?: Record<string, unknown> | null
  recipient_ids?: number[]
}) {
  const response = await api.post('/accounts/current/recipient-lists', payload)
  return response.data as { message: string; list: RecipientListItem }
}

export async function updateRecipientList(listId: number, payload: {
  name: string
  description?: string | null
  is_dynamic?: boolean
  filter_json?: Record<string, unknown> | null
}) {
  const response = await api.put(`/accounts/current/recipient-lists/${listId}`, payload)
  return response.data as { message: string; list: RecipientListItem }
}

export async function deleteRecipientList(listId: number) {
  const response = await api.delete(`/accounts/current/recipient-lists/${listId}`)
  return response.data as { message: string }
}

