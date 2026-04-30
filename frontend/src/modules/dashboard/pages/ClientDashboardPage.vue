<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { fetchClientDeliverability, fetchClientOverview } from '../../../services/clientPanel'
import type { ClientDeliverabilityResponse, ClientPanelOverviewResponse } from '../../../types/clientPanel'

const loading = ref(true)
const error = ref('')

const overview = ref<ClientPanelOverviewResponse['workspace'] | null>(null)
const deliverability = ref<ClientDeliverabilityResponse | null>(null)

const usage = computed(() => overview.value?.usage ?? { hourly_sent: 0, monthly_sent: 0 })
const limits = computed(
  () =>
    overview.value?.limits ?? {
      hourly_limit: 1,
      monthly_limit: 1,
      per_minute_limit: 0,
    },
)
const usagePct = computed(() => overview.value?.usage_percent ?? { monthly: 0, hourly: 0 })
const domainStats = computed(() => overview.value?.domains ?? { total: 0, verified: 0, pending: 0 })
const campaignList = computed(() => overview.value?.recent_campaigns ?? [])

function formatNumber(value: number) {
  return new Intl.NumberFormat().format(value)
}

function formatDate(value: string | null) {
  if (!value) {
    return 'n/a'
  }

  return new Date(value).toLocaleString()
}

onMounted(async () => {
  loading.value = true
  error.value = ''

  try {
    const [overviewResponse, deliverabilityResponse] = await Promise.all([
      fetchClientOverview(),
      fetchClientDeliverability(),
    ])

    overview.value = overviewResponse.workspace
    deliverability.value = deliverabilityResponse
  } catch {
    error.value = 'Failed to load workspace metrics.'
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
        <span>Sent (24h)</span>
        <strong>{{ formatNumber(overview?.deliverability.sent_24h ?? 0) }}</strong>
      </article>
      <article class="kpi-card">
        <span>Failed (24h)</span>
        <strong>{{ formatNumber(overview?.deliverability.failed_24h ?? 0) }}</strong>
      </article>
      <article class="kpi-card">
        <span>Failure Rate</span>
        <strong>{{ overview?.deliverability.failure_rate_24h ?? 0 }}%</strong>
      </article>
      <article class="kpi-card">
        <span>Domains</span>
        <strong>{{ formatNumber(domainStats.total) }}</strong>
      </article>
      <article class="kpi-card">
        <span>Verified Domains</span>
        <strong>{{ formatNumber(domainStats.verified) }}</strong>
      </article>
      <article class="kpi-card">
        <span>Pending Domains</span>
        <strong>{{ formatNumber(domainStats.pending) }}</strong>
      </article>
    </section>

    <section class="grid-two">
      <article class="card">
        <h3>Usage and Limits</h3>
        <p class="muted">Track usage against hourly and monthly sending guardrails.</p>

        <div class="meter-row">
          <span>Monthly</span>
          <strong>{{ formatNumber(usage.monthly_sent) }} / {{ formatNumber(limits.monthly_limit) }}</strong>
        </div>
        <div class="meter">
          <div class="meter-fill" :style="{ width: `${usagePct.monthly}%` }"></div>
        </div>

        <div class="meter-row">
          <span>Hourly</span>
          <strong>{{ formatNumber(usage.hourly_sent) }} / {{ formatNumber(limits.hourly_limit) }}</strong>
        </div>
        <div class="meter">
          <div class="meter-fill warning" :style="{ width: `${usagePct.hourly}%` }"></div>
        </div>

        <div class="meter-row">
          <span>Per minute cap</span>
          <strong>{{ formatNumber(limits.per_minute_limit) }}</strong>
        </div>
      </article>

      <article class="card">
        <h3>Deliverability Window ({{ deliverability?.window_days ?? 7 }} days)</h3>
        <p class="muted">Message outcomes and event mix.</p>
        <ul class="metric-list">
          <li v-for="status in deliverability?.message_status ?? []" :key="status.status">
            <span>{{ status.status }}</span>
            <strong>{{ formatNumber(status.count) }}</strong>
          </li>
        </ul>
        <hr class="divider" />
        <ul class="metric-list">
          <li v-for="event in deliverability?.events ?? []" :key="event.event">
            <span>{{ event.event }}</span>
            <strong>{{ formatNumber(event.count) }}</strong>
          </li>
        </ul>
      </article>
    </section>

    <section class="card">
      <h3>Recent Campaigns</h3>
      <p v-if="loading">Loading campaigns...</p>
      <p v-else-if="campaignList.length === 0">No campaigns yet.</p>
      <ul v-else class="timeline-list">
        <li v-for="campaign in campaignList" :key="campaign.id">
          <div>
            <strong>{{ campaign.name }}</strong>
            <p class="muted">{{ campaign.type }} • {{ campaign.status }}</p>
          </div>
          <span class="muted">{{ formatDate(campaign.scheduled_at ?? campaign.created_at) }}</span>
        </li>
      </ul>
    </section>
  </div>
</template>
