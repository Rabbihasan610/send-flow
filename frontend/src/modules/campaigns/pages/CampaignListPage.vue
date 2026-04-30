<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  cancelCampaign,
  deleteCampaign,
  fetchCampaigns,
  sendCampaignNow,
} from '../../../services/campaigns'
import type { Campaign, CampaignListMeta } from '../../../types/campaign'

const router = useRouter()

const loading = ref(true)
const actionLoading = ref<number | null>(null)
const error = ref('')

const filters = reactive({
  search: '',
  status: '',
  type: '',
})

const campaigns = ref<Campaign[]>([])
const meta = ref<CampaignListMeta>({
  current_page: 1,
  per_page: 10,
  total: 0,
  last_page: 1,
})

function statusClass(status: string) {
  if (status === 'completed' || status === 'sent') {
    return 'verified'
  }
  if (status === 'failed' || status === 'canceled') {
    return 'critical'
  }
  if (status === 'scheduled' || status === 'queued' || status === 'sending') {
    return 'pending'
  }
  return ''
}

function formatDate(value: string | null) {
  if (!value) {
    return 'n/a'
  }
  return new Date(value).toLocaleString()
}

async function loadCampaigns(page = 1) {
  loading.value = true
  error.value = ''

  try {
    const response = await fetchCampaigns({
      page,
      per_page: 10,
      search: filters.search || undefined,
      status: filters.status || undefined,
      type: filters.type || undefined,
    })
    campaigns.value = response.data
    meta.value = response.meta
  } catch {
    error.value = 'Failed to load campaigns.'
  } finally {
    loading.value = false
  }
}

async function onQuickSend(campaign: Campaign) {
  actionLoading.value = campaign.id
  error.value = ''
  try {
    await sendCampaignNow(campaign.id)
    await loadCampaigns(meta.value.current_page)
  } catch {
    error.value = 'Could not queue campaign for sending.'
  } finally {
    actionLoading.value = null
  }
}

async function onQuickCancel(campaign: Campaign) {
  actionLoading.value = campaign.id
  error.value = ''
  try {
    await cancelCampaign(campaign.id)
    await loadCampaigns(meta.value.current_page)
  } catch {
    error.value = 'Could not cancel campaign.'
  } finally {
    actionLoading.value = null
  }
}

async function onDelete(campaign: Campaign) {
  const confirmed = window.confirm(`Delete campaign "${campaign.name}"?`)
  if (!confirmed) {
    return
  }

  actionLoading.value = campaign.id
  error.value = ''
  try {
    await deleteCampaign(campaign.id)
    await loadCampaigns(meta.value.current_page)
  } catch {
    error.value = 'Could not delete campaign.'
  } finally {
    actionLoading.value = null
  }
}

function goToCreate() {
  router.push({ name: 'campaign-create' })
}

function goToCampaign(campaignId: number) {
  router.push({ name: 'campaign-detail', params: { campaignId: String(campaignId) } })
}

function applyFilters() {
  loadCampaigns(1)
}

function goPage(delta: number) {
  const next = meta.value.current_page + delta
  if (next < 1 || next > meta.value.last_page) {
    return
  }
  loadCampaigns(next)
}

onMounted(async () => {
  await loadCampaigns()
})
</script>

<template>
  <div class="dashboard-stack">
    <article class="card">
      <div class="card-head">
        <div>
          <h3>Campaign Management</h3>
          <p class="muted">Create, schedule, and send campaigns from one control panel.</p>
        </div>
        <button class="btn btn-primary" type="button" @click="goToCreate">New Campaign</button>
      </div>

      <div class="filters-grid">
        <input v-model.trim="filters.search" placeholder="Search campaign name..." />
        <select v-model="filters.status">
          <option value="">All statuses</option>
          <option value="draft">Draft</option>
          <option value="scheduled">Scheduled</option>
          <option value="queued">Queued</option>
          <option value="sending">Sending</option>
          <option value="completed">Completed</option>
          <option value="failed">Failed</option>
          <option value="canceled">Canceled</option>
        </select>
        <select v-model="filters.type">
          <option value="">All types</option>
          <option value="bulk">Bulk</option>
          <option value="transactional">Transactional</option>
        </select>
        <button class="btn btn-ghost" type="button" @click="applyFilters">Apply</button>
      </div>
    </article>

    <p v-if="error" class="error-text">{{ error }}</p>

    <article class="card">
      <p v-if="loading">Loading campaigns...</p>
      <p v-else-if="campaigns.length === 0">No campaigns found.</p>

      <div v-else class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Name</th>
              <th>Type</th>
              <th>Status</th>
              <th>Scheduled</th>
              <th>Sent</th>
              <th>Failed</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="campaign in campaigns" :key="campaign.id">
              <td>{{ campaign.name }}</td>
              <td>{{ campaign.type }}</td>
              <td><span :class="['badge', statusClass(campaign.status)]">{{ campaign.status }}</span></td>
              <td>{{ formatDate(campaign.scheduled_at) }}</td>
              <td>{{ campaign.sent_count }}</td>
              <td>{{ campaign.failed_count }}</td>
              <td>
                <div class="action-row">
                  <button class="btn btn-ghost" type="button" @click="goToCampaign(campaign.id)">Open</button>
                  <button
                    v-if="campaign.status === 'draft' || campaign.status === 'scheduled'"
                    class="btn btn-ghost"
                    type="button"
                    :disabled="actionLoading === campaign.id"
                    @click="onQuickSend(campaign)"
                  >
                    Send
                  </button>
                  <button
                    v-if="campaign.status === 'scheduled' || campaign.status === 'queued' || campaign.status === 'sending'"
                    class="btn btn-ghost"
                    type="button"
                    :disabled="actionLoading === campaign.id"
                    @click="onQuickCancel(campaign)"
                  >
                    Cancel
                  </button>
                  <button
                    v-if="campaign.status === 'draft' || campaign.status === 'scheduled' || campaign.status === 'canceled'"
                    class="btn btn-ghost"
                    type="button"
                    :disabled="actionLoading === campaign.id"
                    @click="onDelete(campaign)"
                  >
                    Delete
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="pagination-row">
        <button class="btn btn-ghost" type="button" :disabled="meta.current_page <= 1" @click="goPage(-1)">
          Prev
        </button>
        <span class="muted">Page {{ meta.current_page }} / {{ meta.last_page }} ({{ meta.total }} total)</span>
        <button class="btn btn-ghost" type="button" :disabled="meta.current_page >= meta.last_page" @click="goPage(1)">
          Next
        </button>
      </div>
    </article>
  </div>
</template>

