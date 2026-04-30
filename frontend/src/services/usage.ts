import { api } from './api'

export async function fetchUsage() {
  const response = await api.get('/accounts/current/usage')
  return response.data
}

