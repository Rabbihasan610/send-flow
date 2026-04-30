<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  cancelCampaign,
  createCampaign,
  fetchCampaign,
  scheduleCampaign,
  sendCampaignNow,
  updateCampaign,
} from '../../../services/campaigns'
import type { CampaignDetailResponse, CampaignFormPayload } from '../../../types/campaign'

const route = useRoute()
const router = useRouter()

const loading = ref(true)
const saving = ref(false)
const scheduleLoading = ref(false)
const actionLoading = ref(false)
const error = ref('')
const success = ref('')
const scheduleInput = ref('')

const detail = ref<CampaignDetailResponse | null>(null)

const form = reactive<CampaignFormPayload>({
  name: '',
  type: 'bulk',
  email_template_id: null,
  subject_override: '',
  from_name: '',
  from_email: '',
  reply_to: '',
})

const campaignId = computed(() => {
  const raw = route.params.campaignId
  if (typeof raw !== 'string') {
    return null
  }
  const parsed = Number(raw)
  return Number.isFinite(parsed) ? parsed : null
})

const isCreate = computed(() => campaignId.value === null)

const isMutable = computed(() => {
  const status = detail.value?.campaign.status
  return status === 'draft' || status === 'scheduled' || status === undefined
})

function statusClass(status: string | undefined) {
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

function formatDate(value: string | null | undefined) {
  if (!value) {
    return 'n/a'
  }
  return new Date(value).toLocaleString()
}

function fillFormFromCampaign(campaign: CampaignDetailResponse['campaign']) {
  form.name = campaign.name
  form.type = campaign.type
  form.email_template_id = campaign.email_template_id
  form.subject_override = campaign.subject_override ?? ''
  form.from_name = campaign.from_name ?? ''
  form.from_email = campaign.from_email
  form.reply_to = campaign.reply_to ?? ''
}

async function loadCampaignDetail() {
  if (campaignId.value === null) {
    loading.value = false
    return
  }

  loading.value = true
  error.value = ''
  try {
    const response = await fetchCampaign(campaignId.value)
    detail.value = response
    fillFormFromCampaign(response.campaign)
  } catch {
    error.value = 'Failed to load campaign.'
  } finally {
    loading.value = false
  }
}

function sanitizePayload(): CampaignFormPayload {
  return {
    name: form.name.trim(),
    type: form.type,
    email_template_id: form.email_template_id || null,
    subject_override: form.subject_override?.trim() || null,
    from_name: form.from_name?.trim() || null,
    from_email: form.from_email.trim(),
    reply_to: form.reply_to?.trim() || null,
  }
}

async function onSave() {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const payload = sanitizePayload()
    if (isCreate.value) {
      const created = await createCampaign(payload)
      success.value = created.message
      await router.replace({
        name: 'campaign-detail',
        params: { campaignId: String(created.campaign.id) },
      })
      await loadCampaignDetail()
      return
    }

    if (campaignId.value === null) {
      return
    }

    const updated = await updateCampaign(campaignId.value, payload)
    success.value = updated.message
    await loadCampaignDetail()
  } catch {
    error.value = 'Could not save campaign.'
  } finally {
    saving.value = false
  }
}

async function onSchedule() {
  if (campaignId.value === null || !scheduleInput.value) {
    return
  }

  scheduleLoading.value = true
  error.value = ''
  success.value = ''

  try {
    const iso = new Date(scheduleInput.value).toISOString()
    const result = await scheduleCampaign(campaignId.value, iso)
    success.value = result.message
    await loadCampaignDetail()
  } catch {
    error.value = 'Could not schedule campaign.'
  } finally {
    scheduleLoading.value = false
  }
}

async function onSendNow() {
  if (campaignId.value === null) {
    return
  }
  actionLoading.value = true
  error.value = ''
  success.value = ''
  try {
    const result = await sendCampaignNow(campaignId.value)
    success.value = result.message
    await loadCampaignDetail()
  } catch {
    error.value = 'Could not queue campaign for sending.'
  } finally {
    actionLoading.value = false
  }
}

