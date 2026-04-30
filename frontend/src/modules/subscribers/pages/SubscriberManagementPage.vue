<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import {
  createSubscriber,
  deleteSubscriber,
  fetchSubscribers,
  resubscribeSubscriber,
  unsubscribeSubscriber,
  updateSubscriber,
} from '../../../services/subscribers'
import { fetchAudienceImports, uploadAudienceCsvImport } from '../../../services/audienceImports'
import type { AudienceImport, AudienceImportSummary } from '../../../types/audienceImport'
import type { Subscriber } from '../../../types/subscriber'

const loading = ref(true)
const submitting = ref(false)
const actionLoading = ref<number | null>(null)
const error = ref('')
const success = ref('')

const subscribers = ref<Subscriber[]>([])
const editingSubscriberId = ref<number | null>(null)
const csvUploading = ref(false)
const csvFile = ref<File | null>(null)
const csvDefaultStatus = ref<'subscribed' | 'unsubscribed' | 'suppressed'>('subscribed')
const importSummary = ref<AudienceImportSummary | null>(null)
const recentImports = ref<AudienceImport[]>([])

const filters = reactive({
  search: '',
  status: '',
  tag: '',
})

const form = reactive({
  email: '',
  status: 'subscribed' as 'subscribed' | 'unsubscribed' | 'suppressed',
  tags: '',
})

function statusBadgeClass(status: string) {
  if (status === 'subscribed') {
    return 'verified'
  }
  if (status === 'unsubscribed') {
    return 'pending'
  }
  return 'critical'
}

function resetForm() {
  form.email = ''
  form.status = 'subscribed'
  form.tags = ''
  editingSubscriberId.value = null
}

function formatDate(value: string | null) {
  if (!value) {
    return 'n/a'
  }
  return new Date(value).toLocaleString()
}

function parseTags(raw: string): string[] {
  return raw
    .split(',')
    .map((tag) => tag.trim())
    .filter((tag) => tag.length > 0)
}

async function loadSubscribers(page = 1) {
  loading.value = true
  error.value = ''

  try {
    const [subscribersResponse, importsResponse] = await Promise.all([
      fetchSubscribers({
        page,
        per_page: 25,
        search: filters.search || undefined,
        status: filters.status || undefined,
        tag: filters.tag || undefined,
      }),
      fetchAudienceImports({
        type: 'subscribers',
        page: 1,
        per_page: 5,
      }),
    ])
    subscribers.value = subscribersResponse.data
    recentImports.value = importsResponse.data
  } catch {
    error.value = 'Failed to load subscribers.'
  } finally {
    loading.value = false
  }
}

function onCsvFileChange(event: Event) {
  const target = event.target as HTMLInputElement
  csvFile.value = target.files?.[0] ?? null
}

async function uploadSubscriberCsv() {
  if (!csvFile.value) {
    error.value = 'Please select a CSV file first.'
    return
  }

  csvUploading.value = true
  error.value = ''
  success.value = ''
  importSummary.value = null

  try {
    const response = await uploadAudienceCsvImport({
      type: 'subscribers',
      file: csvFile.value,
      default_status: csvDefaultStatus.value,
    })

    importSummary.value = response.summary
    success.value = `CSV import completed. Processed ${response.summary.processed_rows}/${response.summary.total_rows} rows.`
    csvFile.value = null
    await loadSubscribers()
  } catch {
    error.value = 'Could not process subscriber CSV upload.'
  } finally {
    csvUploading.value = false
  }
}

async function submitSubscriber() {
  submitting.value = true
  error.value = ''
  success.value = ''

  const payload = {
    email: form.email.trim(),
    status: form.status,
    tags_json: parseTags(form.tags),
  }

  try {
    if (editingSubscriberId.value === null) {
      const response = await createSubscriber(payload)
      success.value = response.message
    } else {
      const response = await updateSubscriber(editingSubscriberId.value, payload)
      success.value = response.message
    }

    resetForm()
    await loadSubscribers()
  } catch {
    error.value = 'Could not save subscriber.'
  } finally {
    submitting.value = false
  }
}

function startEdit(subscriber: Subscriber) {
  editingSubscriberId.value = subscriber.id
  form.email = subscriber.email
  form.status = subscriber.status
  form.tags = (subscriber.tags_json ?? []).join(', ')
}

async function onUnsubscribe(subscriber: Subscriber) {
  actionLoading.value = subscriber.id
  try {
    await unsubscribeSubscriber(subscriber.id)
    await loadSubscribers()
  } catch {
    error.value = 'Could not unsubscribe subscriber.'
  } finally {
    actionLoading.value = null
  }
}

async function onResubscribe(subscriber: Subscriber) {
  actionLoading.value = subscriber.id
  try {
    await resubscribeSubscriber(subscriber.id)
    await loadSubscribers()
  } catch {
    error.value = 'Could not resubscribe subscriber.'
  } finally {
    actionLoading.value = null
  }
}

async function onDelete(subscriber: Subscriber) {
  const confirmed = window.confirm(`Delete subscriber ${subscriber.email}?`)
  if (!confirmed) {
    return
  }
  actionLoading.value = subscriber.id
  try {
    await deleteSubscriber(subscriber.id)
    await loadSubscribers()
  } catch {
    error.value = 'Could not delete subscriber.'
  } finally {
    actionLoading.value = null
  }
}

function applyFilters() {
  loadSubscribers(1)
}

onMounted(async () => {
  await loadSubscribers()
})
</script>

