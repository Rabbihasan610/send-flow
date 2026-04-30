import { api } from './api'
import type { Subscriber, SubscriberListResponse } from '../types/subscriber'

export async function fetchSubscribers(params?: {
  page?: number
  search?: string
  status?: string
  tag?: string
  per_page?: number
}) {
  const response = await api.get('/accounts/current/subscribers', { params })
  return response.data as SubscriberListResponse
}

export async function createSubscriber(payload: {
  email: string
  status?: 'subscribed' | 'unsubscribed' | 'suppressed'
  tags_json?: string[]
}) {
  const response = await api.post('/accounts/current/subscribers', payload)
  return response.data as { message: string; subscriber: Subscriber }
}

export async function updateSubscriber(subscriberId: number, payload: {
  email: string
  status?: 'subscribed' | 'unsubscribed' | 'suppressed'
  tags_json?: string[]
}) {
  const response = await api.put(`/accounts/current/subscribers/${subscriberId}`, payload)
  return response.data as { message: string; subscriber: Subscriber }
}

export async function unsubscribeSubscriber(subscriberId: number) {
  const response = await api.post(`/accounts/current/subscribers/${subscriberId}/unsubscribe`)
  return response.data as { message: string; subscriber: Subscriber }
}

export async function resubscribeSubscriber(subscriberId: number) {
  const response = await api.post(`/accounts/current/subscribers/${subscriberId}/resubscribe`)
  return response.data as { message: string; subscriber: Subscriber }
}

export async function deleteSubscriber(subscriberId: number) {
  const response = await api.delete(`/accounts/current/subscribers/${subscriberId}`)
  return response.data as { message: string }
}

