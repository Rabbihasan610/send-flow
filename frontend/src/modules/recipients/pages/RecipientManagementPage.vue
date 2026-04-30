<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import {
  createRecipient,
  createRecipientList,
  deleteRecipient,
  deleteRecipientList,
  fetchRecipientLists,
  fetchRecipients,
  updateRecipient,
  updateRecipientList,
} from '../../../services/recipients'
import { fetchAudienceImports, uploadAudienceCsvImport } from '../../../services/audienceImports'
import type { AudienceImport, AudienceImportSummary } from '../../../types/audienceImport'
import type { Recipient, RecipientListItem } from '../../../types/recipient'

const loading = ref(true)
const submitting = ref(false)
const listSubmitting = ref(false)
const error = ref('')
const success = ref('')

const recipients = ref<Recipient[]>([])
const lists = ref<RecipientListItem[]>([])
const editingRecipientId = ref<number | null>(null)
const csvUploading = ref(false)
const csvFile = ref<File | null>(null)
const csvDefaultStatus = ref('active')
const csvDefaultSource = ref('csv')
const csvListId = ref('')
const importSummary = ref<AudienceImportSummary | null>(null)
const recentImports = ref<AudienceImport[]>([])

const filters = reactive({
  search: '',
  status: '',
  listId: '',
})

const recipientForm = reactive({
  email: '',
  first_name: '',
  last_name: '',
  status: 'active',
  source: 'manual',
  listId: '',
})

const listForm = reactive({
  name: '',
  description: '',
})

function resetRecipientForm() {
  recipientForm.email = ''
  recipientForm.first_name = ''
  recipientForm.last_name = ''
  recipientForm.status = 'active'
  recipientForm.source = 'manual'
  recipientForm.listId = ''
  editingRecipientId.value = null
}

async function loadRecipients(page = 1) {
  loading.value = true
  error.value = ''

  try {
    const [recipientsResponse, listsResponse, importsResponse] = await Promise.all([
      fetchRecipients({
        page,
        per_page: 20,
        search: filters.search || undefined,
        status: filters.status || undefined,
        list_id: filters.listId ? Number(filters.listId) : undefined,
      }),
      fetchRecipientLists(),
      fetchAudienceImports({
        type: 'recipients',
        page: 1,
        per_page: 5,
      }),
    ])
    recipients.value = recipientsResponse.data
    lists.value = listsResponse.lists
    recentImports.value = importsResponse.data
  } catch {
    error.value = 'Failed to load recipients and lists.'
  } finally {
    loading.value = false
  }
}

function onCsvFileChange(event: Event) {
  const target = event.target as HTMLInputElement
  csvFile.value = target.files?.[0] ?? null
}

async function uploadRecipientCsv() {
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
      type: 'recipients',
      file: csvFile.value,
      list_id: csvListId.value ? Number(csvListId.value) : undefined,
      default_status: csvDefaultStatus.value,
      default_source: csvDefaultSource.value,
    })

    importSummary.value = response.summary
    success.value = `CSV import completed. Processed ${response.summary.processed_rows}/${response.summary.total_rows} rows.`
    csvFile.value = null
    await loadRecipients()
  } catch {
    error.value = 'Could not process recipient CSV upload.'
  } finally {
    csvUploading.value = false
  }
}

async function submitRecipient() {
  submitting.value = true
  error.value = ''
  success.value = ''

  try {
    const payload = {
      email: recipientForm.email.trim(),
      first_name: recipientForm.first_name.trim() || null,
      last_name: recipientForm.last_name.trim() || null,
      status: recipientForm.status,
      source: recipientForm.source,
      list_ids: recipientForm.listId ? [Number(recipientForm.listId)] : [],
    }

    if (editingRecipientId.value === null) {
      const response = await createRecipient(payload)
      success.value = response.message
    } else {
      const response = await updateRecipient(editingRecipientId.value, payload)
      success.value = response.message
    }

    resetRecipientForm()
    await loadRecipients()
  } catch {
    error.value = 'Could not save recipient.'
  } finally {
    submitting.value = false
  }
}

