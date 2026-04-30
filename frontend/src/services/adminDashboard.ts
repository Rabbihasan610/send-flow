import { api } from './api'
import type {
  AdminDashboardActivityResponse,
  AdminDashboardHealthResponse,
  AdminDashboardOverview,
} from '../types/adminDashboard'

export async function fetchAdminOverview() {
  const response = await api.get('/admin/dashboard/overview')
  return response.data as AdminDashboardOverview
}

export async function fetchAdminActivity() {
  const response = await api.get('/admin/dashboard/activity')
  return response.data as AdminDashboardActivityResponse
}

export async function fetchAdminHealth() {
  const response = await api.get('/admin/dashboard/health')
  return response.data as AdminDashboardHealthResponse
}

