export interface AuthUser {
  id: string
  name: string
  email: string
  status: string
  last_login_at?: string | null
}

export interface AuthAccount {
  id: string
  name: string
  slug: string
  status: string
  timezone: string
}

export interface MeResponse {
  user: AuthUser
  account: AuthAccount | null
  role: string | null
}

