<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  fetchAdminActivity,
  fetchAdminHealth,
  fetchAdminOverview,
} from '../../../services/adminDashboard'
import type {
  AdminDashboardActivityResponse,
  AdminDashboardHealthResponse,
  AdminDashboardOverview,
  DashboardKpis,
  DashboardLimits,
  DashboardUsage,
} from '../../../types/adminDashboard'

const loading = ref(true)
const error = ref('')

const overview = ref<AdminDashboardOverview | null>(null)
const activity = ref<AdminDashboardActivityResponse['timeline']>([])
const health = ref<AdminDashboardHealthResponse | null>(null)

const defaultKpis: DashboardKpis = {
  campaigns_total: 0,
  campaigns_active: 0,
  emails_sent_24h: 0,
  emails_failed_24h: 0,
  failure_rate_24h: 0,
  subscribers_total: 0,
  recipients_total: 0,
  verified_domains: 0,
}

const defaultUsage: DashboardUsage = {
  hourly_sent: 0,
  monthly_sent: 0,
}

const defaultLimits: DashboardLimits = {
  hourly_limit: 1,
  monthly_limit: 1,
  per_minute_limit: 0,
}

const kpis = computed(() => overview.value?.kpis ?? defaultKpis)
const usage = computed(() => overview.value?.usage ?? defaultUsage)
const limits = computed(() => overview.value?.limits ?? defaultLimits)
const alerts = computed(() => overview.value?.alerts ?? [])
const recentCampaigns = computed(() => overview.value?.recent_campaigns ?? [])
const campaignBreakdown = computed(() => overview.value?.campaign_status_breakdown ?? [])
const deliveryBreakdown = computed(() => overview.value?.delivery_status_breakdown ?? [])

const monthlyUsagePct = computed(() => {
  const pct = (usage.value.monthly_sent / Math.max(1, limits.value.monthly_limit)) * 100
  return Math.min(100, Math.round(pct))
})

const hourlyUsagePct = computed(() => {
  const pct = (usage.value.hourly_sent / Math.max(1, limits.value.hourly_limit)) * 100
  return Math.min(100, Math.round(pct))
})

const quotaUsagePct = computed(() => {
  if (!overview.value?.quota) {
    return 0
  }
  const quota = overview.value.quota
  const pct = (quota.ses_sent_last_24h / Math.max(1, quota.ses_max_24h_send)) * 100
  return Math.min(100, Math.round(pct))
})

function formatNumber(value: number) {
  return new Intl.NumberFormat().format(value)
}

function formatDate(value?: string | null) {
  if (!value) {
    return 'n/a'
  }
  return new Date(value).toLocaleString()
}