function startEdit(recipient: Recipient) {
  editingRecipientId.value = recipient.id
  recipientForm.email = recipient.email
  recipientForm.first_name = recipient.first_name ?? ''
  recipientForm.last_name = recipient.last_name ?? ''
  recipientForm.status = recipient.status
  recipientForm.source = recipient.source
  recipientForm.listId = recipient.lists && recipient.lists.length > 0 ? String(recipient.lists[0].id) : ''
}

async function onDeleteRecipient(recipient: Recipient) {
  const confirmed = window.confirm(`Delete recipient ${recipient.email}?`)
  if (!confirmed) {
    return
  }
  try {
    await deleteRecipient(recipient.id)
    await loadRecipients()
  } catch {
    error.value = 'Could not delete recipient.'
  }
}

async function submitList() {
  listSubmitting.value = true
  error.value = ''
  success.value = ''
  try {
    const response = await createRecipientList({
      name: listForm.name.trim(),
      description: listForm.description.trim() || null,
    })
    success.value = response.message
    listForm.name = ''
    listForm.description = ''
    await loadRecipients()
  } catch {
    error.value = 'Could not create recipient list.'
  } finally {
    listSubmitting.value = false
  }
}

async function renameList(item: RecipientListItem) {
  const nextName = window.prompt('New list name', item.name)
  if (!nextName || nextName.trim() === '' || nextName.trim() === item.name) {
    return
  }
  try {
    await updateRecipientList(item.id, {
      name: nextName.trim(),
      description: item.description,
      is_dynamic: item.is_dynamic,
      filter_json: item.filter_json,
    })
    await loadRecipients()
  } catch {
    error.value = 'Could not rename recipient list.'
  }
}

async function removeList(item: RecipientListItem) {
  const confirmed = window.confirm(`Delete recipient list "${item.name}"?`)
  if (!confirmed) {
    return
  }
  try {
    await deleteRecipientList(item.id)
    await loadRecipients()
  } catch {
    error.value = 'Could not delete recipient list.'
  }
}

function applyFilters() {
  loadRecipients(1)
}

onMounted(async () => {
  await loadRecipients()
})
</script>

