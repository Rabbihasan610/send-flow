<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  createTemplate,
  fetchTemplate,
  fetchTemplateVersions,
  restoreTemplateVersion,
  setTemplateStatus,
  updateTemplate,
} from '../../../services/templates'
import type { EmailTemplate, TemplateFormPayload, TemplateVersion } from '../../../types/template'

const route = useRoute()
const router = useRouter()

const loading = ref(true)
const saving = ref(false)
const actionLoading = ref(false)
const error = ref('')
const success = ref('')
const selectedVersionId = ref<number | null>(null)

const template = ref<EmailTemplate | null>(null)
const versions = ref<TemplateVersion[]>([])

const form = reactive<TemplateFormPayload>({
  name: '',
  category: '',
  subject: '',
  from_name: '',
  from_email: '',
  html_body: '<h1>Hello {{first_name}}</h1>\n<p>Welcome to SendPilot.</p>',
  text_body: 'Hello {{first_name}}, Welcome to SendPilot.',
  is_active: true,
  change_note: '',
})

const templateId = computed(() => {
  const raw = route.params.templateId
  if (typeof raw !== 'string') {
    return null
  }
  const parsed = Number(raw)
  return Number.isFinite(parsed) ? parsed : null
})

const isCreate = computed(() => templateId.value === null)

function fillFormFromTemplate(current: EmailTemplate) {
  form.name = current.name
  form.category = current.category ?? ''
  form.subject = current.subject
  form.from_name = current.from_name ?? ''
  form.from_email = current.from_email
  form.html_body = current.html_body
  form.text_body = current.text_body ?? ''
  form.is_active = current.is_active
  form.change_note = ''
}

function sanitizePayload(): TemplateFormPayload {
  return {
    name: form.name.trim(),
    category: form.category?.trim() || null,
    subject: form.subject.trim(),
    from_name: form.from_name?.trim() || null,
    from_email: form.from_email.trim(),
    html_body: form.html_body,
    text_body: form.text_body?.trim() || null,
    is_active: form.is_active ?? true,
    change_note: form.change_note?.trim() || null,
  }
}

function formatDate(value: string) {
  return new Date(value).toLocaleString()
}

async function loadTemplate() {
  if (templateId.value === null) {
    loading.value = false
    return
  }

  loading.value = true
  error.value = ''

  try {
    const [detail, versionResponse] = await Promise.all([
      fetchTemplate(templateId.value),
      fetchTemplateVersions(templateId.value),
    ])

    template.value = detail.template
    versions.value = versionResponse.versions
    fillFormFromTemplate(detail.template)
  } catch {
    error.value = 'Failed to load template.'
  } finally {
    loading.value = false
  }
}

async function onSave() {
  saving.value = true
  error.value = ''
  success.value = ''

  try {
    const payload = sanitizePayload()
    if (isCreate.value) {
      const created = await createTemplate(payload)
      success.value = created.message
      await router.replace({
        name: 'template-detail',
        params: { templateId: String(created.template.id) },
      })
      await loadTemplate()
      return
    }

    if (templateId.value === null) {
      return
    }

    const updated = await updateTemplate(templateId.value, payload)
    success.value = updated.message
    await loadTemplate()
  } catch {
    error.value = 'Could not save template.'
  } finally {
    saving.value = false
  }
}

async function onRestoreVersion() {
  if (templateId.value === null || selectedVersionId.value === null) {
    return
  }

  actionLoading.value = true
  error.value = ''
  success.value = ''

  try {
    const result = await restoreTemplateVersion(
      templateId.value,
      selectedVersionId.value,
      `Restored from version ID ${selectedVersionId.value}`,
    )
    success.value = result.message
    await loadTemplate()
  } catch {
    error.value = 'Failed to restore selected version.'
  } finally {
    actionLoading.value = false
  }
}

async function onToggleActive() {
  if (templateId.value === null || template.value === null) {
    return
  }

  actionLoading.value = true
  error.value = ''
  success.value = ''

  try {
    const result = await setTemplateStatus(templateId.value, !template.value.is_active)
    success.value = result.message
    await loadTemplate()
  } catch {
    error.value = 'Could not update template status.'
  } finally {
    actionLoading.value = false
  }
}

function goBack() {
  router.push({ name: 'template-list' })
}

onMounted(async () => {
  await loadTemplate()
})
</script>

<template>
  <div class="dashboard-stack">
    <article class="card">
      <div class="card-head">
        <div>
          <h3>{{ isCreate ? 'Create Template' : 'Template Editor' }}</h3>
          <p class="muted">Manage HTML and text versions for campaign reuse.</p>
        </div>
        <button class="btn btn-ghost" type="button" @click="goBack">Back to list</button>
      </div>

      <p v-if="error" class="error-text">{{ error }}</p>
      <p v-if="success" class="success-text">{{ success }}</p>

      <form class="form-grid" @submit.prevent="onSave">
        <label>Name</label>
        <input v-model.trim="form.name" type="text" required :disabled="saving || loading" />

        <label>Category</label>
        <input v-model.trim="form.category" type="text" placeholder="marketing, transactional..." />

        <label>Subject</label>
        <input v-model.trim="form.subject" type="text" required :disabled="saving || loading" />

        <label>From Email</label>
        <input v-model.trim="form.from_email" type="email" required :disabled="saving || loading" />

        <label>From Name</label>
        <input v-model.trim="form.from_name" type="text" />

        <label>Change Note (for new version)</label>
        <input v-model.trim="form.change_note" type="text" placeholder="Updated CTA section" />

        <label>HTML Body</label>
        <textarea v-model="form.html_body" rows="12"></textarea>

        <label>Text Body</label>
        <textarea v-model="form.text_body" rows="8"></textarea>

        <button class="btn btn-primary" type="submit" :disabled="saving || loading">
          {{ saving ? 'Saving...' : isCreate ? 'Create Template' : 'Save Template' }}
        </button>
      </form>
    </article>

    <article class="card">
      <h3>HTML Preview</h3>
      <p class="muted">Rendered preview from current editor content.</p>
      <div class="template-preview" v-html="form.html_body"></div>
    </article>

    <article v-if="!isCreate && template" class="card">
      <div class="card-head">
        <h3>Version History</h3>
        <span :class="['badge', template.is_active ? 'verified' : 'critical']">
          {{ template.is_active ? 'active' : 'inactive' }}
        </span>
      </div>

      <div class="action-row">
        <button class="btn btn-ghost" type="button" :disabled="actionLoading" @click="onToggleActive">
          {{ template.is_active ? 'Deactivate Template' : 'Activate Template' }}
        </button>
      </div>

      <p v-if="versions.length === 0">No versions found.</p>
      <div v-else class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Version</th>
              <th>Note</th>
              <th>Created</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="version in versions" :key="version.id">
              <td>v{{ version.version_no }}</td>
              <td>{{ version.change_note || 'n/a' }}</td>
              <td>{{ formatDate(version.created_at) }}</td>
              <td>
                <label class="inline-check">
                  <input v-model="selectedVersionId" :value="version.id" type="radio" name="version" />
                  Select
                </label>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="action-row">
        <button
          class="btn btn-ghost"
          type="button"
          :disabled="selectedVersionId === null || actionLoading"
          @click="onRestoreVersion"
        >
          Restore Selected Version
        </button>
      </div>
    </article>
  </div>
</template>