onMounted(async () => {
  loading.value = true
  error.value = ''

  try {
    const [overviewResponse, activityResponse, healthResponse] = await Promise.all([
      fetchAdminOverview(),
      fetchAdminActivity(),
      fetchAdminHealth(),
    ])

    overview.value = overviewResponse
    activity.value = activityResponse.timeline
    health.value = healthResponse
  } catch {
    error.value = 'Failed to load dashboard metrics. Please retry in a moment.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="dashboard-stack">
    <p v-if="error" class="error-text">{{ error }}</p>

    <section class="kpi-grid">
      <article class="kpi-card">
        <span>Total Campaigns</span>
        <strong>{{ formatNumber(kpis.campaigns_total) }}</strong>
      </article>
      <article class="kpi-card">
        <span>Active Campaigns</span>
        <strong>{{ formatNumber(kpis.campaigns_active) }}</strong>
      </article>
      <article class="kpi-card">
        <span>Sent (24h)</span>
        <strong>{{ formatNumber(kpis.emails_sent_24h) }}</strong>
      </article>
      <article class="kpi-card">
        <span>Failed (24h)</span>
        <strong>{{ formatNumber(kpis.emails_failed_24h) }}</strong>
      </article>
      <article class="kpi-card">
        <span>Failure Rate</span>
        <strong>{{ kpis.failure_rate_24h }}%</strong>
      </article>
      <article class="kpi-card">
        <span>Verified Domains</span>
        <strong>{{ formatNumber(kpis.verified_domains) }}</strong>
      </article>
    </section>

    <section class="grid-two">
      <article class="card">
        <h3>Usage vs Limits</h3>
        <p class="muted">Monitor account-level throughput before throttle or billing issues happen.</p>

        <div class="meter-row">
          <span>Monthly usage</span>
          <strong>{{ formatNumber(usage.monthly_sent) }} / {{ formatNumber(limits.monthly_limit) }}</strong>
        </div>
        <div class="meter">
          <div class="meter-fill" :style="{ width: `${monthlyUsagePct}%` }"></div>
        </div>

        <div class="meter-row">
          <span>Hourly usage</span>
          <strong>{{ formatNumber(usage.hourly_sent) }} / {{ formatNumber(limits.hourly_limit) }}</strong>
        </div>
        <div class="meter">
          <div class="meter-fill warning" :style="{ width: `${hourlyUsagePct}%` }"></div>
        </div>

        <template v-if="overview?.quota">
          <div class="meter-row">
            <span>SES 24h quota</span>
            <strong>
              {{ formatNumber(overview.quota.ses_sent_last_24h) }} / {{ formatNumber(overview.quota.ses_max_24h_send) }}
            </strong>
          </div>
          <div class="meter">
            <div class="meter-fill danger" :style="{ width: `${quotaUsagePct}%` }"></div>
          </div>
        </template>
      </article>

      <article class="card">
        <h3>Queue and Platform Health</h3>
        <p class="muted">Backend checks from admin health endpoint.</p>
        <ul class="metric-list">
          <li>
            <span>Database</span>
            <strong :class="['status', health?.database === 'ok' ? 'ok' : 'critical']">
              {{ health?.database ?? 'n/a' }}
            </strong>
          </li>
          <li v-for="(queue, key) in health?.queues ?? {}" :key="key">
            <span>{{ queue.name }}</span>
            <strong>{{ queue.size ?? 'n/a' }}</strong>
          </li>
        </ul>
      </article>
    </section>

    <section v-if="alerts.length > 0" class="card">
      <h3>Active Alerts</h3>
      <ul class="alert-list">
        <li v-for="(alert, index) in alerts" :key="index" :class="`alert-${alert.level}`">
          {{ alert.message }}
        </li>
      </ul>
    </section>

    <section class="grid-two">
      <article class="card">
        <h3>Campaign Status Breakdown</h3>
        <ul class="metric-list">
          <li v-for="item in campaignBreakdown" :key="item.status">
            <span>{{ item.status }}</span>
            <strong>{{ formatNumber(item.count) }}</strong>
          </li>
        </ul>
      </article>

      <article class="card">
        <h3>Delivery Status Breakdown</h3>
        <ul class="metric-list">
          <li v-for="item in deliveryBreakdown" :key="item.status">
            <span>{{ item.status }}</span>
            <strong>{{ formatNumber(item.count) }}</strong>
          </li>
        </ul>
      </article>
    </section>

    <section class="grid-two">
      <article class="card">
        <h3>Recent Campaigns</h3>
        <p v-if="loading">Loading campaigns...</p>
        <p v-else-if="recentCampaigns.length === 0">No campaigns yet.</p>
        <ul v-else class="timeline-list">
          <li v-for="campaign in recentCampaigns" :key="campaign.id">
            <div>
              <strong>{{ campaign.name }}</strong>
              <p class="muted">{{ campaign.type }} • {{ campaign.status }}</p>
            </div>
            <span class="muted">{{ formatDate(campaign.scheduled_at ?? campaign.created_at) }}</span>
          </li>
        </ul>
      </article>

      <article class="card">
        <h3>Recent Activity</h3>
        <p v-if="loading">Loading timeline...</p>
        <p v-else-if="activity.length === 0">No recent activity.</p>
        <ul v-else class="timeline-list">
          <li v-for="item in activity" :key="`${item.type}-${item.entity_id}-${item.timestamp}`">
            <div>
              <strong>{{ item.label }}</strong>
              <p class="muted">{{ item.entity }} #{{ item.entity_id }}</p>
            </div>
            <span class="muted">{{ formatDate(item.timestamp) }}</span>
          </li>
        </ul>
      </article>
    </section>
  </div>
</template>