<template>
  <div class="dashboard-stack">
    <article class="card">
      <h3>Recipient CSV Upload</h3>
      <p class="muted">Upload a CSV with at least an <strong>email</strong> column. Optional columns: first_name, last_name, status, source.</p>

      <form class="form-grid" @submit.prevent="uploadRecipientCsv">
        <label>CSV File</label>
        <input type="file" accept=".csv,text/csv" @change="onCsvFileChange" />

        <div class="grid-two">
          <div>
            <label>Default Status</label>
            <select v-model="csvDefaultStatus">
              <option value="active">active</option>
              <option value="inactive">inactive</option>
              <option value="bounced">bounced</option>
              <option value="suppressed">suppressed</option>
            </select>
          </div>
          <div>
            <label>Default Source</label>
            <select v-model="csvDefaultSource">
              <option value="csv">csv</option>
              <option value="manual">manual</option>
              <option value="api">api</option>
            </select>
          </div>
        </div>

        <label>Attach Imported Recipients to List (optional)</label>
        <select v-model="csvListId">
          <option value="">No list</option>
          <option v-for="list in lists" :key="list.id" :value="String(list.id)">{{ list.name }}</option>
        </select>

        <button class="btn btn-primary" type="submit" :disabled="csvUploading">
          {{ csvUploading ? 'Uploading...' : 'Upload Recipient CSV' }}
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
          <h3>Recipient Management</h3>
          <p class="muted">Manage recipients and map them into reusable recipient lists.</p>
        </div>
        <button v-if="editingRecipientId !== null" class="btn btn-ghost" type="button" @click="resetRecipientForm">
          Cancel Edit
        </button>
      </div>

      <p v-if="error" class="error-text">{{ error }}</p>
      <p v-if="success" class="success-text">{{ success }}</p>

      <form class="form-grid" @submit.prevent="submitRecipient">
        <label>Email</label>
        <input v-model.trim="recipientForm.email" type="email" required />

        <div class="grid-two">
          <div>
            <label>First Name</label>
            <input v-model.trim="recipientForm.first_name" type="text" />
          </div>
          <div>
            <label>Last Name</label>
            <input v-model.trim="recipientForm.last_name" type="text" />
          </div>
        </div>

        <div class="grid-two">
          <div>
            <label>Status</label>
            <select v-model="recipientForm.status">
              <option value="active">active</option>
              <option value="inactive">inactive</option>
              <option value="bounced">bounced</option>
              <option value="suppressed">suppressed</option>
            </select>
          </div>
          <div>
            <label>Source</label>
            <select v-model="recipientForm.source">
              <option value="manual">manual</option>
              <option value="csv">csv</option>
              <option value="api">api</option>
            </select>
          </div>
        </div>

        <label>Assign to List (optional)</label>
        <select v-model="recipientForm.listId">
          <option value="">No list</option>
          <option v-for="list in lists" :key="list.id" :value="String(list.id)">{{ list.name }}</option>
        </select>

        <button class="btn btn-primary" type="submit" :disabled="submitting">
          {{ submitting ? 'Saving...' : editingRecipientId === null ? 'Add Recipient' : 'Update Recipient' }}
        </button>
      </form>
    </article>

    <article class="card">
      <h3>Recipient Filters</h3>
      <div class="filters-grid">
        <input v-model.trim="filters.search" placeholder="Search by email or name..." />
        <select v-model="filters.status">
          <option value="">All statuses</option>
          <option value="active">active</option>
          <option value="inactive">inactive</option>
          <option value="bounced">bounced</option>
          <option value="suppressed">suppressed</option>
        </select>
        <select v-model="filters.listId">
          <option value="">All lists</option>
          <option v-for="list in lists" :key="list.id" :value="String(list.id)">{{ list.name }}</option>
        </select>
        <button class="btn btn-ghost" type="button" @click="applyFilters">Apply</button>
      </div>
    </article>

    <article class="card">
      <h3>Recipients</h3>
      <p v-if="loading">Loading recipients...</p>
      <p v-else-if="recipients.length === 0">No recipients found.</p>
      <div v-else class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Email</th>
              <th>Name</th>
              <th>Status</th>
              <th>Lists</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="recipient in recipients" :key="recipient.id">
              <td>{{ recipient.email }}</td>
              <td>{{ [recipient.first_name, recipient.last_name].filter(Boolean).join(' ') || 'n/a' }}</td>
              <td>
                <span :class="['badge', recipient.status === 'active' ? 'verified' : recipient.status === 'inactive' ? 'pending' : 'critical']">
                  {{ recipient.status }}
                </span>
              </td>
              <td>
                <span v-if="!recipient.lists || recipient.lists.length === 0" class="muted">none</span>
                <span v-for="list in recipient.lists || []" :key="list.id" class="badge pending">{{ list.name }}</span>
              </td>
              <td>
                <div class="action-row">
                  <button class="btn btn-ghost" type="button" @click="startEdit(recipient)">Edit</button>
                  <button class="btn btn-ghost" type="button" @click="onDeleteRecipient(recipient)">Delete</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <article class="card">
      <h3>Recipient Lists</h3>
      <form class="inline-form" @submit.prevent="submitList">
        <input v-model.trim="listForm.name" type="text" placeholder="List name" required />
        <input v-model.trim="listForm.description" type="text" placeholder="Description (optional)" />
        <button class="btn btn-primary" type="submit" :disabled="listSubmitting">
          {{ listSubmitting ? 'Saving...' : 'Create List' }}
        </button>
      </form>

      <div v-if="lists.length > 0" class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Name</th>
              <th>Description</th>
              <th>Recipients</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="list in lists" :key="list.id">
              <td>{{ list.name }}</td>
              <td>{{ list.description || 'n/a' }}</td>
              <td>{{ list.recipients_count ?? 0 }}</td>
              <td>
                <div class="action-row">
                  <button class="btn btn-ghost" type="button" @click="renameList(list)">Rename</button>
                  <button class="btn btn-ghost" type="button" @click="removeList(list)">Delete</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <article class="card" v-if="recentImports.length > 0">
      <h3>Recent Recipient Imports</h3>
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
              <td>{{ new Date(item.created_at).toLocaleString() }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>
  </div>
</template>