async function onCancel() {
  if (campaignId.value === null) {
    return
  }

  actionLoading.value = true
  error.value = ''
  success.value = ''
  try {
    const result = await cancelCampaign(campaignId.value)
    success.value = result.message
    await loadCampaignDetail()
  } catch {
    error.value = 'Could not cancel campaign.'
  } finally {
    actionLoading.value = false
  }
}

function goBack() {
  router.push({ name: 'campaign-list' })
}

onMounted(async () => {
  await loadCampaignDetail()
})
</script>

<template>
  <div class="dashboard-stack">
    <article class="card">
      <div class="card-head">
        <div>
          <h3>{{ isCreate ? 'Create Campaign' : 'Campaign Details' }}</h3>
          <p class="muted">Configure message metadata, schedule, and sending actions.</p>
        </div>
        <button class="btn btn-ghost" type="button" @click="goBack">Back to list</button>
      </div>

      <p v-if="error" class="error-text">{{ error }}</p>
      <p v-if="success" class="success-text">{{ success }}</p>

      <form class="form-grid" @submit.prevent="onSave">
        <label>Name</label>
        <input v-model.trim="form.name" type="text" required :disabled="!isMutable || saving || loading" />

        <label>Type</label>
        <select v-model="form.type" :disabled="!isMutable || saving || loading">
          <option value="bulk">Bulk</option>
          <option value="transactional">Transactional</option>
        </select>

        <label>From Email</label>
        <input v-model.trim="form.from_email" type="email" required :disabled="!isMutable || saving || loading" />

        <label>From Name</label>
        <input v-model.trim="form.from_name" type="text" :disabled="!isMutable || saving || loading" />

        <label>Reply-To</label>
        <input v-model.trim="form.reply_to" type="email" :disabled="!isMutable || saving || loading" />

        <label>Subject Override</label>
        <input
          v-model.trim="form.subject_override"
          type="text"
          :disabled="!isMutable || saving || loading"
        />

        <button class="btn btn-primary" type="submit" :disabled="saving || loading || !isMutable">
          {{ saving ? 'Saving...' : isCreate ? 'Create Campaign' : 'Save Campaign' }}
        </button>
      </form>
    </article>

    <article v-if="!isCreate && detail" class="card">
      <div class="card-head">
        <h3>Lifecycle Actions</h3>
        <span :class="['badge', statusClass(detail.campaign.status)]">{{ detail.campaign.status }}</span>
      </div>

      <div class="grid-two">
        <div class="card soft">
          <h4>Schedule</h4>
          <p class="muted">Queue this campaign for a specific time.</p>
          <div class="inline-form">
            <input v-model="scheduleInput" type="datetime-local" />
            <button
              class="btn btn-ghost"
              type="button"
              :disabled="scheduleLoading || !isMutable"
              @click="onSchedule"
            >
              {{ scheduleLoading ? 'Scheduling...' : 'Schedule' }}
            </button>
          </div>
          <p class="muted">Current: {{ formatDate(detail.campaign.scheduled_at) }}</p>
        </div>

        <div class="card soft">
          <h4>Send Control</h4>
          <p class="muted">Queue immediate sending or cancel if already scheduled/in progress.</p>
          <div class="action-row">
            <button class="btn btn-ghost" type="button" :disabled="actionLoading || !isMutable" @click="onSendNow">
              Send Now
            </button>
            <button
              class="btn btn-ghost"
              type="button"
              :disabled="actionLoading"
              @click="onCancel"
            >
              Cancel
            </button>
          </div>
          <p class="muted">
            Started: {{ formatDate(detail.campaign.started_at) }} | Completed: {{ formatDate(detail.campaign.completed_at) }}
          </p>
        </div>
      </div>
    </article>

    <article v-if="detail && detail.message_stats.length > 0" class="card">
      <h3>Message Status Snapshot</h3>
      <ul class="metric-list">
        <li v-for="entry in detail.message_stats" :key="entry.status">
          <span>{{ entry.status }}</span>
          <strong>{{ entry.count }}</strong>
        </li>
      </ul>
    </article>
  </div>
</template>

