<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { createClientApiKey, fetchClientApiKeys } from '../../../services/clientPanel'
import type { ApiKeyItem } from '../../../types/clientPanel'

const loading = ref(true)
const saving = ref(false)
const error = ref('')
const success = ref('')

const keys = ref<ApiKeyItem[]>([])
const formName = ref('')
const formScopes = ref('campaigns.view,templates.view')
const generatedKey = ref('')

async function loadKeys() {
  loading.value = true
  error.value = ''

  try {
    const response = await fetchClientApiKeys()
    keys.value = response.api_keys
  } catch {
    error.value = 'Failed to load API keys.'
  } finally {
    loading.value = false
  }
}

async function submitKey() {
  const name = formName.value.trim()
  if (!name) {
    return
  }

  saving.value = true
  error.value = ''
  success.value = ''
  generatedKey.value = ''

  try {
    const scopes = formScopes.value
      .split(',')
      .map((scope) => scope.trim())
      .filter((scope) => scope.length > 0)

    const result = await createClientApiKey(name, scopes)
    generatedKey.value = result.key
    success.value = 'API key created. Copy it now because it will not be shown again.'
    formName.value = ''
    await loadKeys()
  } catch {
    error.value = 'Could not create API key.'
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await loadKeys()
})
</script>

<template>
  <div class="dashboard-stack">
    <article class="card">
      <h3>Create API Key</h3>
      <p class="muted">Use scoped keys for transactional endpoints and automation clients.</p>

      <form class="form-grid" @submit.prevent="submitKey">
        <label>Key Name</label>
        <input v-model.trim="formName" type="text" placeholder="Production integration" required />

        <label>Scopes (comma separated)</label>
        <input v-model="formScopes" type="text" />

        <button class="btn btn-primary" type="submit" :disabled="saving">
          {{ saving ? 'Creating...' : 'Create Key' }}
        </button>
      </form>

      <p v-if="error" class="error-text">{{ error }}</p>
      <p v-if="success" class="success-text">{{ success }}</p>
      <pre v-if="generatedKey">{{ generatedKey }}</pre>
    </article>

    <article class="card">
      <h3>Existing API Keys</h3>
      <p v-if="loading">Loading keys...</p>
      <p v-else-if="keys.length === 0">No API keys found.</p>
      <ul v-else class="timeline-list">
        <li v-for="key in keys" :key="key.id">
          <div>
            <strong>{{ key.name }}</strong>
            <p class="muted">{{ key.prefix }} • scopes: {{ key.scopes.join(', ') || 'none' }}</p>
          </div>
          <span :class="['badge', key.revoked_at ? 'critical' : 'verified']">
            {{ key.revoked_at ? 'revoked' : 'active' }}
          </span>
        </li>
      </ul>
    </article>
  </div>
</template>

