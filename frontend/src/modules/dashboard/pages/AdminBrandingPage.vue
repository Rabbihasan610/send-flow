<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '../../../services/api'

const loading = ref(true)
const saving = ref(false)
const message = ref('')
const error = ref('')

const form = reactive({
  name: '',
  tagline: '',
  colors: {
    primary: '#0A84FF',
    secondary: '#14B8A6',
    accent: '#F59E0B',
  },
})

async function loadBranding() {
  loading.value = true
  error.value = ''
  try {
    const response = await api.get('/admin/branding')
    const branding = response.data.branding ?? {}

    form.name = String(branding.name ?? '')
    form.tagline = String(branding.tagline ?? '')

    const colors = branding.colors as Record<string, string> | undefined
    if (colors) {
      form.colors.primary = colors.primary ?? form.colors.primary
      form.colors.secondary = colors.secondary ?? form.colors.secondary
      form.colors.accent = colors.accent ?? form.colors.accent
    }
  } catch {
    error.value = 'Unable to load branding settings.'
  } finally {
    loading.value = false
  }
}

async function saveBranding() {
  saving.value = true
  message.value = ''
  error.value = ''
  try {
    await api.put('/admin/branding', {
      name: form.name,
      tagline: form.tagline,
      colors: form.colors,
    })
    message.value = 'Branding settings saved.'
  } catch {
    error.value = 'Failed to save branding settings.'
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await loadBranding()
})
</script>

<template>
  <article class="card">
    <h3>Brand Identity Settings</h3>
    <p class="muted">Control product name, tagline, and dashboard colors for your workspace.</p>

    <p v-if="error" class="error-text">{{ error }}</p>
    <p v-if="message" class="success-text">{{ message }}</p>

    <form class="form-grid" @submit.prevent="saveBranding">
      <label>Product Name</label>
      <input v-model="form.name" type="text" required :disabled="loading || saving" />

      <label>Tagline</label>
      <input v-model="form.tagline" type="text" required :disabled="loading || saving" />

      <label>Primary Color</label>
      <input v-model="form.colors.primary" type="text" required :disabled="loading || saving" />

      <label>Secondary Color</label>
      <input v-model="form.colors.secondary" type="text" required :disabled="loading || saving" />

      <label>Accent Color</label>
      <input v-model="form.colors.accent" type="text" required :disabled="loading || saving" />

      <button class="btn btn-primary" type="submit" :disabled="loading || saving">
        {{ saving ? 'Saving...' : 'Save Branding' }}
      </button>
    </form>
  </article>
</template>

