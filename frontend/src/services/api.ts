import axios, { type AxiosError } from 'axios'
import { useAuthStore } from '../store/auth'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL ?? 'http://127.0.0.1:8000/api/v1',
  timeout: 20000,
})

api.interceptors.request.use((config) => {
  const store = useAuthStore()

  if (store.token) {
    config.headers.Authorization = `Bearer ${store.token}`
  }

  if (store.accountId) {
    config.headers['X-Account-Id'] = store.accountId
  }

  return config
})

api.interceptors.response.use(
  (response) => response,
  (error: AxiosError<{ message?: string }>) => {
    if (error.response?.status === 401) {
      const store = useAuthStore()
      store.clearSession()
    }

    return Promise.reject(error)
  },
)

export { api }

