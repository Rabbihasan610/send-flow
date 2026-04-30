import { defineStore } from 'pinia'
import type { AuthAccount, AuthUser } from '../types/auth'
import * as authApi from '../services/auth'

interface AuthState {
  token: string | null
  user: AuthUser | null
  account: AuthAccount | null
  role: string | null
  loading: boolean
}

const TOKEN_KEY = 'sendpilot.token'
const ACCOUNT_ID_KEY = 'sendpilot.account_id'

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    token: localStorage.getItem(TOKEN_KEY),
    user: null,
    account: null,
    role: null,
    loading: false,
  }),

  getters: {
    isAuthenticated: (state): boolean => Boolean(state.token && state.user),
    accountId: (state): string | null => state.account?.id ?? localStorage.getItem(ACCOUNT_ID_KEY),
  },

  actions: {
    async login(email: string, password: string) {
      this.loading = true
      try {
        const response = await authApi.login({ email, password })
        this.setSession(response.token, response.user, response.account, null)
        await this.fetchMe()
      } finally {
        this.loading = false
      }
    },

    async register(name: string, email: string, password: string, accountName: string) {
      this.loading = true
      try {
        const response = await authApi.register({
          name,
          email,
          password,
          account_name: accountName,
          timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        })
        this.setSession(response.token, response.user, response.account, null)
        await this.fetchMe()
      } finally {
        this.loading = false
      }
    },

    async fetchMe() {
      if (!this.token) {
        return
      }

      try {
        const response = await authApi.me()
        this.user = response.user
        this.account = response.account
        this.role = response.role
        if (response.account?.id) {
          localStorage.setItem(ACCOUNT_ID_KEY, response.account.id)
        }
      } catch {
        this.clearSession()
      }
    },

    async logout() {
      try {
        if (this.token) {
          await authApi.logout()
        }
      } finally {
        this.clearSession()
      }
    },

    setSession(token: string, user: AuthUser | null, account: AuthAccount | null, role: string | null) {
      this.token = token
      this.user = user
      this.account = account
      this.role = role

      localStorage.setItem(TOKEN_KEY, token)
      if (account?.id) {
        localStorage.setItem(ACCOUNT_ID_KEY, account.id)
      }
    },

    clearSession() {
      this.token = null
      this.user = null
      this.account = null
      this.role = null
      localStorage.removeItem(TOKEN_KEY)
      localStorage.removeItem(ACCOUNT_ID_KEY)
    },
  },
})

