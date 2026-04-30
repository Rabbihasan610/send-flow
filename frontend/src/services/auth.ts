import { api } from './api'
import type { MeResponse } from '../types/auth'

interface RegisterPayload {
  name: string
  email: string
  password: string
  account_name: string
  timezone?: string
}

interface LoginPayload {
  email: string
  password: string
}

export async function register(payload: RegisterPayload) {
  const response = await api.post('/auth/register', payload)
  return response.data as {
    token: string
    user: MeResponse['user']
    account: MeResponse['account']
  }
}

export async function login(payload: LoginPayload) {
  const response = await api.post('/auth/login', payload)
  return response.data as {
    token: string
    user: MeResponse['user']
    account: MeResponse['account']
  }
}

export async function me() {
  const response = await api.get('/me')
  return response.data as MeResponse
}

export async function logout() {
  await api.post('/auth/logout')
}