<template>
  <div class="dashboard-stack">
    <article class="card">
      <h3>Subscriber CSV Upload</h3>
      <p class="muted">Upload a CSV with an <strong>email</strong> column. Optional columns: status, tags (comma separated).</p>

      <form class="form-grid" @submit.prevent="uploadSubscriberCsv">
        <label>CSV File</label>
        <input type="file" accept=".csv,text/csv" @change="onCsvFileChange" />

        <label>Default Status</label>
        <select v-model="csvDefaultStatus">
          <option value="subscribed">subscribed</option>
          <option value="unsubscribed">unsubscribed</option>
          <option value="suppressed">suppressed</option>
        </select>

        <button class="btn btn-primary" type="submit" :disabled="csvUploading">
          {{ csvUploading ? 'Uploading...' : 'Upload Subscriber CSV' }}
        </button>
      </form>

      <div v-if="importSummary" class="dashboard-stack">
        <p class="muted">
          Created: {{ importSummary.created_rows }} | Updated: {{ importSummary.updated_rows }} | Failed: {{ importSummary.failed_rows }}
        </p>
        <div v-if="importSummary.errors.length > 0" class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Row</th>
                <th>Error</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in importSummary.errors" :key="item.row_number + item.message">
                <td>{{ item.row_number }}</td>
                <td>{{ item.message }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </article>

    <article class="card">
      <div class="card-head">
        <div>
          <h3>Subscriber Management</h3>
          <p class="muted">Manage subscription lifecycle and tags for audience segmentation.</p>
        </div>
        <button v-if="editingSubscriberId !== null" class="btn btn-ghost" type="button" @click="resetForm">
          Cancel Edit
        </button>
      </div>

      <p v-if="error" class="error-text">{{ error }}</p>
      <p v-if="success" class="success-text">{{ success }}</p>

      <form class="form-grid" @submit.prevent="submitSubscriber">
        <label>Email</label>
        <input v-model.trim="form.email" type="email" required />

        <label>Status</label>
        <select v-model="form.status">
          <option value="subscribed">subscribed</option>
          <option value="unsubscribed">unsubscribed</option>
          <option value="suppressed">suppressed</option>
        </select>

        <label>Tags (comma separated)</label>
        <input v-model="form.tags" type="text" placeholder="vip, product-a, trial" />

        <button class="btn btn-primary" type="submit" :disabled="submitting">
          {{ submitting ? 'Saving...' : editingSubscriberId === null ? 'Add Subscriber' : 'Update Subscriber' }}
        </button>
      </form>
    </article>

    <article class="card">
      <h3>Subscriber Filters</h3>
      <div class="filters-grid">
        <input v-model.trim="filters.search" placeholder="Search by email..." />
        <select v-model="filters.status">
          <option value="">All statuses</option>
          <option value="subscribed">subscribed</option>
          <option value="unsubscribed">unsubscribed</option>
          <option value="suppressed">suppressed</option>
        </select>
        <input v-model.trim="filters.tag" placeholder="Filter by tag..." />
        <button class="btn btn-ghost" type="button" @click="applyFilters">Apply</button>
      </div>
    </article>

    <article class="card">
      <h3>Subscribers</h3>
      <p v-if="loading">Loading subscribers...</p>
      <p v-else-if="subscribers.length === 0">No subscribers found.</p>
      <div v-else class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Email</th>
              <th>Status</th>
              <th>Tags</th>
              <th>Opt-in</th>
              <th>Unsubscribed</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="subscriber in subscribers" :key="subscriber.id">
              <td>{{ subscriber.email }}</td>
              <td>
                <span :class="['badge', statusBadgeClass(subscriber.status)]">{{ subscriber.status }}</span>
              </td>
              <td>
                <span v-if="!subscriber.tags_json || subscriber.tags_json.length === 0" class="muted">none</span>
                <span v-for="tag in subscriber.tags_json || []" :key="tag" class="badge pending">{{ tag }}</span>
              </td>
              <td>{{ formatDate(subscriber.opt_in_at) }}</td>
              <td>{{ formatDate(subscriber.unsubscribed_at) }}</td>
              <td>
                <div class="action-row">
                  <button class="btn btn-ghost" type="button" @click="startEdit(subscriber)">Edit</button>
                  <button
                    v-if="subscriber.status === 'subscribed'"
                    class="btn btn-ghost"
                    type="button"
                    :disabled="actionLoading === subscriber.id"
                    @click="onUnsubscribe(subscriber)"
                  >
                    Unsubscribe
                  </button>
                  <button
                    v-if="subscriber.status !== 'subscribed'"
                    class="btn btn-ghost"
                    type="button"
                    :disabled="actionLoading === subscriber.id"
                    @click="onResubscribe(subscriber)"
                  >
                    Resubscribe
                  </button>
                  <button class="btn btn-ghost" type="button" :disabled="actionLoading === subscriber.id" @click="onDelete(subscriber)">
                    Delete
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <article class="card" v-if="recentImports.length > 0">
      <h3>Recent Subscriber Imports</h3>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Status</th>
              <th>Total</th>
              <th>Processed</th>
              <th>Failed</th>
              <th>Created</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in recentImports" :key="item.id">
              <td>{{ item.status }}</td>
              <td>{{ item.total_rows }}</td>
              <td>{{ item.processed_rows }}</td>
              <td>{{ item.failed_rows }}</td>
              <td>{{ formatDate(item.created_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>
  </div>
</template>
