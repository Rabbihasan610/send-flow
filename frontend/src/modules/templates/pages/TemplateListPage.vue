<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { deleteTemplate, fetchTemplates, setTemplateStatus } from '../../../services/templates'
import type { EmailTemplate } from '../../../types/template'

const router = useRouter()

const loading = ref(true)
const actionLoading = ref<number | null>(null)
const error = ref('')

const filters = reactive({
  search: '',
  category: '',
  active: '' as '' | 'true' | 'false',
})

const templates = ref<EmailTemplate[]>([])
const meta = ref({
  current_page: 1,
  per_page: 10,
  total: 0,
  last_page: 1,
})

function formatDate(value: string) {
  return new Date(value).toLocaleString()
}

async function loadTemplates(page = 1) {
  loading.value = true
  error.value = ''

  try {
    const response = await fetchTemplates({
      page,
      per_page: 10,
      search: filters.search || undefined,
      category: filters.category || undefined,
      active: filters.active,
    })
    templates.value = response.data
    meta.value = response.meta
  } catch {
    error.value = 'Failed to load templates.'
  } finally {
    loading.value = false
  }
}

function goToCreate() {
  router.push({ name: 'template-create' })
}

function goToTemplate(templateId: number) {
  router.push({ name: 'template-detail', params: { templateId: String(templateId) } })
}

async function onToggleStatus(template: EmailTemplate) {
  actionLoading.value = template.id
  error.value = ''
  try {
    await setTemplateStatus(template.id, !template.is_active)
    await loadTemplates(meta.value.current_page)
  } catch {
    error.value = 'Could not update template status.'
  } finally {
    actionLoading.value = null
  }
}

async function onDelete(template: EmailTemplate) {
  const confirmed = window.confirm(`Delete template "${template.name}"?`)
  if (!confirmed) {
    return
  }

  actionLoading.value = template.id
  error.value = ''
  try {
    await deleteTemplate(template.id)
    await loadTemplates(meta.value.current_page)
  } catch {
    error.value = 'Could not delete template. It may be used by active campaigns.'
  } finally {
    actionLoading.value = null
  }
}

function applyFilters() {
  loadTemplates(1)
}

function goPage(delta: number) {
  const next = meta.value.current_page + delta
  if (next < 1 || next > meta.value.last_page) {
    return
  }
  loadTemplates(next)
}

onMounted(async () => {
  await loadTemplates()
})
</script>

<template>
  <div class="dashboard-stack">
    <article class="card">
      <div class="card-head">
        <div>
          <h3>Email Template Management</h3>
          <p class="muted">Create reusable template content with version tracking.</p>
        </div>
        <button class="btn btn-primary" type="button" @click="goToCreate">New Template</button>
      </div>

      <div class="filters-grid">
        <input v-model.trim="filters.search" placeholder="Search template name or subject..." />
        <input v-model.trim="filters.category" placeholder="Category (e.g. marketing)" />
        <select v-model="filters.active">
          <option value="">All states</option>
          <option value="true">Active</option>
          <option value="false">Inactive</option>
        </select>
        <button class="btn btn-ghost" type="button" @click="applyFilters">Apply</button>
      </div>
    </article>

    <p v-if="error" class="error-text">{{ error }}</p>

    <article class="card">
      <p v-if="loading">Loading templates...</p>
      <p v-else-if="templates.length === 0">No templates found.</p>

      <div v-else class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Name</th>
              <th>Category</th>
              <th>Subject</th>
              <th>From Email</th>
              <th>Status</th>
              <th>Updated</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="template in templates" :key="template.id">
              <td>{{ template.name }}</td>
              <td>{{ template.category || 'uncategorized' }}</td>
              <td>{{ template.subject }}</td>
              <td>{{ template.from_email }}</td>
              <td>
                <span :class="['badge', template.is_active ? 'verified' : 'critical']">
                  {{ template.is_active ? 'active' : 'inactive' }}
                </span>
              </td>
              <td>{{ formatDate(template.updated_at) }}</td>
              <td>
                <div class="action-row">
                  <button class="btn btn-ghost" type="button" @click="goToTemplate(template.id)">Open</button>
                  <button
                    class="btn btn-ghost"
                    type="button"
                    :disabled="actionLoading === template.id"
                    @click="onToggleStatus(template)"
                  >
                    {{ template.is_active ? 'Deactivate' : 'Activate' }}
                  </button>
                  <button
                    class="btn btn-ghost"
                    type="button"
                    :disabled="actionLoading === template.id"
                    @click="onDelete(template)"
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

